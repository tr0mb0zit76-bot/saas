<template>
    <div class="flex min-h-0 flex-1 flex-col gap-2">
        <CrmPageHeader
            :title="template ? `Редактор: ${template.name}` : 'Новый HTML-шаблон КП'"
            title-class="crm-page-title--sm"
        >
            <template #actions>
                <Link :href="route('modules.proposal-templates.index')" :class="toolbarBtnSecondary">
                    К списку
                </Link>
                <label :class="[toolbarBtnSecondary, emlImporting ? 'pointer-events-none opacity-60' : 'cursor-pointer']">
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
                <button
                    type="button"
                    :class="toolbarBtnSecondary"
                    :disabled="!canPreviewOnLead"
                    @click="openLeadPreview"
                >
                    Preview
                </button>
                <button
                    type="submit"
                    form="proposal-template-form"
                    :class="toolbarBtnPrimary"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Сохранение…' : 'Сохранить' }}
                </button>
            </template>
        </CrmPageHeader>

        <p
            v-if="emlError"
            class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200"
        >
            {{ emlError }}
        </p>
        <p
            v-else-if="emlNotice"
            class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200"
        >
            {{ emlNotice }}
        </p>

        <form id="proposal-template-form" class="flex min-h-0 flex-1 flex-col gap-2" @submit.prevent="submit">
            <div class="flex flex-wrap items-center gap-2">
                <input
                    v-model="form.name"
                    type="text"
                    :class="toolbarFieldClass"
                    class="min-w-[9rem] max-w-xs flex-1"
                    placeholder="Название"
                    required
                />
                <input
                    v-model="form.slug"
                    type="text"
                    :class="toolbarFieldClass"
                    class="w-28 shrink-0"
                    placeholder="Slug"
                />
                <label class="inline-flex shrink-0 items-center gap-1.5 text-xs text-zinc-600 dark:text-zinc-300">
                    <input v-model="form.is_active" type="checkbox" class="rounded border-zinc-300 text-emerald-600 focus:ring-emerald-500" />
                    Активен
                </label>
                <select v-model="previewLeadId" :class="toolbarFieldClass" class="min-w-[8rem] max-w-[12rem] shrink-0">
                    <option value="">Лид для preview</option>
                    <option v-for="lead in previewLeads" :key="lead.id" :value="String(lead.id)">
                        {{ lead.label }}
                    </option>
                </select>
            </div>

            <div class="grid min-h-0 flex-1 gap-2 xl:grid-cols-[220px,minmax(0,1fr)]">
                <aside class="flex max-h-none min-h-0 flex-col overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-950 xl:max-h-none">
                    <div class="flex items-center justify-between gap-2 border-b border-zinc-100 bg-zinc-50/80 px-3 py-2 dark:border-zinc-800 dark:bg-zinc-900/70">
                        <div class="text-xs font-semibold text-zinc-900 dark:text-zinc-100">CRM-переменные</div>
                        <span class="rounded-full bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                            {{ filteredVariables.length }}
                        </span>
                    </div>
                    <div class="px-3 py-2">
                        <input v-model="variableFilter" type="search" :class="compactFieldClass" placeholder="Поиск" />
                    </div>
                    <div class="min-h-0 flex-1 space-y-1 overflow-y-auto px-3 pb-3">
                        <button
                            v-for="variable in filteredVariables"
                            :key="variable.path"
                            type="button"
                            draggable="true"
                            class="group flex w-full cursor-grab items-center justify-between gap-2 rounded-lg border border-zinc-200 bg-white px-2 py-1.5 text-left transition hover:border-emerald-300 hover:bg-emerald-50/40 active:cursor-grabbing dark:border-zinc-700 dark:bg-zinc-950 dark:hover:border-emerald-800 dark:hover:bg-emerald-950/30"
                            :title="variableTokenTitle(variable.path)"
                            @pointerdown="onVariablePointerDown"
                            @click="insertVariable(variable.path)"
                            @dragstart="onVariableDragStart($event, variable)"
                            @dragend="onVariableDragEnd"
                        >
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-[11px] font-semibold text-emerald-800 dark:text-emerald-300">
                                    {{ variable.label || variable.path }}
                                </span>
                                <span class="mt-0.5 block truncate font-mono text-[9px] text-zinc-400 dark:text-zinc-500">
                                    {{ formatCrmVariableToken(variable.path) }}
                                </span>
                            </span>
                            <span
                                v-if="variable.group_name"
                                class="shrink-0 rounded bg-zinc-100 px-1.5 py-0.5 text-[9px] uppercase tracking-wide text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400"
                            >
                                {{ variable.group_name }}
                            </span>
                        </button>
                    </div>
                </aside>

                <ProposalGrapesEditor
                    ref="grapesEditorRef"
                    :html-body="initialHtmlBody"
                    :css-inline="initialCssInline"
                    :variables="variables"
                />
            </div>
        </form>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import CrmPageHeader from '@/Components/Crm/CrmPageHeader.vue';
import ProposalGrapesEditor from '@/Components/ProposalTemplates/ProposalGrapesEditor.vue';
import CrmLayout from '@/Layouts/CrmLayout.vue';
import { crmBtnPrimary, crmBtnSecondary, crmFieldFluid } from '@/support/crmUi.js';
import {
    clearCrmVariableDrag,
    formatCrmVariableToken,
    writeCrmVariableDrag,
} from '@/support/crmVariableDrag.js';

defineOptions({
    layout: (h, page) => h(CrmLayout, { activeKey: 'modules' }, () => page),
});

const toolbarFieldClass = `${crmFieldFluid} !h-8 !py-1 !text-xs`;
const toolbarBtnPrimary = `${crmBtnPrimary} !px-3 !py-1.5 !text-xs`;
const toolbarBtnSecondary = `${crmBtnSecondary} !px-3 !py-1.5 !text-xs`;
const compactFieldClass = toolbarFieldClass;

const props = defineProps({
    template: {
        type: Object,
        default: null,
    },
    variables: {
        type: Array,
        default: () => [],
    },
    previewLeads: {
        type: Array,
        default: () => [],
    },
    emlImport: {
        type: Object,
        default: null,
    },
});

const grapesEditorRef = ref(null);
const emlInputRef = ref(null);
const variableFilter = ref('');
const previewLeadId = ref('');
const emlImporting = ref(false);
const emlError = ref('');
const emlNotice = ref('');

const defaultHtmlBody = '<table style="width:100%;max-width:600px;margin:0 auto;"><tr><td style="padding:24px;font-family:Arial,sans-serif;"><h1 style="margin:0 0 16px;">Коммерческое предложение</h1><p style="margin:0 0 12px;">Уважаемый {counterparty.contact_person}!</p><p style="margin:0 0 12px;">Маршрут: {route.loading_first_city} → {route.unloading_last_city}</p><p style="margin:0;">Ставка: {offer.price} {offer.currency}</p></td></tr></table>';
const defaultCssInline = 'body{margin:0;padding:0;background:#f4f4f5;}';

const seedFromEml = props.emlImport && typeof props.emlImport.html_body === 'string'
    ? props.emlImport
    : null;

const initialHtmlBody = seedFromEml?.html_body
    ?? props.template?.html_body
    ?? defaultHtmlBody;
const initialCssInline = seedFromEml?.css_inline
    ?? props.template?.css_inline
    ?? defaultCssInline;

const form = useForm({
    name: props.template?.name
        ?? (seedFromEml?.subject ? String(seedFromEml.subject).slice(0, 120) : ''),
    slug: props.template?.slug ?? '',
    is_active: props.template?.is_active ?? true,
    html_body: initialHtmlBody,
    css_inline: initialCssInline,
    visibility: props.template?.visibility ?? 'workspace',
});

const filteredVariables = computed(() => {
    const query = variableFilter.value.trim().toLowerCase();
    if (!query) {
        return props.variables;
    }

    return props.variables.filter((variable) =>
        `${variable.path} ${variable.label} ${variable.group_name ?? ''}`.toLowerCase().includes(query),
    );
});

const canPreviewOnLead = computed(() => Boolean(props.template?.id && previewLeadId.value));

onMounted(() => {
    if (!seedFromEml) {
        return;
    }

    emlNotice.value = seedFromEml.source === 'plain'
        ? 'Импортирован text/plain → простой HTML. Можно править в редакторе.'
        : 'Импортирован HTML из .eml. Можно править в редакторе.';
});

function variableTokenTitle(path) {
    const token = formatCrmVariableToken(path);
    return token ? `${token} — клик или перетащите на холст` : 'Клик или перетащите на холст';
}

function insertVariable(path) {
    grapesEditorRef.value?.insertVariable(path);
}

function onVariablePointerDown() {
    // Snapshot caret/selection before the sidebar steals focus from the canvas iframe.
    grapesEditorRef.value?.snapshotCanvasCaret?.();
}

function onVariableDragStart(event, variable) {
    // Snapshot canvas selection before HTML5 drag clears it.
    grapesEditorRef.value?.prepareCrmVariableDrag?.();
    writeCrmVariableDrag(event.dataTransfer, variable?.path, {
        label: variable?.label,
    });
}

function onVariableDragEnd() {
    // Iframe drop is unreliable; finish insert from last canvas dragover point.
    grapesEditorRef.value?.completeCrmVariableDrag?.();
    clearCrmVariableDrag();
}

function openLeadPreview() {
    if (!canPreviewOnLead.value) {
        return;
    }

    const url = route('modules.proposal-templates.preview', {
        proposalHtmlTemplate: props.template.id,
        lead: Number(previewLeadId.value),
    });

    window.open(url, '_blank', 'noopener,noreferrer');
}

function applyEmlPayload(payload) {
    form.html_body = payload.html_body;
    form.css_inline = payload.css_inline ?? '';

    if (!props.template?.id && !form.name && payload.subject) {
        form.name = String(payload.subject).slice(0, 120);
    }

    grapesEditorRef.value?.loadContent({
        html_body: payload.html_body,
        css_inline: payload.css_inline ?? '',
    });

    emlNotice.value = payload.source === 'plain'
        ? 'Импортирован text/plain → простой HTML. Можно править в редакторе.'
        : 'Импортирован HTML из .eml. Можно править в редакторе.';
    emlError.value = '';
}

async function onEmlSelected(event) {
    const input = event.target;
    const file = input?.files?.[0];

    if (!file) {
        return;
    }

    emlImporting.value = true;
    emlError.value = '';
    emlNotice.value = '';

    const body = new FormData();
    body.append('eml', file);

    try {
        const { data } = await axios.post(route('modules.proposal-templates.import-eml'), body, {
            headers: { Accept: 'application/json' },
        });
        applyEmlPayload(data);
    } catch (error) {
        const message = error?.response?.data?.errors?.eml?.[0]
            ?? error?.response?.data?.message
            ?? 'Не удалось импортировать .eml.';
        emlError.value = message;
    } finally {
        emlImporting.value = false;
        if (emlInputRef.value) {
            emlInputRef.value.value = '';
        }
    }
}

function submit() {
    const exported = grapesEditorRef.value?.syncFromEditor();
    if (exported) {
        form.html_body = exported.html_body;
        form.css_inline = exported.css_inline;
    }

    if (props.template?.id) {
        form.patch(route('modules.proposal-templates.update', props.template.id), { preserveScroll: true });
        return;
    }

    form.post(route('modules.proposal-templates.store'));
}
</script>
