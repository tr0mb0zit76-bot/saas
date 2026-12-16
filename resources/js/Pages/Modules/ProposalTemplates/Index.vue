<template>
    <div class="flex min-h-0 flex-1 flex-col gap-4">
        <CrmPageHeader
            title="Шаблоны КП (HTML)"
            lead="Визуальный конструктор КП (GrapesJS): блоки и колонки, переменные лида, preview и PDF через Gotenberg. Можно импортировать готовое письмо (.eml)."
        >
            <template #actions>
                <label :class="[crmBtnSecondary, emlImporting ? 'pointer-events-none opacity-60' : 'cursor-pointer']">
                    <input
                        ref="emlInputRef"
                        type="file"
                        accept=".eml,message/rfc822"
                        class="sr-only"
                        :disabled="emlImporting"
                        @change="onEmlSelected"
                    />
                    {{ emlImporting ? 'Импорт…' : 'Импорт .eml' }}
                </label>
                <Link :href="route('modules.proposal-templates.create')" :class="crmBtnPrimary">
                    Новый шаблон
                </Link>
            </template>
        </CrmPageHeader>

        <p
            v-if="emlError"
            class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200"
        >
            {{ emlError }}
        </p>

        <div class="overflow-hidden rounded-2xl border border-zinc-200 dark:border-zinc-800">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-800">
                <thead class="bg-zinc-50 dark:bg-zinc-900/60">
                    <tr>
                        <th class="px-4 py-3 text-left font-medium">Название</th>
                        <th class="px-4 py-3 text-left font-medium">Slug</th>
                        <th class="px-4 py-3 text-left font-medium">Версия</th>
                        <th class="px-4 py-3 text-left font-medium">Статус</th>
                        <th class="px-4 py-3 text-right font-medium">Действия</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    <tr v-for="template in templates" :key="template.id">
                        <td class="px-4 py-3 font-medium">{{ template.name }}</td>
                        <td class="px-4 py-3 text-zinc-500">{{ template.slug }}</td>
                        <td class="px-4 py-3">{{ template.version }}</td>
                        <td class="px-4 py-3">
                            <span
                                class="rounded-full px-2 py-0.5 text-xs"
                                :class="template.is_active
                                    ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'
                                    : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300'"
                            >
                                {{ template.is_active ? 'Активен' : 'Выключен' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <Link
                                :href="route('modules.proposal-templates.edit', template.id)"
                                class="text-emerald-700 hover:underline dark:text-emerald-300"
                            >
                                Редактировать
                            </Link>
                        </td>
                    </tr>
                    <tr v-if="templates.length === 0">
                        <td colspan="5" class="px-4 py-8 text-center text-zinc-500">
                            Шаблонов пока нет. Создайте первый HTML-шаблон КП или импортируйте .eml.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>

<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import CrmPageHeader from '@/Components/Crm/CrmPageHeader.vue';
import CrmLayout from '@/Layouts/CrmLayout.vue';
import { crmBtnPrimary, crmBtnSecondary } from '@/support/crmUi.js';

defineOptions({
    layout: (h, page) => h(CrmLayout, { activeKey: 'modules' }, () => page),
});

defineProps({
    templates: {
        type: Array,
        default: () => [],
    },
});

const emlInputRef = ref(null);
const emlImporting = ref(false);
const emlError = ref('');

function onEmlSelected(event) {
    const input = event.target;
    const file = input?.files?.[0];

    if (!file) {
        return;
    }

    emlImporting.value = true;
    emlError.value = '';

    const body = new FormData();
    body.append('eml', file);
    body.append('open_editor', '1');

    router.post(route('modules.proposal-templates.import-eml'), body, {
        forceFormData: true,
        onError: (errors) => {
            emlError.value = errors?.eml
                ?? 'Не удалось импортировать .eml. Проверьте, что это письмо.';
        },
        onFinish: () => {
            emlImporting.value = false;
            if (emlInputRef.value) {
                emlInputRef.value.value = '';
            }
        },
    });
}
</script>
