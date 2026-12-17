<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import ServiceHint from '@/Components/Crm/ServiceHint.vue';
import PrintWorkflowDocList from '@/Components/Orders/PrintWorkflowDocList.vue';
import { priceByCurrency, selectedOfferCostRollup } from '@/support/leadWizardPerformers.js';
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

const marginPercent = ref('');
const selectedRuleId = ref('');
const counterLoading = ref(false);
const counterResult = ref(null);
let debounceTimer = null;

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
            installments.push({ percent: 100, offset_days: 0, offset_unit: 'calendar_days', anchor: 'last_unloading', basis: 'ottn' });
        }
        installments[0] = { ...installments[0], percent };
        customerPaymentSchedule.value = { ...customerPaymentSchedule.value, installments };
    },
});

const selectedRule = computed(() => props.deductionRules.find(
    (rule) => String(rule.id) === String(selectedRuleId.value),
) ?? null);

const pricedByCurrency = computed(() => {
    const margin = Number(marginPercent.value);
    if (!Number.isFinite(margin)) {
        return commercialQuote.value?.price_by_currency ?? {};
    }

    return priceByCurrency(costRollup.value.by_currency, margin);
});

watch(
    () => props.deductionRules,
    (rules) => {
        if (selectedRuleId.value === '' && rules.length > 0) {
            selectedRuleId.value = String(rules[0].id);
            scheduleRecalculate();
        }
    },
    { immediate: true },
);

watch(
    () => [targetPrice.value, commercialQuote.value?.margin_percent],
    () => {
        if (targetPrice.value !== null && targetPrice.value !== undefined && targetPrice.value !== '') {
            amounts.customer_rate = String(targetPrice.value);
        }
        if (commercialQuote.value?.margin_percent != null && marginPercent.value === '') {
            marginPercent.value = String(commercialQuote.value.margin_percent);
        }
    },
    { immediate: true },
);

watch(costRollup, (rollup) => {
    calculatedCost.value = rollup.amount_rub;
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

function scheduleRecalculate() {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(recalculateCounter, 450);
}

async function recalculateCounter() {
    if (!selectedRuleId.value) {
        counterResult.value = { warning: 'Выберите условие вычета из списка.' };

        return;
    }

    const carrierRate = costRollup.value.amount_rub;
    if (carrierRate === null || carrierRate === undefined) {
        counterResult.value = { warning: 'Укажите ставки перевозчиков на вкладке «Финансы».' };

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
                kpi_deduction_rule_id: Number.parseInt(selectedRuleId.value, 10),
                customer_rate: parseAmount(amounts.customer_rate),
                carrier_rate: carrierRate,
                bonus: parseAmount(amounts.bonus) ?? 0,
                additional_expenses: parseAmount(amounts.additional_expenses) ?? 0,
            }),
        });

        counterResult.value = await response.json();
        if (counterResult.value?.summary?.margin_percent != null && marginPercent.value === '') {
            marginPercent.value = String(counterResult.value.summary.margin_percent);
        }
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

    const margin = Number(marginPercent.value);
    const marginValue = Number.isFinite(margin) ? margin : (counterResult.value?.summary?.margin_percent ?? null);
    if (marginValue != null) {
        marginPercent.value = String(marginValue);
    }

    commercialQuote.value = {
        margin_percent: marginValue,
        kpi_rule_id: selectedRuleId.value ? Number(selectedRuleId.value) : null,
        bonus: parseAmount(amounts.bonus) ?? 0,
        additional_expenses: parseAmount(amounts.additional_expenses) ?? 0,
        cost_by_currency: { ...costRollup.value.by_currency },
        price_by_currency: priceByCurrency(
            costRollup.value.by_currency,
            marginValue ?? 0,
        ),
        cost_rub: costRollup.value.amount_rub,
        price_rub: customerRate,
        rates: { ...costRollup.value.rates },
    };
}

function onMarginPercentInput() {
    if (!commercialQuote.value) {
        return;
    }

    const margin = Number(marginPercent.value);
    if (!Number.isFinite(margin)) {
        return;
    }

    commercialQuote.value = {
        ...commercialQuote.value,
        margin_percent: margin,
        price_by_currency: priceByCurrency(costRollup.value.by_currency, margin),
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

    const url = route('leads.proposal.html-preview', {
        lead: props.leadId,
        proposal_html_template_id: Number(selectedHtmlTemplateId.value),
    });

    window.open(url, '_blank', 'noopener,noreferrer');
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
        <section :class="`${crmPanel} space-y-4 p-5`">
            <div class="flex items-center gap-2">
                <h3 :class="crmSectionTitle">Считалка</h3>
                <ServiceHint>
                    <p>Ставка перевозчика берётся из выбранных оферт («Финансы»). Маржа и цена клиенту — здесь.</p>
                </ServiceHint>
            </div>

            <div class="grid gap-4 text-sm sm:grid-cols-2">
                <div>
                    <div class="text-xs font-medium uppercase tracking-wide text-zinc-500">Себестоимость, ₽</div>
                    <div class="mt-1 text-lg font-semibold tabular-nums">{{ formatMoney(costRollup.amount_rub) }}</div>
                    <ul v-if="Object.keys(costRollup.by_currency).length" class="mt-2 space-y-1 text-xs text-zinc-600 dark:text-zinc-400">
                        <li v-for="(amount, code) in costRollup.by_currency" :key="code">
                            {{ formatMoney(amount, code) }}
                            <span v-if="costRollup.rates[code]"> · курс {{ costRollup.rates[code] }}</span>
                        </li>
                    </ul>
                </div>
                <div class="space-y-2">
                    <label class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Ставка заказчика, ₽</label>
                    <input
                        v-model="amounts.customer_rate"
                        type="text"
                        inputmode="decimal"
                        :class="crmFieldFluid"
                        placeholder="0"
                        @input="scheduleRecalculate"
                    >
                </div>
            </div>

            <label class="block space-y-1">
                <span class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Условие вычета KPI</span>
                <select v-model="selectedRuleId" :class="crmFieldFluid" @change="scheduleRecalculate">
                    <option v-if="deductionRules.length === 0" value="">Нет активных правил</option>
                    <option v-for="rule in deductionRules" :key="rule.id" :value="String(rule.id)">
                        {{ rule.name }} · {{ rule.deduction_label }}
                    </option>
                </select>
            </label>

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="space-y-1">
                    <span class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Бонус, ₽</span>
                    <input v-model="amounts.bonus" type="text" :class="crmFieldFluid" @input="scheduleRecalculate">
                </label>
                <label class="space-y-1">
                    <span class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Доп. расходы (транспорт), ₽</span>
                    <input v-model="amounts.additional_expenses" type="text" :class="crmFieldFluid" @input="scheduleRecalculate">
                </label>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="space-y-1">
                    <span class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Маржа, %</span>
                    <input
                        v-model="marginPercent"
                        type="number"
                        step="0.1"
                        :class="crmFieldFluid"
                        @input="onMarginPercentInput"
                    >
                </label>
                <div />
            </div>

            <div v-if="Object.keys(pricedByCurrency).length" class="text-sm">
                <div class="text-xs font-medium text-zinc-500">Цена по валютам (наценка)</div>
                <ul class="mt-1 space-y-1">
                    <li v-for="(amount, code) in pricedByCurrency" :key="code" class="tabular-nums">
                        {{ formatMoney(amount, code) }}
                    </li>
                </ul>
            </div>

            <div v-if="counterLoading" class="text-sm text-zinc-500">Считаем маржу…</div>
            <div
                v-else-if="counterResult?.summary"
                class="rounded-xl border border-zinc-200 p-3 text-sm dark:border-zinc-800"
            >
                <div class="flex flex-wrap justify-between gap-2">
                    <span>Маржа</span>
                    <span class="font-semibold tabular-nums">{{ formatMoney(counterResult.summary.margin) }}</span>
                </div>
                <div class="text-xs text-zinc-500">{{ counterResult.summary.margin_percent }}% · {{ counterResult.summary.comment }}</div>
            </div>
            <p v-else-if="counterResult?.warning" class="text-sm text-amber-800 dark:text-amber-200">{{ counterResult.warning }}</p>
            <p v-else-if="counterResult?.error" class="text-sm text-rose-700 dark:text-rose-300">{{ counterResult.error }}</p>

            <div class="flex flex-wrap gap-2">
                <button type="button" :class="crmBtnPrimary" @click="applyCustomerPrice">
                    Применить цену
                </button>
                <button type="button" :class="crmBtnSecondary" @click="scheduleRecalculate">
                    Пересчитать
                </button>
            </div>

            <div class="grid gap-4 border-t border-zinc-200 pt-4 dark:border-zinc-800 sm:grid-cols-2">
                <label class="space-y-1">
                    <span class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Форма оплаты клиента</span>
                    <select v-model="customerPaymentForm" :class="crmFieldFluid">
                        <option value="">Не указано</option>
                        <option v-for="option in paymentFormOptions" :key="option.value" :value="option.value">
                            {{ option.label }}
                        </option>
                    </select>
                </label>
                <label class="space-y-1">
                    <span class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Аванс, %</span>
                    <input v-model.number="schedulePercent" type="number" min="0" max="100" :class="crmFieldFluid">
                    <p class="text-xs text-zinc-500">График: одна строка · 100% по умолчанию</p>
                </label>
            </div>
        </section>

        <div class="grid gap-4 xl:grid-cols-[1.4fr,0.9fr]">
            <div class="space-y-4">
                <div class="flex items-center gap-2">
                    <h3 class="text-base font-semibold">Печатные формы</h3>
                    <ServiceHint>
                        <p>
                            Каталог шаблонов — в разделе «Настройки → Шаблоны печати».
                            Выберите шаблон и нажмите «Создать в карточке» — черновик появится в списке ниже.
                        </p>
                    </ServiceHint>
                </div>

                <div class="space-y-3 rounded-2xl border border-emerald-200/80 bg-emerald-50/40 p-4 dark:border-emerald-900/60 dark:bg-emerald-950/25">
                    <div class="flex items-center gap-2">
                        <div class="text-sm font-semibold text-emerald-950 dark:text-emerald-100">Коммерческое предложение</div>
                        <ServiceHint>
                            <p>
                                Шаблоны для лида. Черновик DOCX сохраняется в карточке и доступен для предпросмотра и скачивания.
                            </p>
                        </ServiceHint>
                    </div>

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
                                class="rounded-xl bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 disabled:opacity-50 dark:bg-emerald-600"
                                :disabled="!selectedTemplateId"
                                @click="createCommercialInCard"
                            >
                                Создать в карточке
                            </button>
                        </div>

                        <PrintWorkflowDocList
                            :docs="commercialPrintDocs"
                            :is-editable="true"
                            :document-storage="{}"
                        />
                    </template>
                </div>

                <div
                    v-if="proposalHtmlTemplateOptions.length"
                    class="space-y-3 rounded-2xl border border-sky-200/80 bg-sky-50/40 p-4 dark:border-sky-900/60 dark:bg-sky-950/25"
                >
                    <div class="flex items-center gap-2">
                        <div class="text-sm font-semibold text-sky-950 dark:text-sky-100">HTML-шаблон КП</div>
                        <ServiceHint>
                            <p>
                                Конструктор шаблонов — в «Модули → Шаблоны КП». Здесь: preview → PDF в карточке → отправка по e-mail.
                            </p>
                        </ServiceHint>
                    </div>

                    <template v-if="!leadId">
                        <p class="text-xs text-sky-900/80">Сохраните лид, чтобы сформировать HTML-КП.</p>
                    </template>
                    <template v-else>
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
                                class="rounded-xl border border-sky-300 bg-white px-4 py-2 text-sm font-medium text-sky-900 hover:bg-sky-100 disabled:opacity-50 dark:border-sky-800 dark:bg-sky-950 dark:text-sky-100 dark:hover:bg-sky-900"
                                :disabled="!selectedHtmlTemplateId"
                                @click="previewHtmlProposal"
                            >
                                Preview
                            </button>
                            <button
                                type="button"
                                class="rounded-xl bg-sky-700 px-4 py-2 text-sm font-medium text-white hover:bg-sky-800 disabled:opacity-50 dark:bg-sky-600"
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
                        <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ offer.sent_at ? 'отправлено' : offer.offer_date || '—' }}</span>
                    </div>
                    <div class="mt-2 text-zinc-500 dark:text-zinc-400">
                        {{ offer.price ? formatMoney(offer.price, offer.currency) : 'Без цены' }}
                    </div>
                    <button
                        v-if="!offer.sent_at && offer.generated_file_path"
                        type="button"
                        class="mt-3 inline-flex items-center rounded-xl border border-zinc-200 px-3 py-1.5 text-sm hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                        @click="emit('send-offer', offer)"
                    >
                        Отправить по e-mail
                    </button>
                </div>
                <div v-if="offers.length === 0" class="text-sm text-zinc-500 dark:text-zinc-400">
                    Коммерческие предложения ещё не формировались.
                </div>
                <div v-if="orders.length" class="border border-zinc-200 p-3 text-sm dark:border-zinc-800">
                    <div :class="crmPageEyebrow">Создан заказ</div>
                    <div class="mt-2 font-medium">{{ orders[0].order_number }}</div>
                </div>
            </div>
        </div>
    </div>
</template>