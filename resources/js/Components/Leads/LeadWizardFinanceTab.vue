<script setup>
import { computed, ref, watch } from 'vue';
import { Plus, Star, Trash2 } from 'lucide-vue-next';
import PaymentTermsWizardBlock from '@/Pages/Orders/Components/PaymentTermsWizardBlock.vue';
import {
    addLeadOfferToLeg,
    removeLeadOfferFromLeg,
    selectLeadOffer,
    selectedOfferCostRollup,
    stageLabel,
    updateLeadOffer,
} from '@/support/leadWizardPerformers.js';
import { crmBtnSecondary, crmFieldFluid, crmLabel } from '@/support/crmUi.js';
import { taxIdSearchLine } from '@/support/contractorPartyAutofill.js';

const performers = defineModel('performers', { type: Array, default: () => [] });
const calculatedCost = defineModel('calculatedCost', { type: [Number, String, null], default: null });

const props = defineProps({
    currencyOptions: { type: Array, default: () => [] },
    paymentFormOptions: { type: Array, default: () => [] },
    routePriceBenchmark: { type: Object, default: null },
    routePoints: { type: Array, default: () => [] },
});

const carrierQuery = ref({});
const carrierResults = ref({});
const carrierTimers = {};
const rollup = computed(() => selectedOfferCostRollup(performers.value));

watch(rollup, (value) => {
    calculatedCost.value = value.amount_rub;
}, { immediate: true });

function legCorridor(stage) {
    const points = (props.routePoints ?? [])
        .filter((point) => String(point.stage) === String(stage))
        .sort((a, b) => Number(a.sequence ?? 0) - Number(b.sequence ?? 0));
    const loading = points.find((point) => point.type === 'loading')?.address;
    const unloading = [...points].reverse().find((point) => point.type === 'unloading')?.address;
    if (!loading && !unloading) {
        return '';
    }

    return `${loading || '—'} → ${unloading || '—'}`;
}

function addOffer(legIndex) {
    performers.value = addLeadOfferToLeg(performers.value, legIndex, {
        currency: 'RUB',
        selected: (performers.value[legIndex]?.offers?.length ?? 0) === 0,
    });
}

function removeOffer(legIndex, offerId) {
    performers.value = removeLeadOfferFromLeg(performers.value, legIndex, offerId);
}

function chooseOffer(legIndex, offerId) {
    performers.value = selectLeadOffer(performers.value, legIndex, offerId);
}

function patchOffer(legIndex, offerId, patch) {
    performers.value = updateLeadOffer(performers.value, legIndex, offerId, patch);
}

function onCurrencyChange(legIndex, offerId, currency) {
    patchOffer(legIndex, offerId, {
        currency,
        exchange_rate: currency === 'RUB' ? 1 : null,
    });
}

function queueCarrierSearch(legIndex, offerId, query) {
    const key = `${legIndex}:${offerId}`;
    carrierQuery.value = { ...carrierQuery.value, [key]: query };
    clearTimeout(carrierTimers[key]);
    if (String(query ?? '').trim().length < 2) {
        carrierResults.value = { ...carrierResults.value, [key]: [] };
        return;
    }
    carrierTimers[key] = window.setTimeout(() => fetchCarriers(legIndex, offerId, query), 300);
}

async function fetchCarriers(legIndex, offerId, query) {
    const key = `${legIndex}:${offerId}`;
    try {
        const response = await fetch(`${route('contractors.search')}?q=${encodeURIComponent(query)}&type=carrier&limit=100`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        const data = await response.json();
        carrierResults.value = {
            ...carrierResults.value,
            [key]: Array.isArray(data.contractors) ? data.contractors : [],
        };
    } catch {
        carrierResults.value = { ...carrierResults.value, [key]: [] };
    }
}

function selectCarrier(legIndex, offerId, contractor) {
    patchOffer(legIndex, offerId, {
        contractor_id: contractor.id,
        contractor_name: contractor.name ?? '',
    });
    const key = `${legIndex}:${offerId}`;
    carrierQuery.value = { ...carrierQuery.value, [key]: contractor.name ?? '' };
    carrierResults.value = { ...carrierResults.value, [key]: [] };
}

function carrierInputValue(legIndex, offer) {
    const key = `${legIndex}:${offer.id}`;
    if (carrierQuery.value[key] !== undefined && carrierQuery.value[key] !== null) {
        return carrierQuery.value[key];
    }

    return offer.contractor_name || '';
}

function ensureOfferSchedule(offer) {
    if (!offer.payment_schedule || typeof offer.payment_schedule !== 'object') {
        offer.payment_schedule = { installments: [] };
    }

    return offer.payment_schedule;
}

function formatMoney(value) {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    return new Intl.NumberFormat('ru-RU', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
    }).format(Number(value));
}

const costHint = computed(() => {
    const parts = Object.entries(rollup.value.by_currency || {}).map(
        ([code, amount]) => `${formatMoney(amount)} ${code}`,
    );
    if (parts.length === 0) {
        return 'Нет выбранных ставок';
    }
    if (parts.length === 1 && Object.keys(rollup.value.by_currency)[0] === 'RUB') {
        return `★ ${parts[0]}`;
    }

    return `★ ${parts.join(' + ')} · ≈ ${formatMoney(rollup.value.amount_rub)} ₽`;
});
</script>

<template>
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h3 class="text-base font-semibold">Финансы</h3>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                    Оферты перевозчиков по плечам. Цену клиенту — на «Коммерческом».
                </p>
            </div>
            <p class="text-xs tabular-nums text-zinc-500 dark:text-zinc-400">{{ costHint }}</p>
        </div>

        <section
            v-for="(performer, legIndex) in performers"
            :key="`finance-leg-${performer.stage}-${legIndex}`"
            class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-800"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h4 class="text-sm font-semibold">{{ stageLabel(performer.stage) }}</h4>
                    <p v-if="legCorridor(performer.stage)" class="text-xs text-zinc-500">{{ legCorridor(performer.stage) }}</p>
                </div>
                <button type="button" :class="crmBtnSecondary" @click="addOffer(legIndex)">
                    <Plus class="h-4 w-4" />
                    Добавить вариант
                </button>
            </div>

            <div v-if="(performer.offers ?? []).length === 0" class="text-sm text-zinc-500">
                Нет оферт — добавьте вариант перевозчика.
            </div>

            <div
                v-for="offer in performer.offers"
                :key="offer.id"
                class="space-y-2 rounded-xl border p-3"
                :class="offer.selected
                    ? 'border-amber-300 bg-amber-50/40 dark:border-amber-800 dark:bg-amber-950/20'
                    : 'border-zinc-100 dark:border-zinc-800'"
            >
                <div class="flex flex-wrap items-end gap-2">
                    <button
                        type="button"
                        class="mb-0.5 inline-flex h-10 items-center gap-1 rounded-lg border px-2 text-xs"
                        :class="offer.selected
                            ? 'border-amber-400 text-amber-800 dark:text-amber-200'
                            : 'border-zinc-200 text-zinc-500'"
                        @click="chooseOffer(legIndex, offer.id)"
                    >
                        <Star class="h-3.5 w-3.5" :fill="offer.selected ? 'currentColor' : 'none'" />
                    </button>

                    <div class="relative min-w-[12rem] flex-[2_1_12rem]">
                        <label :class="crmLabel">Перевозчик</label>
                        <input
                            :value="carrierInputValue(legIndex, offer)"
                            type="text"
                            :class="crmFieldFluid"
                            placeholder="Поиск"
                            @input="queueCarrierSearch(legIndex, offer.id, $event.target.value)"
                        >
                        <div
                            v-if="carrierResults[`${legIndex}:${offer.id}`]?.length"
                            class="absolute z-20 mt-1 max-h-48 w-full overflow-auto rounded-xl border border-zinc-200 bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-900"
                        >
                            <button
                                v-for="contractor in carrierResults[`${legIndex}:${offer.id}`]"
                                :key="contractor.id"
                                type="button"
                                class="flex w-full flex-col px-3 py-2 text-left hover:bg-zinc-50 dark:hover:bg-zinc-800"
                                @click="selectCarrier(legIndex, offer.id, contractor)"
                            >
                                <span class="text-sm font-medium">{{ contractor.name }}</span>
                                <span class="text-xs text-zinc-500">{{ taxIdSearchLine(contractor) }}</span>
                            </button>
                        </div>
                    </div>

                    <div class="min-w-[7rem] flex-[1_1_7rem]">
                        <label :class="crmLabel">Ставка</label>
                        <input
                            :value="offer.amount"
                            type="number"
                            min="0"
                            step="0.01"
                            :class="crmFieldFluid"
                            @input="patchOffer(legIndex, offer.id, { amount: $event.target.value === '' ? null : Number($event.target.value) })"
                        >
                    </div>

                    <div class="min-w-[5.5rem] flex-[0_1_5.5rem]">
                        <label :class="crmLabel">Валюта</label>
                        <select
                            :value="offer.currency"
                            :class="crmFieldFluid"
                            @change="onCurrencyChange(legIndex, offer.id, $event.target.value)"
                        >
                            <option v-for="option in currencyOptions" :key="option.value" :value="option.value">
                                {{ option.label }}
                            </option>
                        </select>
                    </div>

                    <div v-if="offer.currency !== 'RUB'" class="min-w-[6rem] flex-[0_1_6rem]">
                        <label :class="crmLabel">Курс → ₽</label>
                        <input
                            :value="offer.exchange_rate"
                            type="number"
                            min="0"
                            step="0.0001"
                            :class="crmFieldFluid"
                            @input="patchOffer(legIndex, offer.id, { exchange_rate: $event.target.value === '' ? null : Number($event.target.value) })"
                        >
                    </div>

                    <div class="min-w-[9rem] flex-[1_1_9rem]">
                        <label :class="crmLabel">Форма оплаты</label>
                        <select
                            :value="offer.payment_form ?? ''"
                            :class="crmFieldFluid"
                            @change="patchOffer(legIndex, offer.id, { payment_form: $event.target.value || null })"
                        >
                            <option value="">Не указано</option>
                            <option v-for="option in paymentFormOptions" :key="option.value" :value="option.value">
                                {{ option.label }}
                            </option>
                        </select>
                    </div>

                    <button
                        type="button"
                        class="mb-0.5 inline-flex h-10 items-center rounded-lg border border-rose-200 px-2 text-rose-600"
                        @click="removeOffer(legIndex, offer.id)"
                    >
                        <Trash2 class="h-3.5 w-3.5" />
                    </button>
                </div>

                <details class="rounded-lg border border-zinc-100 px-3 py-2 dark:border-zinc-800">
                    <summary class="cursor-pointer text-xs font-medium text-zinc-600 dark:text-zinc-300">
                        Условия оплаты
                    </summary>
                    <div class="mt-2">
                        <PaymentTermsWizardBlock
                            :key="`lead-offer-pay-${offer.id}`"
                            :schedule="ensureOfferSchedule(offer)"
                            :total-amount="offer.amount"
                            :currency="offer.currency"
                            :route-points="routePoints"
                            order-date=""
                            :editable-summary="false"
                        />
                    </div>
                </details>
            </div>
        </section>

        <section
            v-if="routePriceBenchmark?.available"
            class="space-y-2 rounded-xl border border-sky-200 bg-sky-50/60 p-3 text-sm dark:border-sky-900/40 dark:bg-sky-950/20"
        >
            <div class="font-medium text-sky-950 dark:text-sky-100">Похожие перевозки</div>
            <p class="text-xs text-sky-900/80 dark:text-sky-100/80">
                «{{ routePriceBenchmark.loading_location || '—' }} → {{ routePriceBenchmark.unloading_location || '—' }}»
                · {{ routePriceBenchmark.sample_size }}
            </p>
        </section>
    </div>
</template>
