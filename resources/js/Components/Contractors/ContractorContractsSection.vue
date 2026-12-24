<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { crmFieldFluid } from '@/support/crmUi.js';

const props = defineProps({
    contractorId: { type: [Number, String], required: true },
    contracts: { type: Array, default: () => [] },
    ownCompanyOptions: { type: Array, default: () => [] },
    contractorType: { type: String, default: 'customer' },
});

const editingId = ref(null);
const form = reactive(blankForm());

const defaultParty = computed(() => (props.contractorType === 'carrier' ? 'carrier' : 'customer'));

watch(
    () => props.contractorId,
    () => {
        editingId.value = null;
        Object.assign(form, blankForm());
    },
);

function blankForm() {
    return {
        own_company_id: props.ownCompanyOptions[0]?.id ?? '',
        party: props.contractorType === 'carrier' ? 'carrier' : 'customer',
        kind: 'framework',
        number: '',
        contract_date: '',
        numbering: 'ours',
        our_number: '',
        our_date: '',
        status: 'active',
        valid_from: '',
        valid_to: '',
        is_default: true,
        parent_id: '',
        amendment_number: '',
        amendment_date: '',
        file: null,
    };
}

function startCreate() {
    editingId.value = null;
    Object.assign(form, blankForm());
    form.party = defaultParty.value;
}

function startEdit(contract) {
    editingId.value = contract.id;
    Object.assign(form, {
        own_company_id: contract.own_company_id ?? '',
        party: contract.party ?? 'customer',
        kind: contract.kind ?? 'framework',
        number: contract.number ?? '',
        contract_date: contract.contract_date ?? '',
        numbering: contract.numbering ?? 'ours',
        our_number: contract.our_number ?? '',
        our_date: contract.our_date ?? '',
        status: contract.status ?? 'active',
        valid_from: contract.valid_from ?? '',
        valid_to: contract.valid_to ?? '',
        is_default: Boolean(contract.is_default),
        parent_id: contract.parent_id ?? '',
        amendment_number: contract.amendment_number ?? '',
        amendment_date: contract.amendment_date ?? '',
        file: null,
    });
}

function payload() {
    const data = new FormData();
    Object.entries(form).forEach(([key, value]) => {
        if (key === 'file') {
            if (value instanceof File) {
                data.append('file', value);
            }
            return;
        }
        if (key === 'is_default') {
            data.append(key, value ? '1' : '0');
            return;
        }
        if (value === null || value === undefined) {
            return;
        }
        data.append(key, String(value));
    });
    if (editingId.value) {
        data.append('_method', 'patch');
    }
    return data;
}

function save() {
    const url = editingId.value
        ? route('contractors.contracts.update', [props.contractorId, editingId.value])
        : route('contractors.contracts.store', props.contractorId);

    router.post(url, payload(), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => startCreate(),
    });
}

function remove(contract) {
    if (!window.confirm('Удалить договор?')) {
        return;
    }
    router.delete(route('contractors.contracts.destroy', [props.contractorId, contract.id]), { preserveScroll: true });
}

function partyLabel(party) {
    return party === 'carrier' ? 'Перевозчик' : 'Заказчик';
}

function statusLabel(status) {
    return {
        draft: 'Черновик',
        active: 'Действует',
        expired: 'Закончился',
        terminated: 'Расторгнут',
    }[status] ?? status;
}

function numberingLabel(numbering) {
    return numbering === 'counterparty' ? 'Форма контрагента' : 'Наша форма';
}

function companyName(id) {
    return props.ownCompanyOptions.find((company) => Number(company.id) === Number(id))?.name ?? '—';
}
</script>

<template>
    <div class="space-y-4">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-semibold">Договоры</h3>
                <p class="text-xs text-zinc-500">Номер и дата, которые печатаются как основание. Номер заявки сюда не относится.</p>
            </div>
            <button type="button" class="rounded-xl border border-zinc-200 px-3 py-1.5 text-sm dark:border-zinc-700" @click="startCreate">
                Новый договор
            </button>
        </div>

        <div class="overflow-x-auto rounded-2xl border border-zinc-200 dark:border-zinc-800">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-zinc-50 text-xs uppercase text-zinc-500 dark:bg-zinc-900">
                    <tr>
                        <th class="px-3 py-2">Номер</th>
                        <th class="px-3 py-2">Дата</th>
                        <th class="px-3 py-2">Сторона</th>
                        <th class="px-3 py-2">Наше юрлицо</th>
                        <th class="px-3 py-2">Форма</th>
                        <th class="px-3 py-2">Статус</th>
                        <th class="px-3 py-2">Файл</th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="contract in contracts" :key="contract.id" class="border-t border-zinc-100 dark:border-zinc-800">
                        <td class="px-3 py-2">
                            <div>{{ contract.parent_id ? (contract.amendment_number || contract.number || 'Допсоглашение') : (contract.number || '—') }}</div>
                            <div v-if="contract.previous_number" class="text-xs text-amber-600">Номер менялся: был {{ contract.previous_number }}</div>
                            <div v-if="contract.parent_id" class="text-xs text-zinc-500">Допсоглашение</div>
                            <div v-if="contract.is_default" class="text-xs text-sky-600">По умолчанию</div>
                        </td>
                        <td class="px-3 py-2">{{ contract.parent_id ? (contract.amendment_date || contract.contract_date || '—') : (contract.contract_date || '—') }}</td>
                        <td class="px-3 py-2">{{ partyLabel(contract.party) }}</td>
                        <td class="px-3 py-2">{{ companyName(contract.own_company_id) }}</td>
                        <td class="px-3 py-2">{{ numberingLabel(contract.numbering) }}</td>
                        <td class="px-3 py-2">{{ statusLabel(contract.status) }}</td>
                        <td class="px-3 py-2">
                            <a v-if="contract.preview_url" :href="contract.preview_url" target="_blank" class="text-sky-600">{{ contract.original_name || 'Файл' }}</a>
                            <span v-else>—</span>
                        </td>
                        <td class="px-3 py-2 text-right">
                            <button type="button" class="mr-2 text-sky-600" @click="startEdit(contract)">Изменить</button>
                            <button type="button" class="text-rose-600" @click="remove(contract)">Удалить</button>
                        </td>
                    </tr>
                    <tr v-if="contracts.length === 0">
                        <td colspan="8" class="px-3 py-8 text-center text-zinc-500">Договоров пока нет.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <form class="grid gap-3 rounded-2xl border border-zinc-200 p-4 md:grid-cols-2 dark:border-zinc-800" @submit.prevent="save">
            <label class="space-y-1 text-sm">
                <span>Наше юрлицо</span>
                <select v-model="form.own_company_id" :class="crmFieldFluid" required>
                    <option v-for="company in ownCompanyOptions" :key="company.id" :value="company.id">{{ company.name }}</option>
                </select>
            </label>
            <label class="space-y-1 text-sm">
                <span>Сторона</span>
                <select v-model="form.party" :class="crmFieldFluid">
                    <option value="customer">Заказчик</option>
                    <option value="carrier">Перевозчик</option>
                </select>
            </label>
            <label class="space-y-1 text-sm">
                <span>Вид</span>
                <select v-model="form.kind" :class="crmFieldFluid">
                    <option value="framework">Рамочный</option>
                    <option value="one_off">Разовый</option>
                </select>
            </label>
            <label class="space-y-1 text-sm">
                <span>Чья форма</span>
                <select v-model="form.numbering" :class="crmFieldFluid">
                    <option value="ours">Наша форма</option>
                    <option value="counterparty">Форма контрагента</option>
                </select>
            </label>
            <label class="space-y-1 text-sm">
                <span>Номер</span>
                <input v-model="form.number" type="text" :class="crmFieldFluid" />
            </label>
            <label class="space-y-1 text-sm">
                <span>Дата</span>
                <input v-model="form.contract_date" type="date" :class="crmFieldFluid" />
            </label>
            <label class="space-y-1 text-sm">
                <span>Наш номер для учёта</span>
                <input v-model="form.our_number" type="text" :class="crmFieldFluid" />
            </label>
            <label class="space-y-1 text-sm">
                <span>Наша дата для учёта</span>
                <input v-model="form.our_date" type="date" :class="crmFieldFluid" />
            </label>
            <label class="space-y-1 text-sm">
                <span>Статус</span>
                <select v-model="form.status" :class="crmFieldFluid">
                    <option value="draft">Черновик</option>
                    <option value="active">Действует</option>
                    <option value="expired">Закончился</option>
                    <option value="terminated">Расторгнут</option>
                </select>
            </label>
            <label class="space-y-1 text-sm">
                <span>Действует с</span>
                <input v-model="form.valid_from" type="date" :class="crmFieldFluid" />
            </label>
            <label class="space-y-1 text-sm">
                <span>Действует до</span>
                <input v-model="form.valid_to" type="date" :class="crmFieldFluid" />
            </label>
            <label class="flex items-center gap-2 text-sm">
                <input v-model="form.is_default" type="checkbox" />
                Договор по умолчанию
            </label>
            <label class="space-y-1 text-sm">
                <span>Исходный договор, если это допсоглашение</span>
                <select v-model="form.parent_id" :class="crmFieldFluid">
                    <option value="">Нет</option>
                    <option v-for="contract in contracts.filter((row) => !row.parent_id)" :key="contract.id" :value="contract.id">
                        {{ contract.number || ('Договор #' + contract.id) }}
                    </option>
                </select>
            </label>
            <label class="space-y-1 text-sm">
                <span>Номер допсоглашения</span>
                <input v-model="form.amendment_number" type="text" :class="crmFieldFluid" />
            </label>
            <label class="space-y-1 text-sm">
                <span>Дата допсоглашения</span>
                <input v-model="form.amendment_date" type="date" :class="crmFieldFluid" />
            </label>
            <label class="space-y-1 text-sm">
                <span>Скан</span>
                <input type="file" :class="crmFieldFluid" @change="form.file = $event.target.files?.[0] ?? null" />
            </label>
            <div class="md:col-span-2">
                <button type="submit" class="rounded-xl bg-zinc-900 px-4 py-2 text-sm text-white dark:bg-zinc-100 dark:text-zinc-900">
                    {{ editingId ? 'Сохранить договор' : 'Добавить договор' }}
                </button>
            </div>
        </form>
    </div>
</template>
