import { blankPerformer, normalizePerformer } from '@/support/orderPerformers.js';
import { stageLabel, stageMatches } from '@/support/orderPrintFormSlots.js';
import { toStageKey } from '@/support/orderStageKey.js';
import {
    blankLeadRoutePoint,
    normalizeRoutePointSequences,
} from '@/support/leadWizardRoute.js';
import { blankSingleInstallmentSchedule, normalizePaymentSchedule } from '@/support/orderPaymentScheduleUi.js';

let offerSeq = 0;

export function newLeadOfferId() {
    offerSeq += 1;
    return `lo_${Date.now().toString(36)}_${offerSeq}`;
}

export function blankLeadOffer(overrides = {}) {
    const currency = String(overrides.currency ?? 'RUB').trim().toUpperCase() || 'RUB';

    return normalizeLeadOffer({
        id: newLeadOfferId(),
        contractor_id: null,
        contractor_name: null,
        amount: null,
        currency,
        exchange_rate: currency === 'RUB' ? 1 : null,
        payment_form: null,
        payment_schedule: blankSingleInstallmentSchedule(),
        selected: false,
        note: null,
        source: 'manual',
        ...overrides,
    });
}

export function normalizeLeadOffer(offer = {}) {
    const currency = String(offer?.currency ?? 'RUB').trim().toUpperCase() || 'RUB';
    let amount = null;
    if (offer?.amount !== null && offer?.amount !== undefined && offer?.amount !== '') {
        const numeric = Number(offer.amount);
        if (Number.isFinite(numeric)) {
            amount = numeric;
        }
    }

    let exchangeRate = offer?.exchange_rate;
    if (currency === 'RUB') {
        exchangeRate = 1;
    } else if (exchangeRate !== null && exchangeRate !== undefined && exchangeRate !== '') {
        const numeric = Number(exchangeRate);
        exchangeRate = Number.isFinite(numeric) ? numeric : null;
    } else {
        exchangeRate = null;
    }

    const schedule = offer?.payment_schedule && typeof offer.payment_schedule === 'object'
        ? normalizePaymentSchedule(offer.payment_schedule)
        : blankSingleInstallmentSchedule();

    return {
        id: String(offer?.id ?? newLeadOfferId()).slice(0, 64),
        contractor_id: offer?.contractor_id != null && offer?.contractor_id !== ''
            ? Number(offer.contractor_id)
            : null,
        contractor_name: offer?.contractor_name ? String(offer.contractor_name) : null,
        amount,
        currency,
        exchange_rate: exchangeRate,
        payment_form: offer?.payment_form == null || offer?.payment_form === ''
            ? null
            : String(offer.payment_form),
        payment_schedule: schedule,
        selected: Boolean(offer?.selected),
        note: offer?.note ? String(offer.note) : null,
        source: offer?.source ? String(offer.source) : 'manual',
    };
}

function projectFromSelected(stage, offers, defaultCurrency = 'RUB') {
    const list = Array.isArray(offers) ? offers.map((offer) => normalizeLeadOffer(offer)) : [];
    let selectedCount = 0;
    list.forEach((offer) => {
        if (offer.selected) {
            selectedCount += 1;
        }
    });
    if (list.length === 1 && selectedCount === 0) {
        list[0].selected = true;
        selectedCount = 1;
    }
    if (selectedCount > 1) {
        let kept = false;
        list.forEach((offer) => {
            if (offer.selected && !kept) {
                kept = true;
            } else {
                offer.selected = false;
            }
        });
    }

    const selected = list.find((offer) => offer.selected) ?? (list.length === 1 ? list[0] : null);

    return {
        stage: toStageKey(stage) || 'leg_1',
        contractor_id: selected?.contractor_id ?? null,
        contractor_name: selected?.contractor_name ?? null,
        estimated_cost: selected?.amount ?? null,
        currency: selected?.currency ?? (defaultCurrency || 'RUB'),
        exchange_rate: selected?.exchange_rate ?? (selected ? null : 1),
        payment_form: selected?.payment_form ?? null,
        payment_schedule: selected?.payment_schedule ?? blankSingleInstallmentSchedule(),
        offers: list,
    };
}

export function normalizeLeadPerformer(performer = {}, defaultCurrency = 'RUB') {
    const normalized = normalizePerformer(performer);
    let offers = Array.isArray(performer?.offers) ? performer.offers.map((offer) => normalizeLeadOffer(offer)) : [];

    if (offers.length === 0) {
        const hasCost = performer?.estimated_cost !== null && performer?.estimated_cost !== undefined && performer?.estimated_cost !== '';
        const hasContractor = performer?.contractor_id != null && performer?.contractor_id !== '';
        if (hasCost || hasContractor) {
            offers = [normalizeLeadOffer({
                id: `lo_migrated_${toStageKey(normalized.stage) || 'leg_1'}`,
                contractor_id: normalized.contractor_id,
                contractor_name: normalized.contractor_name,
                amount: performer.estimated_cost,
                currency: performer.currency ?? defaultCurrency,
                exchange_rate: 1,
                payment_form: performer.payment_form,
                payment_schedule: performer.payment_schedule,
                selected: true,
                source: 'migrated',
            })];
        }
    }

    return projectFromSelected(normalized.stage, offers, defaultCurrency);
}

export function defaultLeadPerformers(defaultCurrency = 'RUB') {
    return [normalizeLeadPerformer(blankPerformer('leg_1'), defaultCurrency)];
}

export function normalizeLeadPerformers(performers, defaultCurrency = 'RUB') {
    if (!Array.isArray(performers) || performers.length === 0) {
        return defaultLeadPerformers(defaultCurrency);
    }

    return performers.map((performer) => normalizeLeadPerformer(performer, defaultCurrency));
}

export function selectedOfferCostRollup(performers) {
    const byCurrency = {};
    const rates = {};
    let amountRub = 0;
    let has = false;

    (Array.isArray(performers) ? performers : []).forEach((performer) => {
        const offers = Array.isArray(performer?.offers) ? performer.offers : [];
        let selected = offers.find((offer) => offer?.selected);
        if (!selected && offers.length === 1) {
            selected = offers[0];
        }
        if (!selected || selected.amount === null || selected.amount === undefined || selected.amount === '') {
            return;
        }

        const amount = Number(selected.amount);
        if (!Number.isFinite(amount)) {
            return;
        }

        const currency = String(selected.currency ?? 'RUB').trim().toUpperCase() || 'RUB';
        const rate = currency === 'RUB' ? 1 : Number(selected.exchange_rate);
        if (!Number.isFinite(rate)) {
            return;
        }

        has = true;
        byCurrency[currency] = (byCurrency[currency] ?? 0) + amount;
        if (currency !== 'RUB') {
            rates[currency] = rate;
        }
        amountRub += amount * rate;
    });

    return {
        amount_rub: has ? Math.round(amountRub * 100) / 100 : null,
        by_currency: byCurrency,
        rates,
    };
}

/** @deprecated use selectedOfferCostRollup */
export function leadPerformerCostRollup(performers) {
    const rollup = selectedOfferCostRollup(performers);
    const currencies = Object.keys(rollup.by_currency);
    const mixed = currencies.length > 1;

    return {
        amount: rollup.amount_rub,
        currency: 'RUB',
        mixed,
        by_currency: rollup.by_currency,
    };
}

export function priceByCurrency(costByCurrency, marginPercent) {
    const factor = 1 + (Number(marginPercent) || 0) / 100;
    const priced = {};
    Object.entries(costByCurrency || {}).forEach(([currency, amount]) => {
        priced[currency] = Math.round(Number(amount) * factor * 100) / 100;
    });

    return priced;
}

/** True margin on sell: customer_rate = cost / (1 − margin%). */
export function customerRateFromDesiredMargin(costRub, marginPercent) {
    const cost = Number(costRub);
    const margin = Number(marginPercent);
    if (!Number.isFinite(cost) || cost < 0 || !Number.isFinite(margin) || margin >= 100) {
        return null;
    }

    return Math.round((cost / (1 - margin / 100)) * 100) / 100;
}

/** Scale per-currency costs so RUB total matches the chosen customer rate. */
export function scaleCostByCurrencyToRate(costByCurrency, costRub, customerRate) {
    const cost = Number(costRub);
    const rate = Number(customerRate);
    if (!Number.isFinite(cost) || cost <= 0 || !Number.isFinite(rate) || rate < 0) {
        return {};
    }

    const factor = rate / cost;
    const priced = {};
    Object.entries(costByCurrency || {}).forEach(([currency, amount]) => {
        priced[currency] = Math.round(Number(amount) * factor * 100) / 100;
    });

    return priced;
}

export function selectLeadOffer(performers, legIndex, offerId) {
    const next = normalizeLeadPerformers(performers).map((performer, index) => {
        if (index !== legIndex) {
            return performer;
        }

        const offers = performer.offers.map((offer) => ({
            ...offer,
            selected: offer.id === offerId,
        }));

        return projectFromSelected(performer.stage, offers, performer.currency);
    });

    return next;
}

export function addLeadOfferToLeg(performers, legIndex, offerOverrides = {}) {
    const next = normalizeLeadPerformers(performers).map((performer, index) => {
        if (index !== legIndex) {
            return performer;
        }

        const offers = [...performer.offers, blankLeadOffer(offerOverrides)];

        return projectFromSelected(performer.stage, offers, performer.currency);
    });

    return next;
}

export function removeLeadOfferFromLeg(performers, legIndex, offerId) {
    const next = normalizeLeadPerformers(performers).map((performer, index) => {
        if (index !== legIndex) {
            return performer;
        }

        const offers = performer.offers.filter((offer) => offer.id !== offerId);

        return projectFromSelected(performer.stage, offers, performer.currency);
    });

    return next;
}

export function updateLeadOffer(performers, legIndex, offerId, patch) {
    const next = normalizeLeadPerformers(performers).map((performer, index) => {
        if (index !== legIndex) {
            return performer;
        }

        const offers = performer.offers.map((offer) => (
            offer.id === offerId ? normalizeLeadOffer({ ...offer, ...patch, id: offer.id }) : offer
        ));

        return projectFromSelected(performer.stage, offers, performer.currency);
    });

    return next;
}

export function nextLeadLegStage(performers) {
    const maxIndex = (Array.isArray(performers) ? performers : []).reduce((acc, performer) => {
        const match = String(performer?.stage ?? '').match(/^leg_(\d+)$/i);
        if (!match) {
            return acc;
        }

        return Math.max(acc, Number.parseInt(match[1], 10));
    }, 0);

    return `leg_${maxIndex + 1}`;
}

export function syncLeadRoutePointsFromPerformers(routePoints, performers) {
    const performerStages = (Array.isArray(performers) ? performers : defaultLeadPerformers())
        .map((performer) => toStageKey(performer.stage) || 'leg_1');

    if (performerStages.length === 0) {
        return [];
    }

    const existingPoints = Array.isArray(routePoints)
        ? routePoints.map((point, index) => ({
            ...blankLeadRoutePoint(point.type ?? 'loading', Number(point.sequence ?? (index + 1)), toStageKey(point.stage ?? performerStages[0]) || performerStages[0]),
            ...point,
            stage: toStageKey(point.stage ?? performerStages[0]) || performerStages[0],
        }))
        : [];

    const nextPoints = [];

    performerStages.forEach((stage) => {
        const stagePoints = existingPoints.filter((point) => stageMatches(point.stage, stage));
        const normalizedStagePoints = stagePoints.map((point) => ({
            ...point,
            stage,
        }));

        if (!normalizedStagePoints.some((point) => point.type === 'loading')) {
            normalizedStagePoints.unshift(blankLeadRoutePoint('loading', 0, stage));
        }

        if (!normalizedStagePoints.some((point) => point.type === 'unloading')) {
            normalizedStagePoints.push(blankLeadRoutePoint('unloading', 0, stage));
        }

        nextPoints.push(...normalizedStagePoints);
    });

    return normalizeRoutePointSequences(nextPoints);
}

export function addLeadPerformer(performers, routePoints, defaultCurrency = 'RUB') {
    const stage = nextLeadLegStage(performers);
    const nextPerformers = [
        ...normalizeLeadPerformers(performers, defaultCurrency),
        normalizeLeadPerformer(blankPerformer(stage), defaultCurrency),
    ];

    return {
        performers: nextPerformers,
        routePoints: syncLeadRoutePointsFromPerformers(routePoints, nextPerformers),
    };
}

export function removeLeadPerformerAt(performers, routePoints, index) {
    const normalizedPerformers = normalizeLeadPerformers(performers);

    if (normalizedPerformers.length <= 1 || index < 0 || index >= normalizedPerformers.length) {
        return {
            performers: normalizedPerformers,
            routePoints: syncLeadRoutePointsFromPerformers(routePoints, normalizedPerformers),
        };
    }

    const removedStage = normalizedPerformers[index].stage;
    const nextPerformers = normalizedPerformers.filter((_, performerIndex) => performerIndex !== index);
    const filteredRoutePoints = (Array.isArray(routePoints) ? routePoints : [])
        .filter((point) => !stageMatches(point.stage, removedStage));

    return {
        performers: nextPerformers,
        routePoints: syncLeadRoutePointsFromPerformers(filteredRoutePoints, nextPerformers),
    };
}

export function routePointsWithIndicesForLeg(routePoints, stage) {
    const result = [];

    (Array.isArray(routePoints) ? routePoints : []).forEach((point, globalIndex) => {
        if (stageMatches(point.stage, stage)) {
            result.push({ point, globalIndex });
        }
    });

    return result.sort(
        (left, right) => Number(left.point.sequence ?? 0) - Number(right.point.sequence ?? 0),
    );
}

export { stageLabel, stageMatches };
