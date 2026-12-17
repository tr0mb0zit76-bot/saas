<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import ServiceHint from '@/Components/Crm/ServiceHint.vue';
import PrintWorkflowDocList from '@/Components/Orders/PrintWorkflowDocList.vue';
import {
    customerRateFromDesiredMargin,
    scaleCostByCurrencyToRate,
    selectedOfferCostRollup,
} from '@/support/leadWizardPerformers.js';
import { crmBtnPrimary, crmBtnSecondary, crmFieldFluid, crmPageEyebrow, crmPanel, crmSectionTitle } from '@/support/crmUi.js';

const selectedTemplateId = defineModel('selectedTemplateId', { type: String, default: '' });
const selectedHtmlTemplateId = defineModel('selectedHtmlTemplateId', { type: String, default: '' });
const targetPrice = defineModel('targetPrice', { type: [Number, String, null], default: null });
const targetCurrency = defineModel('targetCurrency', { type: String, default: 'RUB' });
const calculatedCost = defineModel('calculatedCost', { type: [Number, String, null], default: null });
const customerPaymentForm = defineModel('customerPaymentForm', { type: String, default: '' });
const customerPaymentSchedule = defineModel('customerPaymentSchedule', { type: Object, default: () => ({ installments: [] }) });
const commercialQuote = defineModel('commercialQuote', { type: [Object, null], default: null });

const props = defineProps({
    leadId: { type: [Number, null], default: null },
    performers: { type: Array, default: () => [] },
    offers: { type: Array, default: () => [] },
    orders: { type: Array, default: () => [] },
    paymentFormOptions: { type: Array, default: () => [] },
    deductionRules: { type: Array, default: () => [] },
    personalDeduction: { type: Object, default: () => ({ kpi_deduction_disabled: false }) },
    printFormTemplateOptions: { type: Array, default: () => [] },
    proposalHtmlTemplateOptions: { type: Array, default: () => [] },
});

const emit = defineEmits(['send-offer']);

const costRollup = computed(() => selectedOfferCostRollup(props.performers));

const amounts = reactive({
    customer_rate: '',
    bonus: '0',
    additional_expenses: '0',
});

/** User target margin % → drives customer rate. */
const desiredMarginPercent = ref('');
/** 'desired' | 'rate' — last field the user edited (avoids feedback loops). */
const lastEdited = ref(null);
const selectedRuleId = ref('');
const skipKpiDeduction = ref(false);
const counterLoading = ref(false);
const counterResult = ref(null);
let debounceTimer = null;
let hydrateDone = false;

const schedulePercent = computed({
    get() {
        const row = customerPaymentSchedule.value?.installments?.[0];

        return row?.percent ?? 100;
    },
    set(value) {
        const numeric = Number(value);
        const percent = Number.isFinite(numeric) ? numeric : 100;
        const installments = [...(customerPaymentSchedule.value?.installments ?? [])];
        if (installments.length === 0) {
            installments.push({
                percent: 100,
                offset_days: 0,
                offset_unit: 'calendar_days',
                anchor: 'last_unloading',
                basis: 'ottn',
            });
        }
        installments[0] = { ...installments[0], percent };
        customerPaymentSchedule.value = { ...customerPaymentSchedule.value, installments };
    },
});

const showCurrencyBreakdown = computed(() => {
    const codes = Object.keys(costRollup.value.by_currency || {});

    return codes.length > 1 || (codes.length === 1 && codes[0] !== 'RUB');
});

const calculatedMarginPercent = computed(() => {
    const value = counterResult.value?.summary?.margin_percent;

    return value === null || value === undefined ? null : Number(value);
});

const calculatedMarginAmount = computed(() => {
    const value = counterResult.value?.summary?.margin;

    return value === null || value === undefined ? null : Number(value);
});

const pricedByCurrency = computed(() => {
    const rate = parseAmount(amounts.customer_rate);
    const cost = costRollup.value.amount_rub;
    if (rate === null || cost === null || cost === undefined || cost <= 0) {
        return commercialQuote.value?.price_by_currency ?? {};
    }

    return scaleCostByCurrencyToRate(costRollup.value.by_currency, cost, rate);
});

function carrierPaymentFormsFromPerformers() {
    const forms = [];
    (props.performers ?? []).forEach((performer) => {
        const offers = Array.isArray(performer?.offers) ? performer.offers : [];
        let selected = offers.find((offer) => offer?.selected);
        if (!selected && offers.length === 1) {
            selected = offers[0];
        }
        if (selected?.payment_form) {
            forms.push(String(selected.payment_form));
        }
    });

    return forms;
}

function customerVatPercent(code) {
    const normalized = String(code || '').toLowerCase();
    if (!normalized || normalized === 'no_vat' || normalized === 'cash' || normalized === 'mixed') {
        return null;
    }
    if (normalized === 'vat_0') {
        return 0;
    }
    const match = normalized.match(/^vat_(\d+)/);
    if (match) {
        return Number(match[1]);
    }

    return null;
}

function matchCompanyRule() {
    const rules = props.deductionRules ?? [];
    if (rules.length === 0) {
        return null;
    }

    const customerForm = customerPaymentForm.value || null;
    const customerVat = customerVatPercent(customerForm);
    const carriers = carrierPaymentFormsFromPerformers();

    const exact = rules.find((rule) => rule.customer_payment_form && rule.customer_payment_form === customerForm);
    if (exact) {
        return exact;
    }

    if (customerVat === 0) {
        const zeroVat = rules.find((rule) => Number(rule.customer_vat_rate_percent) === 0);
        if (zeroVat) {
            return zeroVat;
        }
    }

    if (carriers.length > 0) {
        const byCarrier = rules.find((rule) => {
            const allowed = Array.isArray(rule.carrier_payment_forms) ? rule.carrier_payment_forms : [];

            return allowed.length > 0 && carriers.every((form) => allowed.includes(form));
        });
        if (byCarrier) {
            return byCarrier;
        }
    }

    return rules[0];
}

function resolveDeductionRule() {
    if (props.personalDeduction?.kpi_deduction_disabled) {
        skipKpiDeduction.value = true;
        selectedRuleId.value = '';
        return;
    }

    skipKpiDeduction.value = false;
    const matched = matchCompanyRule();
    selectedRuleId.value = matched ? String(matched.id) : '';
}

watch(
    () => [props.deductionRules, props.personalDeduction, customerPaymentForm.value, props.performers],
    () => {
        resolveDeductionRule();
        scheduleRecalculate();
    },
    { immediate: true, deep: true },
);

watch(
    () => [targetPrice.value, commercialQuote.value],
    () => {
        if (hydrateDone) {
            return;
        }

        const hasPrice = targetPrice.value !== null && targetPrice.value !== undefined && targetPrice.value !== '';
        const quote = commercialQuote.value;
        if (!hasPrice && quote == null) {
            return;
        }

        if (hasPrice) {
            amounts.customer_rate = String(targetPrice.value);
            lastEdited.value = 'rate';
        }
        if (quote?.margin_percent != null && quote.margin_percent !== '') {
            desiredMarginPercent.value = String(quote.margin_percent);
            if (!hasPrice) {
                lastEdited.value = 'desired';
                syncRateFromDesiredMargin();
            }
        }
        if (quote?.bonus != null) {
            amounts.bonus = String(quote.bonus);
        }
        if (quote?.additional_expenses != null) {
            amounts.additional_expenses = String(quote.additional_expenses);
        }
        hydrateDone = true;
        scheduleRecalculate();
    },
    { immediate: true },
);

watch(costRollup, (rollup) => {
    calculatedCost.value = rollup.amount_rub;
    if (lastEdited.value === 'desired') {
        syncRateFromDesiredMargin();
    }
    scheduleRecalculate();
}, { deep: true });

function parseAmount(value) {
    const trimmed = String(value ?? '').trim().replace(/\s+/g, '').replace(',', '.');
    if (trimmed === '') {
        return null;
    }
    const numeric = Number(trimmed);
    if (!Number.isFinite(numeric) || numeric < 0) {
        return null;
    }

    return numeric;
}

function syncRateFromDesiredMargin() {
    const cost = costRollup.value.amount_rub;
    const rate = customerRateFromDesiredMargin(cost, desiredMarginPercent.value);
    if (rate === null) {
        return;
    }

    amounts.customer_rate = String(rate);
}

function onDesiredMarginInput() {
    lastEdited.value = 'desired';
    syncRateFromDesiredMargin();
    scheduleRecalculate();
}

function onCustomerRateInput() {
    lastEdited.value = 'rate';
    scheduleRecalculate();
}

function onCostExtrasInput() {
    if (lastEdited.value === 'desired') {
        syncRateFromDesiredMargin();
    }
    scheduleRecalculate();
}

function scheduleRecalculate() {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(recalculateCounter, 450);
}

function recalculateNow() {
    clearTimeout(debounceTimer);
    recalculateCounter();
}

async function recalculateCounter() {
    if (!skipKpiDeduction.value && !selectedRuleId.value) {
        counterResult.value = {
            warning: 'Не удалось рассчитать маржу. Проверьте ставки и форму оплаты.',
        };

        return;
    }

    const carrierRate = costRollup.value.amount_rub;
    if (carrierRate === null || carrierRate === undefined) {
        counterResult.value = { warning: 'Укажите ставки перевозчиков на вкладке «Финансы».' };

        return;
    }

    const customerRate = parseAmount(amounts.customer_rate);
    if (customerRate === null) {
        counterResult.value = { warning: 'Укажите желаемую маржу % или ставку заказчика.' };

        return;
    }

    counterLoading.value = true;

    try {
        const response = await fetch(route('sales-assistant.counter.calculate'), {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
            body: JSON.stringify({
                skip_kpi_deduction: skipKpiDeduction.value,
                kpi_deduction_rule_id: skipKpiDeduction.value ? null : Number.parseInt(selectedRuleId.value, 10),
                customer_rate: customerRate,
                carrier_rate: carrierRate,
                bonus: parseAmount(amounts.bonus) ?? 0,
                additional_expenses: parseAmount(amounts.additional_expenses) ?? 0,
                customer_payment_form: customerPaymentForm.value || null,
            }),
        });

        counterResult.value = await response.json();
    } catch {
        counterResult.value = { error: 'Не удалось выполнить расчёт.' };
    } finally {
        counterLoading.value = false;
    }
}

function applyCustomerPrice() {
    const customerRate = parseAmount(amounts.customer_rate);
    if (customerRate === null) {
        return;
    }

    targetPrice.value = customerRate;
    targetCurrency.value = 'RUB';

    const desired = Number(desiredMarginPercent.value);
    const marginValue = Number.isFinite(desired)
        ? desired
        : (calculatedMarginPercent.value ?? null);

    commercialQuote.value = {
        margin_percent: marginValue,
        calculated_margin_percent: calculatedMarginPercent.value,
        kpi_rule_id: skipKpiDeduction.value ? null : (selectedRuleId.value ? Number(selectedRuleId.value) : null),
        skip_kpi_deduction: skipKpiDeduction.value,
        bonus: parseAmount(amounts.bonus) ?? 0,
        additional_expenses: parseAmount(amounts.additional_expenses) ?? 0,
        cost_by_currency: { ...costRollup.value.by_currency },
        price_by_currency: scaleCostByCurrencyToRate(
            costRollup.value.by_currency,
            costRollup.value.amount_rub,
            customerRate,
        ),
        cost_rub: costRollup.value.amount_rub,
        price_rub: customerRate,
        rates: { ...costRollup.value.rates },
    };
}

const commercialPrintDocs = computed(() => (
    (props.offers ?? [])
        .filter((offer) => offer.generated_file_path)
        .map((offer) => ({
            id: offer.id,
            print_template_name: offer.print_template_name || offer.number || offer.title || 'Коммерческое предложение',
            draft_preview_url: route('leads.offers.draft', {
                lead: props.leadId,
                offer: offer.id,
                preview: 1,
                preview_mode: 'browser',
            }),
            draft_download_url: route('leads.offers.draft', {
                lead: props.leadId,
                offer: offer.id,
            }),
        }))
));

function templateOptionLabel(template) {
    if (template.contractor_name) {
        return `${template.name} • ${template.contractor_name}`;
    }
    if (template.is_default) {
        return `${template.name} • по умолчанию`;
    }

    return template.name;
}

function createCommercialInCard() {
    if (!props.leadId || !selectedTemplateId.value) {
        return;
    }
    router.post(route('leads.commercial.from-template', props.leadId), {
        print_form_template_id: Number(selectedTemplateId.value),
    }, { preserveScroll: true });
}

function previewHtmlProposal() {
    if (!props.leadId || !selectedHtmlTemplateId.value) {
        return;
    }
    window.open(route('leads.proposal.html-preview', {
        lead: props.leadId,
        proposal_html_template_id: Number(selectedHtmlTemplateId.value),
    }), '_blank', 'noopener,noreferrer');
}

function createHtmlCommercialInCard() {
    if (!props.leadId || !selectedHtmlTemplateId.value) {
        return;
    }
    router.post(route('leads.proposal.from-html-template', props.leadId), {
        proposal_html_template_id: Number(selectedHtmlTemplateId.value),
    }, { preserveScroll: true });
}

function formatMoney(value, currency = 'RUB') {
    if (value === null || value === undefined || value === '' || Number.isNaN(Number(value))) {
        return '—';
    }

    return new Intl.NumberFormat('ru-RU', {
        style: 'currency',
        currency,
        maximumFractionDigits: 2,
    }).format(Number(value));
}
</script>

<template>
    <div class="space-y-6">
        <section :class="`${crmPanel} space-y-4 p-4`">
            <div class="flex items-center gap-2">
                <h3 :class="crmSectionTitle">Считалка</h3>
                <ServiceHint>
                    <p>
                        Себестоимость из ★ на «Финансах».
                        Желаемая маржа % считает ставку заказчика от себестоимости;
                        расчётная маржа % — фактическая после вычетов/расходов.
                    </p>
                </ServiceHint>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <div class="space-y-3">
                    <div>
                        <div class="text-xs font-medium uppercase tracking-wide text-zinc-500">Себестоимость</div>
                        <div class="mt-1 text-xl font-semibold tabular-nums">{{ formatMoney(costRollup.amount_rub) }}</div>
                        <ul v-if="showCurrencyBreakdown" class="mt-1 space-y-0.5 text-xs text-zinc-500">
                            <li v-for="(amount, code) in costRollup.by_currency" :key="code" class="tabular-nums">
                                {{ formatMoney(amount, code) }}
                                <span v-if="costRollup.rates[code]"> · курс {{ costRollup.rates[code] }}</span>
                            </li>
                        </ul>
                    </div>

                    <div class="grid grid-cols-3 gap-2">
                        <label class="space-y-1">
                            <span class="text-[11px] font-medium text-zinc-500">Бонус, ₽</span>
                            <input v-model="amounts.bonus" type="text" :class="crmFieldFluid" @input="onCostExtrasInput">
                        </label>
                        <label class="space-y-1">
                            <span class="text-[11px] font-medium text-zinc-500">Доп. расходы</span>
                            <input v-model="amounts.additional_expenses" type="text" :class="crmFieldFluid" @input="onCostExtrasInput">
                        </label>
                        <label class="space-y-1">
                            <span class="text-[11px] font-medium text-zinc-500">Желаемая маржа, %</span>
                            <input
                                v-model="desiredMarginPercent"
                                type="number"
                                step="0.1"
                                max="99.9"
                                :class="crmFieldFluid"
                                placeholder="напр. 15"
                                @input="onDesiredMarginInput"
                            >
                        </label>
                    </div>
                </div>

                <div class="space-y-3">
                    <label class="block space-y-1">
                        <span class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Ставка заказчика, ₽</span>
                        <input
                            v-model="amounts.customer_rate"
                            type="text"
                            inputmode="decimal"
                            :class="crmFieldFluid"
                            placeholder="0"
                            @input="onCustomerRateInput"
                        >
                    </label>

                    <div class="grid gap-2 sm:grid-cols-2">
                        <label class="space-y-1">
                            <span class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Форма оплаты</span>
                            <select v-model="customerPaymentForm" :class="crmFieldFluid" @change="resolveDeductionRule(); scheduleRecalculate()">
                                <option value="">Не указано</option>
                                <option v-for="option in paymentFormOptions" :key="option.value" :value="option.value">
                                    {{ option.label }}
                                </option>
                            </select>
                        </label>
                        <label class="space-y-1">
                            <span class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Аванс, %</span>
                            <input v-model.number="schedulePercent" type="number" min="0" max="100" :class="crmFieldFluid">
                        </label>
                    </div>

                    <div v-if="Object.keys(pricedByCurrency).length && showCurrencyBreakdown" class="text-xs text-zinc-500">
                        Цена по валютам:
                        <span v-for="(amount, code) in pricedByCurrency" :key="code" class="ml-2 tabular-nums text-zinc-800 dark:text-zinc-200">
                            {{ formatMoney(amount, code) }}
                        </span>
                    </div>

                    <div class="rounded-lg border border-zinc-200 px-3 py-2 text-sm dark:border-zinc-800">
                        <div class="text-[11px] font-medium uppercase tracking-wide text-zinc-500">Расчётная маржа</div>
                        <div v-if="counterLoading" class="mt-1 text-zinc-500">Считаем…</div>
                        <template v-else-if="calculatedMarginPercent !== null">
                            <div class="mt-1 flex justify-between gap-2">
                                <span class="font-semibold tabular-nums">{{ calculatedMarginPercent }}%</span>
                                <span class="tabular-nums text-zinc-600 dark:text-zinc-300">{{ formatMoney(calculatedMarginAmount) }}</span>
                            </div>
                            <p class="mt-1 text-[11px] text-zinc-500">После вычетов KPI, бонуса и доп. расходов.</p>
                        </template>
                        <p v-else-if="counterResult?.warning" class="mt-1 text-sm text-amber-800 dark:text-amber-200">{{ counterResult.warning }}</p>
                        <p v-else-if="counterResult?.error" class="mt-1 text-sm text-rose-700 dark:text-rose-300">{{ counterResult.error }}</p>
                        <p v-else class="mt-1 text-xs text-zinc-500">Укажите желаемую маржу или ставку заказчика.</p>
                    </div>

                    <div class="flex flex-wrap items-start gap-2">
                        <div>
                            <button type="button" :class="crmBtnPrimary" @click="applyCustomerPrice">Сохранить цену в лид</button>
                            <p class="mt-1 max-w-[14rem] text-[11px] text-zinc-500">Пишет ставку заказчика и котировку в карточку лида.</p>
                        </div>
                        <div>
                            <button type="button" :class="crmBtnSecondary" @click="recalculateNow">Обновить расчёт</button>
                            <p class="mt-1 max-w-[12rem] text-[11px] text-zinc-500">Пересчитывает расчётную маржу без сохранения.</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <div class="grid gap-4 xl:grid-cols-[1.4fr,0.9fr]">
            <div class="space-y-4">
                <div class="flex items-center gap-2">
                    <h3 class="text-base font-semibold">Печатные формы</h3>
                    <ServiceHint>
                        <p>Каталог шаблонов — в «Настройки → Шаблоны печати».</p>
                    </ServiceHint>
                </div>

                <div class="space-y-3 rounded-2xl border border-emerald-200/80 bg-emerald-50/40 p-4 dark:border-emerald-900/60 dark:bg-emerald-950/25">
                    <div class="text-sm font-semibold text-emerald-950 dark:text-emerald-100">Коммерческое предложение</div>
                    <template v-if="!leadId">
                        <p class="text-xs text-emerald-900/80">Сохраните лид, чтобы создать печатную форму.</p>
                    </template>
                    <template v-else>
                        <div class="flex flex-wrap items-end gap-3">
                            <div class="min-w-[200px] flex-1 space-y-1">
                                <label class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Шаблон</label>
                                <select v-model="selectedTemplateId" :class="crmFieldFluid">
                                    <option value="">Выберите шаблон</option>
                                    <option
                                        v-for="template in printFormTemplateOptions"
                                        :key="template.id"
                                        :value="String(template.id)"
                                    >
                                        {{ templateOptionLabel(template) }}
                                    </option>
                                </select>
                            </div>
                            <button
                                type="button"
                                class="rounded-xl bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 disabled:opacity-50"
                                :disabled="!selectedTemplateId"
                                @click="createCommercialInCard"
                            >
                                Создать в карточке
                            </button>
                        </div>
                        <PrintWorkflowDocList :docs="commercialPrintDocs" :is-editable="true" :document-storage="{}" />
                    </template>
                </div>

                <div
                    v-if="proposalHtmlTemplateOptions.length"
                    class="space-y-3 rounded-2xl border border-sky-200/80 bg-sky-50/40 p-4 dark:border-sky-900/60 dark:bg-sky-950/25"
                >
                    <div class="text-sm font-semibold text-sky-950 dark:text-sky-100">HTML-шаблон КП</div>
                    <template v-if="leadId">
                        <div class="flex flex-wrap items-end gap-3">
                            <div class="min-w-[200px] flex-1 space-y-1">
                                <label class="text-xs font-medium text-zinc-600 dark:text-zinc-400">HTML-шаблон</label>
                                <select v-model="selectedHtmlTemplateId" :class="crmFieldFluid">
                                    <option value="">Выберите шаблон</option>
                                    <option
                                        v-for="template in proposalHtmlTemplateOptions"
                                        :key="template.id"
                                        :value="String(template.id)"
                                    >
                                        {{ template.name }}
                                    </option>
                                </select>
                            </div>
                            <button
                                type="button"
                                class="rounded-xl border border-sky-300 bg-white px-4 py-2 text-sm font-medium text-sky-900 disabled:opacity-50"
                                :disabled="!selectedHtmlTemplateId"
                                @click="previewHtmlProposal"
                            >
                                Preview
                            </button>
                            <button
                                type="button"
                                class="rounded-xl bg-sky-700 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                                :disabled="!selectedHtmlTemplateId"
                                @click="createHtmlCommercialInCard"
                            >
                                Сохранить PDF в карточке
                            </button>
                        </div>
                    </template>
                </div>
            </div>

            <div class="space-y-3 border border-zinc-200 p-4 dark:border-zinc-800">
                <h3 class="text-base font-semibold">История КП и конверсии</h3>
                <div
                    v-for="offer in offers"
                    :key="offer.id"
                    class="border border-zinc-200 p-3 text-sm dark:border-zinc-800"
                >
                    <div class="flex items-center justify-between gap-3">
                        <div class="font-medium">{{ offer.number || 'Черновик КП' }}</div>
                        <span class="text-xs text-zinc-500">{{ offer.sent_at ? 'отправлено' : offer.offer_date || '—' }}</span>
                    </div>
                    <div class="mt-2 text-zinc-500">
                        {{ offer.price ? formatMoney(offer.price, offer.currency) : 'Без цены' }}
                    </div>
                    <button
                        v-if="!offer.sent_at && offer.generated_file_path"
                        type="button"
                        class="mt-3 inline-flex items-center rounded-xl border border-zinc-200 px-3 py-1.5 text-sm"
                        @click="emit('send-offer', offer)"
                    >
                        Отправить по e-mail
                    </button>
                </div>
                <div v-if="offers.length === 0" class="text-sm text-zinc-500">Коммерческие предложения ещё не формировались.</div>
                <div v-if="orders.length" class="border border-zinc-200 p-3 text-sm dark:border-zinc-800">
                    <div :class="crmPageEyebrow">Создан заказ</div>
                    <div class="mt-2 font-medium">{{ orders[0].order_number }}</div>
                </div>
            </div>
        </div>
    </div>
</template>
