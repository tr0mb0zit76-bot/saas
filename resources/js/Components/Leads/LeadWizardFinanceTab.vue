<script setup>
import { computed, ref, watch } from 'vue';
import { Plus, Star, Trash2 } from 'lucide-vue-next';
import {
    addLeadOfferToLeg,
    removeLeadOfferFromLeg,
    selectLeadOffer,
    selectedOfferCostRollup,
    stageLabel,
    updateLeadOffer,
} from '@/support/leadWizardPerformers.js';
import { crmBtnSecondary, crmFieldFluid, crmLabel } from '@/support/crmUi.js';

const performers = defineModel('performers', { type: Array, default: () => [] });
const calculatedCost = defineModel('calculatedCost', { type: [Number, String, null], default: null });
const targetPrice = defineModel('targetPrice', { type: [Number, String, null], default: null });
const targetCurrency = defineModel('targetCurrency', { type: String, default: 'RUB' });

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
        const response = await fetch(`${route('contractors.search')}?q=${encodeURICode(query)}&type=carrier&limit=100`, {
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

function encodeURICode(query) {
    return encodeURIComponent(query);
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

function formatMoney(value) {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    return new Intl.NumberFormat('ru-RU', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
    }).format(Number(value));
}
</script>

<template>
    <div class="space-y-6">
        <div>
            <h3 class="text-base font-semibold">Финансы</h3>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                Соберите оферты перевозчиков по плечам и отметьте победителя (★). Цену клиенту считайте на вкладке «Коммерческое».
            </p>
        </div>

        <section class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
            <h4 class="text-sm font-semibold uppercase tracking-[0.12em] text-zinc-500">Себестоимость (★)</h4>
            <div class="flex flex-wrap gap-3 text-sm">
                <span
                    v-for="(amount, code) in rollup.by_currency"
                    :key="code"
                    class="rounded-lg border border-zinc-200 px-3 py-1.5 tabular-nums dark:border-zinc-700"
                >
                    {{ formatMoney(amount) }} {{ code }}
                </span>
                <span v-if="Object.keys(rollup.by_currency).length === 0" class="text-zinc-500">Нет выбранных ставок</span>
            </div>
            <div class="text-sm">
                <span class="text-zinc-500">Итого в ₽:</span>
                <span class="ml-2 font-medium tabular-nums">{{ formatMoney(rollup.amount_rub) }}</span>
            </div>
            <p v-if="targetPrice" class="text-xs text-zinc-500">
                Цена клиенту сейчас: {{ formatMoney(targetPrice) }} {{ targetCurrency }} (правка на «Коммерческом»).
            </p>
        </section>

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
                class="space-y-3 rounded-xl border p-3"
                :class="offer.selected
                    ? 'border-amber-300 bg-amber-50/40 dark:border-amber-800 dark:bg-amber-950/20'
                    : 'border-zinc-100 dark:border-zinc-800'"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded-lg border px-2 py-1 text-xs"
                        :class="offer.selected
                            ? 'border-amber-400 text-amber-800 dark:text-amber-200'
                            : 'border-zinc-200 text-zinc-500'"
                        @click="chooseOffer(legIndex, offer.id)"
                    >
                        <Star class="h-3.5 w-3.5" :fill="offer.selected ? 'currentColor' : 'none'" />
                        {{ offer.selected ? 'Выбрано' : 'Выбрать' }}
                    </button>
                    <button
                        type="button"
                        class="ml-auto inline-flex rounded-lg border border-rose-200 p-1.5 text-rose-600"
                        @click="removeOffer(legIndex, offer.id)"
                    >
                        <Trash2 class="h-3.5 w-3.5" />
                    </button>
                </div>

                <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                    <div class="relative space-y-2 md:col-span-2">
                        <label :class="crmLabel">Перевозчик</label>
                        <input
                            :value="carrierInputValue(legIndex, offer)"
                            type="text"
                            :class="crmFieldFluid"
                            placeholder="Поиск перевозчика"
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
                                <span class="text-xs text-zinc-500">{{ contractor.inn || 'Без ИНН' }}</span>
                            </button>
                        </div>
                    </div>
                    <div class="space-y-2">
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
                    <div class="space-y-2">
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
                    <div v-if="offer.currency !== 'RUB'" class="space-y-2">
                        <label :class="crmLabel">Курс к ₽</label>
                        <input
                            :value="offer.exchange_rate"
                            type="number"
                            min="0"
                            step="0.0001"
                            :class="crmFieldFluid"
                            @input="patchOffer(legIndex, offer.id, { exchange_rate: $event.target.value === '' ? null : Number($event.target.value) })"
                        >
                    </div>
                    <div class="space-y-2">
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
                    <div class="space-y-2 md:col-span-2">
                        <label :class="crmLabel">Заметка</label>
                        <input
                            :value="offer.note ?? ''"
                            type="text"
                            :class="crmFieldFluid"
                            @input="patchOffer(legIndex, offer.id, { note: $event.target.value || null })"
                        >
                    </div>
                </div>
            </div>
        </section>

        <section
            v-if="routePriceBenchmark?.available"
            class="space-y-3 rounded-xl border border-sky-200 bg-sky-50/60 p-4 dark:border-sky-900/40 dark:bg-sky-950/20"
        >
            <div>
                <h4 class="text-sm font-semibold text-sky-950 dark:text-sky-100">Похожие перевозки</h4>
                <p class="mt-1 text-xs text-sky-900/80 dark:text-sky-100/80">
                    «{{ routePriceBenchmark.loading_location || '—' }} → {{ routePriceBenchmark.unloading_location || '—' }}»
                    · выборка {{ routePriceBenchmark.sample_size }}
                </p>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <article class="rounded-lg border border-sky-200/70 bg-white/80 p-3 dark:border-sky-900/30 dark:bg-zinc-950/40">
                    <div class="text-xs uppercase tracking-wide text-zinc-500">Ставка заказчика</div>
                    <div class="mt-1 text-sm tabular-nums">
                        {{ formatMoney(routePriceBenchmark.customer_rate.min) }} —
                        {{ formatMoney(routePriceBenchmark.customer_rate.avg) }} —
                        {{ formatMoney(routePriceBenchmark.customer_rate.max) }}
                        {{ routePriceBenchmark.customer_rate.currency }}
                    </div>
                </article>
                <article class="rounded-lg border border-sky-200/70 bg-white/80 p-3 dark:border-sky-900/30 dark:bg-zinc-950/40">
                    <div class="text-xs uppercase tracking-wide text-zinc-500">Ставка перевозчика</div>
                    <div class="mt-1 text-sm tabular-nums">
                        {{ formatMoney(routePriceBenchmark.carrier_rate.min) }} —
                        {{ formatMoney(routePriceBenchmark.carrier_rate.avg) }} —
                        {{ formatMoney(routePriceBenchmark.carrier_rate.max) }}
                        {{ routePriceBenchmark.carrier_rate.currency }}
                    </div>
                </article>
            </div>
        </section>
    </div>
</template>
