<template>
    <div class="flex min-h-0 flex-1 flex-col gap-4 overflow-hidden lg:min-h-0">
        <CrmPageHeader
            lead="Жесткие системные формы и внешние DOCX-шаблоны заказчиков и перевозчиков."
            title="Печатные формы"
            :title-class="crmPageTitleSm"
        >
            <template #actions>
                <button
                    v-if="pageTab === 'templates'"
                    type="button"
                    :class="crmBtnNeutral"
                    @click="showPlaceholderGuide = true"
                >
                    Справочник плейсхолдеров
                </button>
                <button
                    v-if="pageTab === 'templates'"
                    type="button"
                    :class="crmBtnNeutral"
                    @click="openCreateModal"
                >
                    <Plus class="h-4 w-4" />
                    Добавить шаблон
                </button>
            </template>
        </CrmPageHeader>

        <div class="flex flex-wrap gap-2">
            <button
                type="button"
                :class="pageTab === 'templates' ? crmPillActive : crmPill"
                @click="switchPageTab('templates')"
            >
                DOCX-шаблоны
            </button>
            <button
                type="button"
                :class="pageTab === 'basic-terms' ? crmPillActive : crmPill"
                @click="switchPageTab('basic-terms')"
            >
                Базовые условия для договоров-заявок
            </button>
            <button
                type="button"
                :class="pageTab === 'aliases' ? crmPillActive : crmPill"
                @click="switchPageTab('aliases')"
            >
                Свои плейсхолдеры
            </button>
        </div>

        <template v-if="pageTab === 'aliases'">
            <section :class="`${crmPanel} p-4 space-y-4`">
                <div class="flex items-center gap-2">
                    <h2 class="text-sm font-medium text-zinc-800 dark:text-zinc-100">Свои макросы DOCX</h2>
                    <ServiceHint>
                        <p>
                            Добавьте короткое имя макроса для DOCX и выберите сопоставление из справочника платформы.
                            Произвольные пути данных недоступны — только список ниже.
                        </p>
                    </ServiceHint>
                </div>
                <div class="space-y-3">
                    <div
                        v-for="(row, index) in aliasForm"
                        :key="index"
                        class="grid gap-3 md:grid-cols-[1fr_2fr_auto] md:items-end"
                    >
                        <label class="block text-sm">
                            <span class="mb-1 block text-zinc-500">Макрос в DOCX</span>
                            <input
                                v-model="aliasForm[index].macro"
                                type="text"
                                :class="crmFieldFluid"
                                placeholder="nomer_klienta"
                            >
                        </label>
                        <label class="block text-sm">
                            <span class="mb-1 block text-zinc-500">Сопоставление</span>
                            <select v-model="aliasForm[index].path" :class="crmFieldFluid">
                                <option value="">Выберите поле…</option>
                                <option
                                    v-for="opt in catalogPathOptions"
                                    :key="opt.value"
                                    :value="opt.value"
                                >
                                    {{ opt.label }} ({{ opt.value }})
                                </option>
                            </select>
                        </label>
                        <button type="button" :class="crmBtnNeutral" @click="aliasForm.splice(index, 1)">
                            Удалить
                        </button>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" :class="crmBtnNeutral" @click="aliasForm.push({ macro: '', path: '' })">
                        Добавить плейсхолдер
                    </button>
                    <button type="button" :class="crmBtnPrimary" :disabled="aliasSaving" @click="saveAliases">
                        {{ aliasSaving ? 'Сохранение…' : 'Сохранить' }}
                    </button>
                </div>
            </section>
        </template>

        <template v-if="pageTab === 'templates'">
        <div
            v-if="!documentPreview.pdf_preview_available"
            class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-100"
            role="status"
        >
            {{ documentPreview.hint }}
        </div>

        <div class="grid gap-3 md:grid-cols-3">
            <section :class="`${crmStatCard} p-4`">
                <div class="text-xs uppercase tracking-[0.2em] text-zinc-500 dark:text-zinc-400">Всего шаблонов</div>
                <div class="mt-2 text-2xl font-semibold">{{ templates.length }}</div>
            </section>
            <section :class="`${crmStatCard} p-4`">
                <div class="text-xs uppercase tracking-[0.2em] text-zinc-500 dark:text-zinc-400">DOCX контрагентов</div>
                <div class="mt-2 text-2xl font-semibold">{{ externalTemplateCount }}</div>
            </section>
            <section :class="`${crmStatCard} p-4`">
                <div class="text-xs uppercase tracking-[0.2em] text-zinc-500 dark:text-zinc-400">По умолчанию</div>
                <div class="mt-2 text-2xl font-semibold">{{ defaultTemplateCount }}</div>
            </section>
        </div>

        <div :class="`${crmPanel} min-h-0 flex-1 overflow-hidden`">
            <div class="h-full overflow-auto">
                <table class="min-w-full border-collapse text-sm">
                    <thead class="sticky top-0 z-10 bg-zinc-100 dark:bg-zinc-800">
                        <tr class="text-left text-zinc-600 dark:text-zinc-200">
                            <th class="border-b border-zinc-200 px-3 py-3 font-medium dark:border-zinc-700">Код</th>
                            <th class="border-b border-zinc-200 px-3 py-3 font-medium dark:border-zinc-700">Шаблон</th>
                            <th class="border-b border-zinc-200 px-3 py-3 font-medium dark:border-zinc-700">Сущность</th>
                            <th class="border-b border-zinc-200 px-3 py-3 font-medium dark:border-zinc-700">Тип</th>
                            <th class="border-b border-zinc-200 px-3 py-3 font-medium dark:border-zinc-700">Назначение</th>
                            <th class="border-b border-zinc-200 px-3 py-3 font-medium dark:border-zinc-700">Источник</th>
                            <th class="border-b border-zinc-200 px-3 py-3 font-medium dark:border-zinc-700">Статус</th>
                            <th class="border-b border-zinc-200 px-3 py-3 font-medium dark:border-zinc-700">Плейсхолдеры</th>
                            <th class="border-b border-zinc-200 px-3 py-3 font-medium dark:border-zinc-700">Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="template in templates"
                            :key="template.id"
                            class="border-b border-zinc-100 dark:border-zinc-800"
                        >
                            <td class="px-3 py-3 font-mono text-xs text-zinc-500">{{ template.code }}</td>
                            <td class="px-3 py-3">
                                <div class="font-medium">{{ template.name }}</div>
                                <div class="text-xs text-zinc-500">
                                    {{ documentGroupLabel(template.document_group) }}
                                    <span v-if="template.original_filename">• {{ template.original_filename }}</span>
                                </div>
                            </td>
                            <td class="px-3 py-3">{{ entityTypeLabel(template.entity_type) }}</td>
                            <td class="px-3 py-3">
                                <div>{{ documentTypeLabel(template.document_type) }}</div>
                                <div class="text-xs text-zinc-500">{{ partyLabel(template.party) }}</div>
                            </td>
                            <td class="px-3 py-3">
                                <div v-if="template.own_company_name" class="font-medium">{{ template.own_company_name }}</div>
                                <div v-else class="text-zinc-500">Любая своя компания</div>
                                <div class="text-xs text-zinc-500">{{ transportScopeLabel(template.transport_scope) }}</div>
                                <div v-if="template.source_type === 'external_docx' && template.contractor_name" class="text-xs text-zinc-500">{{ template.contractor_name }}</div>
                                <div v-if="template.is_default" class="text-xs text-emerald-600 dark:text-emerald-300">По умолчанию</div>
                            </td>
                            <td class="px-3 py-3">
                                <div>{{ sourceTypeLabel(template.source_type) }}</div>
                                <div class="text-xs text-zinc-500">{{ template.has_source_file ? 'Файл загружен' : 'Без файла' }}</div>
                            </td>
                            <td class="px-3 py-3">
                                <div class="flex flex-wrap gap-2">
                                    <span
                                        class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium"
                                        :class="template.is_active
                                            ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300'
                                            : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300'"
                                    >
                                        {{ template.is_active ? 'Активен' : 'Выключен' }}
                                    </span>
                                    <span
                                        class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-1 text-xs font-medium text-amber-700 dark:bg-amber-950/40 dark:text-amber-300"
                                    >
                                        v{{ template.version }}
                                    </span>
                                    <span
                                        class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium"
                                        :class="pipelineStatusClass(template.pipeline_status)"
                                    >
                                        {{ pipelineStatusLabel(template.pipeline_status) }}
                                    </span>
                                </div>
                            </td>
                            <td class="px-3 py-3">
                                <div v-if="template.variables.length > 0" class="flex max-w-md flex-wrap gap-1.5">
                                    <span
                                        v-for="variable in template.variables.slice(0, 4)"
                                        :key="variable"
                                        class="inline-flex items-center rounded-full bg-zinc-100 px-2.5 py-1 text-xs font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                                    >
                                        {{ variable }}
                                    </span>
                                    <span
                                        v-if="template.variables.length > 4"
                                        class="inline-flex items-center rounded-full bg-zinc-100 px-2.5 py-1 text-xs font-medium text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400"
                                    >
                                        +{{ template.variables.length - 4 }}
                                    </span>
                                </div>
                                <div v-else class="text-xs text-zinc-500 dark:text-zinc-400">
                                    Не обнаружены
                                </div>
                            </td>
                            <td class="px-3 py-3">
                                <div class="flex items-center gap-2">
                                    <button
                                        v-if="template.has_source_file"
                                        type="button"
                                        class="rounded-lg border border-emerald-200 p-2 text-emerald-700 hover:bg-emerald-50 dark:border-emerald-900 dark:text-emerald-300 dark:hover:bg-emerald-950/40"
                                        @click="previewTemplateFromRow(template)"
                                    >
                                        <FileText class="h-4 w-4" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg border border-zinc-200 p-2 hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                                        @click="openEditModal(template)"
                                    >
                                        <Pencil class="h-4 w-4" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg border border-rose-200 p-2 text-rose-600 hover:bg-rose-50 dark:border-rose-900 dark:text-rose-300 dark:hover:bg-rose-950/40"
                                        @click="removeTemplate(template)"
                                    >
                                        <Trash2 class="h-4 w-4" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="templates.length === 0">
                            <td colspan="9" class="px-4 py-10 text-center text-sm text-zinc-500 dark:text-zinc-400">
                                Шаблоны пока не добавлены. Начни с DOCX-формы контрагента или системного шаблона.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        </template>

        <section
            v-else-if="pageTab === 'basic-terms'"
            :class="`${crmPanel} flex min-h-0 flex-1 flex-col gap-4 overflow-hidden p-4`"
        >
            <div
                v-if="!basicTermsEditor.enabled"
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-100"
            >
                Таблица базовых условий ещё не создана. Выполните миграции базы данных.
            </div>

            <template v-else>
                <div class="flex shrink-0 flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="option in basicTermsEditor.partyOptions"
                            :key="option.value"
                            type="button"
                            :class="basicTermsParty === option.value ? crmPillActive : crmPill"
                            @click="switchBasicTermsParty(option.value)"
                        >
                            {{ option.label }}
                        </button>
                    </div>
                    <div class="text-xs text-zinc-500 dark:text-zinc-400">
                        Общих пунктов: {{ basicTermsEditor.globalRowCounts?.[basicTermsParty] ?? 0 }}
                    </div>
                </div>

                <div class="flex min-h-0 flex-1 flex-col gap-4 overflow-hidden lg:grid lg:grid-cols-[minmax(0,1fr)_minmax(280px,360px)]">
                    <div class="flex min-h-0 flex-col gap-3 overflow-hidden">
                        <div class="grid shrink-0 gap-2 sm:grid-cols-[minmax(0,1fr)] sm:items-end">
                            <label class="block text-sm">
                                <span class="mb-1 block text-zinc-600 dark:text-zinc-300">Область редактирования</span>
                                <select
                                    v-model="basicTermsContractorId"
                                    :class="crmFieldFluid"
                                    @change="reloadBasicTermsScope"
                                >
                                    <option :value="null">Общие условия (по умолчанию для всех)</option>
                                    <option
                                        v-for="contractor in contractorOptions"
                                        :key="contractor.id"
                                        :value="contractor.id"
                                    >
                                        {{ contractor.name }}
                                    </option>
                                </select>
                            </label>
                        </div>

                        <div class="flex shrink-0 items-center gap-2">
                            <span class="text-xs font-medium text-zinc-600 dark:text-zinc-300">Правила подстановки</span>
                            <ServiceHint>
                                <p v-if="basicTermsContractorId">
                                    Условия для выбранного контрагента перекрывают общие при печати договора-заявки с его участием.
                                    Пустой список — контрагент использует общие условия.
                                </p>
                                <p v-else>
                                    Эти пункты подставляются в DOCX для всех заказчиков или перевозчиков, если нет переопределения на контрагента или в заказе.
                                </p>
                            </ServiceHint>
                        </div>

                        <div class="min-h-0 flex-1 space-y-1.5 overflow-y-auto overscroll-contain pr-1">
                            <div
                                v-for="(row, index) in basicTermsForm.items"
                                :key="row.key"
                                class="flex items-start gap-2 rounded-lg border border-zinc-200 bg-white px-2 py-1.5 dark:border-zinc-700 dark:bg-zinc-900/40"
                            >
                                <span
                                    class="mt-1.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-xs font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                                    aria-hidden="true"
                                >
                                    {{ index + 1 }}
                                </span>
                                <textarea
                                    v-model="row.body"
                                    rows="2"
                                    :class="`${crmFieldFluid} min-h-[2.5rem] flex-1 resize-y py-1.5 text-sm leading-snug`"
                                    placeholder="Текст пункта базовых условий"
                                />
                                <div class="flex shrink-0 items-center gap-0.5 pt-0.5">
                                    <button
                                        type="button"
                                        class="rounded-md border border-zinc-200 p-1 hover:bg-zinc-50 disabled:opacity-40 dark:border-zinc-700 dark:hover:bg-zinc-800"
                                        :disabled="index === 0"
                                        :title="'Выше'"
                                        @click="moveBasicTermRow(index, -1)"
                                    >
                                        <ChevronUp class="h-3.5 w-3.5" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-md border border-zinc-200 p-1 hover:bg-zinc-50 disabled:opacity-40 dark:border-zinc-700 dark:hover:bg-zinc-800"
                                        :disabled="index === basicTermsForm.items.length - 1"
                                        :title="'Ниже'"
                                        @click="moveBasicTermRow(index, 1)"
                                    >
                                        <ChevronDown class="h-3.5 w-3.5" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-md border border-rose-200 p-1 text-rose-600 hover:bg-rose-50 dark:border-rose-900 dark:text-rose-300 dark:hover:bg-rose-950/40"
                                        title="Удалить"
                                        @click="removeBasicTermRow(index)"
                                    >
                                        <Trash2 class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            </div>

                            <div
                                v-if="basicTermsForm.items.length === 0"
                                class="rounded-lg border border-dashed border-zinc-300 px-4 py-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                            >
                                Пункты не заданы. Добавьте первый пункт или сохраните пустой список, чтобы использовать только общие условия.
                            </div>
                        </div>

                        <div class="flex shrink-0 flex-wrap items-center gap-2 border-t border-zinc-200 bg-white pt-3 dark:border-zinc-800 dark:bg-zinc-900">
                            <button
                                type="button"
                                :class="crmBtnCreate"
                                :disabled="basicTermsForm.processing"
                                @click="saveBasicTerms"
                            >
                                Сохранить условия
                            </button>
                            <button type="button" :class="crmBtnNeutral" @click="addBasicTermRow">
                                <Plus class="h-4 w-4" />
                                Пункт
                            </button>
                            <span v-if="basicTermsForm.processing" class="text-sm text-zinc-500">Сохранение…</span>
                            <span v-if="basicTermsForm.hasErrors" class="text-sm text-rose-600 dark:text-rose-300">
                                Проверьте заполнение пунктов.
                            </span>
                        </div>
                    </div>

                    <aside class="flex min-h-0 items-start gap-2 rounded-xl border border-zinc-200 bg-zinc-50 p-4 text-sm dark:border-zinc-700 dark:bg-zinc-900/50">
                        <div class="font-medium">Плейсхолдеры в DOCX</div>
                        <ServiceHint align="right">
                            <p>
                                В таблице шаблона укажите строку с макросами PhpWord cloneRow. Якорь — поле с суффиксом
                                <code class="rounded bg-zinc-200 px-1 dark:bg-zinc-800">{{ activeBasicTermsPlaceholderHelp.anchor }}</code>.
                            </p>
                            <ul class="space-y-1 font-mono text-[11px] text-zinc-700 dark:text-zinc-200">
                                <li v-for="macro in activeBasicTermsPlaceholderHelp.macros" :key="macro">
                                    ${{ '{' }}{{ macro }}{{ '}' }}
                                </li>
                            </ul>
                            <p>
                                При печати: сначала условия из заказа (если заданы), иначе для контрагента, иначе общие.
                                Сохранение набора для контрагента доступно здесь; правки в конкретной заявке — отдельным этапом.
                            </p>
                        </ServiceHint>
                    </aside>
                </div>
            </template>
        </section>

        <Teleport to="body">
            <div
                v-if="showModal"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
                @click.self="closeModal"
            >
                <section :class="`${crmModalPanel} ${crmModalFormShell} w-full max-w-5xl shadow-2xl`">
                    <div class="flex items-center justify-between border-b border-zinc-200 px-5 py-4 dark:border-zinc-800">
                        <div>
                            <div class="text-lg font-semibold">
                                {{ editingTemplate === null ? 'Новый шаблон' : 'Редактирование шаблона' }}
                            </div>
                            <div class="text-sm text-zinc-500 dark:text-zinc-400">
                                Назначение шаблона по умолчанию или на конкретного контрагента.
                            </div>
                        </div>
                        <button
                            type="button"
                            class="rounded-xl p-2 hover:bg-zinc-100 dark:hover:bg-zinc-800"
                            @click="closeModal"
                        >
                            <X class="h-5 w-5" />
                        </button>
                    </div>

                    <div class="flex shrink-0 gap-1 border-b border-zinc-200 px-5 pt-2 dark:border-zinc-800">
                        <button
                            type="button"
                            class="rounded-t-lg px-3 py-2 text-sm font-medium"
                            :class="templateModalTab === 'main' ? crmPillActive : crmPill"
                            @click="templateModalTab = 'main'"
                        >
                            Основное
                        </button>
                        <button
                            type="button"
                            class="rounded-t-lg px-3 py-2 text-sm font-medium"
                            :class="templateModalTab === 'placeholders' ? crmPillActive : crmPill"
                            @click="templateModalTab = 'placeholders'"
                        >
                            Плейсхолдеры
                        </button>
                    </div>

                    <form class="flex min-h-0 flex-1 flex-col overflow-hidden" @submit.prevent="submit">
                        <div v-show="templateModalTab === 'main'" class="grid min-h-0 flex-1 grid-cols-1 gap-6 overflow-y-auto px-5 py-5 lg:grid-cols-2">
                            <div class="space-y-4">
                                <div class="grid gap-4 md:grid-cols-2">
                                    <div class="space-y-2">
                                        <label class="text-sm font-medium">Код</label>
                                        <input v-model="form.code" type="text" :class="crmFieldFluid" placeholder="customer_contract_request" />
                                        <div v-if="form.errors.code" class="text-sm text-rose-600">{{ form.errors.code }}</div>
                                    </div>
                                    <div class="space-y-2">
                                        <label class="text-sm font-medium">Название</label>
                                        <input v-model="form.name" type="text" :class="crmFieldFluid" placeholder="Договор-заявка заказчика" />
                                        <div v-if="form.errors.name" class="text-sm text-rose-600">{{ form.errors.name }}</div>
                                    </div>
                                </div>

                                <div class="grid gap-4 md:grid-cols-2">
                                    <div class="space-y-2">
                                        <label class="text-sm font-medium">Сущность</label>
                                        <select v-model="form.entity_type" :class="crmFieldFluid">
                                            <option v-for="option in entityTypeOptions" :key="option.value" :value="option.value">
                                                {{ option.label }}
                                            </option>
                                        </select>
                                    </div>
                                    <div class="space-y-2">
                                        <label class="text-sm font-medium">Источник</label>
                                        <select v-model="form.source_type" :class="crmFieldFluid">
                                            <option v-for="option in sourceTypeOptions" :key="option.value" :value="option.value">
                                                {{ option.label }}
                                            </option>
                                        </select>
                                    </div>
                                </div>

                                <div class="grid gap-4 md:grid-cols-2">
                                    <div class="space-y-2">
                                        <label class="text-sm font-medium">Тип документа</label>
                                        <select v-model="form.document_type" :class="crmFieldFluid">
                                            <option v-for="option in documentTypeOptions" :key="option.value" :value="option.value">
                                                {{ option.label }}
                                            </option>
                                        </select>
                                    </div>
                                    <div class="space-y-2">
                                        <label class="text-sm font-medium">Группа документа</label>
                                        <select v-model="form.document_group" :class="crmFieldFluid">
                                            <option v-for="option in documentGroupOptions" :key="option.value" :value="option.value">
                                                {{ option.label }}
                                            </option>
                                        </select>
                                    </div>
                                </div>

                                <div class="grid gap-4 md:grid-cols-2">
                                    <div class="space-y-2">
                                        <label class="text-sm font-medium">Сторона</label>
                                        <select v-model="form.party" :class="crmFieldFluid">
                                            <option v-for="option in partyOptions" :key="option.value" :value="option.value">
                                                {{ option.label }}
                                            </option>
                                        </select>
                                        <div class="text-xs text-zinc-500 dark:text-zinc-400">Слот печати: внутренняя форма, заказчик или перевозчик</div>
                                    </div>
                                    <div class="space-y-2">
                                        <label class="text-sm font-medium">Контрагент</label>
                                        <select
                                            v-model="form.contractor_id"
                                            :class="crmFieldFluid"
                                            :disabled="form.source_type !== 'external_docx'"
                                        >
                                            <option :value="null">{{ form.source_type === 'external_docx' ? 'Выберите контрагента' : 'Системный шаблон без владельца' }}</option>
                                            <option v-for="option in contractorOptions" :key="option.id" :value="option.id">
                                                {{ option.name }}
                                            </option>
                                        </select>
                                        <div class="flex items-center gap-2">
                                            <span class="text-xs text-zinc-500 dark:text-zinc-400">
                                                {{ form.source_type === 'external_docx'
                                                    ? 'Обязательно для DOCX контрагента'
                                                    : 'Чтобы закрепить форму за контрагентом, выберите источник «DOCX контрагента»' }}
                                            </span>
                                            <ServiceHint>
                                                <p v-if="form.source_type === 'external_docx'">Шаблон применяется только к выбранному контрагенту.</p>
                                                <p v-else>Системный шаблон общий для CRM и не принадлежит контрагенту.</p>
                                            </ServiceHint>
                                        </div>
                                        <div v-if="form.errors.contractor_id" class="text-sm text-rose-600">{{ form.errors.contractor_id }}</div>
                                    </div>
                                </div>

                                <div v-if="form.entity_type === 'order'" class="grid gap-4 md:grid-cols-2">
                                    <div class="space-y-2">
                                        <label class="text-sm font-medium">Своя компания</label>
                                        <select v-model="form.own_company_id" :class="crmFieldFluid">
                                            <option :value="null">Любая</option>
                                            <option v-for="option in ownCompanyOptions" :key="option.id" :value="option.id">
                                                {{ option.name }}
                                            </option>
                                        </select>
                                        <div class="flex items-center gap-2">
                                            <span class="text-xs text-zinc-500 dark:text-zinc-400">Фильтр по своей компании</span>
                                            <ServiceHint>
                                                <p>Если указана — шаблон предлагается только для заказов с этой «нашей» компанией.</p>
                                            </ServiceHint>
                                        </div>
                                        <div v-if="form.errors.own_company_id" class="text-sm text-rose-600">{{ form.errors.own_company_id }}</div>
                                    </div>
                                    <div class="space-y-2">
                                        <label class="text-sm font-medium">Тип перевозки</label>
                                        <select v-model="form.transport_scope" :class="crmFieldFluid">
                                            <option v-for="option in transportScopeOptions" :key="option.value" :value="option.value">
                                                {{ option.label }}
                                            </option>
                                        </select>
                                        <div class="flex items-center gap-2">
                                            <span class="text-xs text-zinc-500 dark:text-zinc-400">Фильтр по типу перевозки</span>
                                            <ServiceHint>
                                                <p>Для внутрироссийских и международных заказов можно задать разные формы по умолчанию.</p>
                                            </ServiceHint>
                                        </div>
                                        <div v-if="form.errors.transport_scope" class="text-sm text-rose-600">{{ form.errors.transport_scope }}</div>
                                    </div>
                                </div>

                                <div class="space-y-2">
                                    <div class="flex items-center gap-2">
                                        <label class="text-sm font-medium">Исходный DOCX</label>
                                        <ServiceHint>
                                            <p>
                                                Для системного шаблона файл можно не загружать сейчас. Для DOCX контрагента файл обязателен.
                                            </p>
                                        </ServiceHint>
                                    </div>
                                    <input
                                        ref="sourceDocxFileInputRef"
                                        type="file"
                                        accept=".docx"
                                        class="field file:mr-3 file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:text-sm dark:file:bg-zinc-800"
                                        @change="onFileChange"
                                    />
                                    <div v-if="editingTemplate?.original_filename" class="text-xs text-zinc-500 dark:text-zinc-400">
                                        Текущий файл: {{ editingTemplate.original_filename }}
                                    </div>
                                    <div v-if="form.progress" class="text-xs text-zinc-500 dark:text-zinc-400">
                                        Загрузка: {{ form.progress.percentage }}%
                                    </div>
                                    <div v-if="form.errors.source_file" class="text-sm text-rose-600">{{ form.errors.source_file }}</div>
                                </div>

                                <div class="border border-zinc-200 p-4 dark:border-zinc-800">
                                    <div class="mb-3 flex items-center gap-2">
                                        <div class="text-sm font-medium">Подпись и печать для DOCX</div>
                                        <ServiceHint>
                                            <p>
                                                Это <span class="font-medium">отдельные поля картинок</span>
                                                (PhpWord <span class="font-mono">setImageValue</span>), не текстовые плейсхолдеры из блока «Плейсхолдеры».
                                            </p>
                                            <p>
                                                В DOCX нужны макросы в том же виде, что задаёте здесь, например
                                                <span class="font-mono">${signature}</span> и
                                                <span class="font-mono">${stamp}</span>
                                                или
                                                <span class="font-mono">&#123;&#123;stamp&#125;&#125;</span>
                                                — оба стиля обрабатываются. После выбора файла нажмите «Сохранить» внизу окна.
                                            </p>
                                            <p>
                                                Для фона под печатью лучше
                                                <span class="font-medium">PNG с прозрачностью</span>
                                                — в PDF через LibreOffice/Gotenberg она обычно сохраняется лучше, чем в HTML-предпросмотре.
                                            </p>
                                        </ServiceHint>
                                    </div>
                                    <div class="grid gap-4 md:grid-cols-2">
                                        <div class="space-y-2">
                                            <label class="text-sm font-medium">Плейсхолдер подписи</label>
                                            <input v-model="form.internal_signature_placeholder" type="text" class="field font-mono text-sm" autocomplete="off" />
                                            <div v-if="form.errors.internal_signature_placeholder" class="text-sm text-rose-600">
                                                {{ form.errors.internal_signature_placeholder }}
                                            </div>
                                        </div>
                                        <div class="space-y-2">
                                            <label class="text-sm font-medium">Плейсхолдер печати</label>
                                            <input v-model="form.internal_stamp_placeholder" type="text" class="field font-mono text-sm" autocomplete="off" />
                                            <div v-if="form.errors.internal_stamp_placeholder" class="text-sm text-rose-600">
                                                {{ form.errors.internal_stamp_placeholder }}
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mt-3 grid gap-3 md:grid-cols-2">
                                        <div class="space-y-2 rounded-xl border border-zinc-100 p-3 dark:border-zinc-800">
                                            <label class="text-sm font-medium">Файл подписи</label>
                                            <input
                                                ref="signatureImageFileInputRef"
                                                type="file"
                                                name="signature_image_file"
                                                accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp"
                                                class="field file:mr-3 file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:text-sm dark:file:bg-zinc-800"
                                                @change="onSignatureImageFileChange"
                                            />
                                            <div
                                                v-if="editingTemplate?.has_signature_image && editingTemplate?.signature_image_original_filename"
                                                class="text-xs text-zinc-500 dark:text-zinc-400"
                                            >
                                                Текущий файл: {{ editingTemplate.signature_image_original_filename }}
                                            </div>
                                            <div v-else-if="editingTemplate?.has_signature_image" class="text-xs text-zinc-500 dark:text-zinc-400">
                                                Текущий файл сохранён на сервере
                                            </div>
                                            <div v-if="form.errors.signature_image_file" class="text-sm text-rose-600">{{ form.errors.signature_image_file }}</div>
                                            <img
                                                v-if="signatureImagePreviewSrc"
                                                :src="signatureImagePreviewSrc"
                                                alt="Подпись"
                                                class="mt-2 max-h-20 rounded border border-zinc-200 object-contain dark:border-zinc-700"
                                            />
                                        </div>
                                        <div class="space-y-2 rounded-xl border border-zinc-100 p-3 dark:border-zinc-800">
                                            <label class="text-sm font-medium">Файл печати</label>
                                            <input
                                                ref="stampImageFileInputRef"
                                                type="file"
                                                name="stamp_image_file"
                                                accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp"
                                                class="field file:mr-3 file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:text-sm dark:file:bg-zinc-800"
                                                @change="onStampImageFileChange"
                                            />
                                            <div
                                                v-if="editingTemplate?.has_stamp_image && editingTemplate?.stamp_image_original_filename"
                                                class="text-xs text-zinc-500 dark:text-zinc-400"
                                            >
                                                Текущий файл: {{ editingTemplate.stamp_image_original_filename }}
                                            </div>
                                            <div v-else-if="editingTemplate?.has_stamp_image" class="text-xs text-zinc-500 dark:text-zinc-400">
                                                Текущий файл сохранён на сервере
                                            </div>
                                            <div v-if="form.errors.stamp_image_file" class="text-sm text-rose-600">{{ form.errors.stamp_image_file }}</div>
                                            <img
                                                v-if="stampImagePreviewSrc"
                                                :src="stampImagePreviewSrc"
                                                alt="Печать"
                                                class="mt-2 max-h-20 rounded border border-zinc-200 object-contain dark:border-zinc-700"
                                            />
                                        </div>
                                    </div>
                                    <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                        <div class="space-y-1">
                                            <label class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Подпись: ширина, мм</label>
                                            <input v-model.number="form.signature_image_width_mm" type="number" min="5" max="200" step="0.1" :class="crmFieldFluid" />
                                        </div>
                                        <div class="space-y-1">
                                            <label class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Подпись: высота, мм</label>
                                            <input v-model.number="form.signature_image_height_mm" type="number" min="5" max="200" step="0.1" :class="crmFieldFluid" />
                                        </div>
                                        <div class="space-y-1">
                                            <label class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Печать: ширина, мм</label>
                                            <input v-model.number="form.stamp_image_width_mm" type="number" min="5" max="200" step="0.1" :class="crmFieldFluid" />
                                        </div>
                                        <div class="space-y-1">
                                            <label class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Печать: высота, мм</label>
                                            <input v-model.number="form.stamp_image_height_mm" type="number" min="5" max="200" step="0.1" :class="crmFieldFluid" />
                                        </div>
                                        <div class="space-y-1">
                                            <label class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Подпись: сдвиг X, мм</label>
                                            <input v-model.number="form.signature_image_offset_x_mm" type="number" min="-200" max="200" step="0.1" :class="crmFieldFluid" />
                                        </div>
                                        <div class="space-y-1">
                                            <label class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Подпись: сдвиг Y, мм</label>
                                            <input v-model.number="form.signature_image_offset_y_mm" type="number" min="-200" max="200" step="0.1" :class="crmFieldFluid" />
                                        </div>
                                        <div class="space-y-1">
                                            <label class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Печать: сдвиг X, мм</label>
                                            <input v-model.number="form.stamp_image_offset_x_mm" type="number" min="-200" max="200" step="0.1" :class="crmFieldFluid" />
                                        </div>
                                        <div class="space-y-1">
                                            <label class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Печать: сдвиг Y, мм</label>
                                            <input v-model.number="form.stamp_image_offset_y_mm" type="number" min="-200" max="200" step="0.1" :class="crmFieldFluid" />
                                        </div>
                                    </div>

                                    <label class="mt-3 flex items-start gap-3 rounded-xl border border-zinc-200 p-3 dark:border-zinc-800">
                                        <input v-model="form.apply_crm_overlay_offsets" type="checkbox" class="mt-1 rounded border-zinc-300" />
                                        <div>
                                            <div class="flex items-center gap-2">
                                                <div class="text-sm font-medium">Смещения и привязка к странице из CRM</div>
                                                <ServiceHint @click.stop>
                                                    <p>
                                                        Если выключено, подпись и печать вставляются только в местах плейсхолдеров DOCX
                                                        (размеры сохраняются; сдвиги из CRM к файлу не применяются).
                                                    </p>
                                                </ServiceHint>
                                            </div>
                                        </div>
                                    </label>

                                    <div
                                        v-if="editingTemplate !== null && editingTemplate.has_source_file"
                                        class="mt-4 space-y-3 border-t border-zinc-200 pt-4 dark:border-zinc-800"
                                    >
                                        <div class="flex items-center gap-2">
                                            <div class="text-sm font-medium">Тестовая генерация DOCX</div>
                                            <ServiceHint>
                                                <p>
                                                    После первого сохранения с файлом DOCX откроется тестовая генерация по ID заказа или лида.
                                                    Без загруженного DOCX кнопки предпросмотра и скачивания недоступны.
                                                </p>
                                            </ServiceHint>
                                        </div>
                                    <div v-if="form.entity_type === 'order'" class="space-y-3">
                                        <div class="space-y-2">
                                            <label class="text-sm font-medium">ID заказа</label>
                                            <input v-model="previewOrderId" type="number" min="1" :class="crmFieldFluid" placeholder="Например, 125" />
                                        </div>
                                        <div class="flex flex-wrap gap-2">
                                            <button
                                                type="button"
                                                class="inline-flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm font-medium text-emerald-700 hover:bg-emerald-100 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300 dark:hover:bg-emerald-950/60"
                                                @click="previewOrderDraft"
                                            >
                                                <FileText class="h-4 w-4" />
                                                Предпросмотр в браузере
                                            </button>
                                            <button
                                                type="button"
                                                class="inline-flex items-center gap-2 rounded-xl border border-zinc-200 px-4 py-2 text-sm font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-600 dark:text-zinc-200 dark:hover:bg-zinc-800"
                                                @click="downloadOrderDraft"
                                            >
                                                Скачать DOCX
                                            </button>
                                        </div>
                                    </div>
                                    <div v-else-if="form.entity_type === 'lead'" class="space-y-3">
                                        <div class="space-y-2">
                                            <label class="text-sm font-medium">ID лида</label>
                                            <input v-model="previewLeadId" type="number" min="1" :class="crmFieldFluid" placeholder="Например, 18" />
                                        </div>
                                        <div class="flex flex-wrap gap-2">
                                            <button
                                                type="button"
                                                class="inline-flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm font-medium text-emerald-700 hover:bg-emerald-100 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300 dark:hover:bg-emerald-950/60"
                                                @click="previewLeadDraft"
                                            >
                                                <FileText class="h-4 w-4" />
                                                Предпросмотр в браузере
                                            </button>
                                            <button
                                                type="button"
                                                class="inline-flex items-center gap-2 rounded-xl border border-zinc-200 px-4 py-2 text-sm font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-600 dark:text-zinc-200 dark:hover:bg-zinc-800"
                                                @click="downloadLeadDraft"
                                            >
                                                Скачать DOCX
                                            </button>
                                        </div>
                                    </div>
                                    </div>
                                    <p v-else-if="editingTemplate !== null && !editingTemplate.has_source_file" class="mt-3 text-xs text-amber-800 dark:text-amber-200">
                                        Сохраните шаблон с загруженным DOCX — здесь появятся кнопки предпросмотра и скачивания.
                                    </p>
                                </div>
                            </div>

                            <div class="space-y-4">
                                <div class="border border-zinc-200 p-4 dark:border-zinc-800">
                                    <div class="mb-3 text-sm font-medium">Назначение</div>
                                    <div class="space-y-3">
                                        <label class="flex items-start gap-3">
                                            <input v-model="form.is_default" type="checkbox" class="mt-1 rounded border-zinc-300" />
                                            <div>
                                                <div class="flex items-center gap-2">
                                                    <div class="text-sm font-medium">Шаблон по умолчанию</div>
                                                    <ServiceHint @click.stop>
                                                        <p>
                                                            Для комбинации: тип документа, сторона печати (заказчик или перевозчик),
                                                            своя компания и тип перевозки. У заказчика и перевозчика — отдельные дефолты.
                                                        </p>
                                                        <p>
                                                            При нескольких «наших» компаниях для дефолта обязательно укажите «Свою компанию» выше.
                                                        </p>
                                                    </ServiceHint>
                                                </div>
                                                <p
                                                    v-if="form.is_default && ownCompanyOptions.length > 1 && !form.own_company_id"
                                                    class="mt-1 text-xs text-amber-700 dark:text-amber-300"
                                                >
                                                    Выберите свою компанию — иначе дефолт одной компании заменит дефолт другой.
                                                </p>
                                            </div>
                                        </label>
                                    </div>
                                </div>

                                <div class="border border-zinc-200 p-4 dark:border-zinc-800">
                                    <div class="mb-3 text-sm font-medium">Подпись и статус</div>
                                    <div class="space-y-3">
                                        <label class="flex items-start gap-3">
                                            <input v-model="form.requires_internal_signature" type="checkbox" class="mt-1 rounded border-zinc-300" />
                                            <div class="flex items-center gap-2">
                                                <div class="text-sm font-medium">Нужна внутренняя подпись</div>
                                                <ServiceHint @click.stop>
                                                    <p>В шаблоне будет включён контур внутренней подписи и печати.</p>
                                                </ServiceHint>
                                            </div>
                                        </label>
                                        <label class="flex items-start gap-3">
                                            <input v-model="form.requires_counterparty_signature" type="checkbox" class="mt-1 rounded border-zinc-300" />
                                            <div class="flex items-center gap-2">
                                                <div class="text-sm font-medium">Нужна подпись контрагента</div>
                                                <ServiceHint @click.stop>
                                                    <p>Шаблон участвует в двустороннем согласовании.</p>
                                                </ServiceHint>
                                            </div>
                                        </label>
                                        <label class="flex items-start gap-3">
                                            <input v-model="form.is_active" type="checkbox" class="mt-1 rounded border-zinc-300" />
                                            <div class="flex items-center gap-2">
                                                <div class="text-sm font-medium">Шаблон активен</div>
                                                <ServiceHint @click.stop>
                                                    <p>Неактивные шаблоны не предлагаются для генерации.</p>
                                                </ServiceHint>
                                            </div>
                                        </label>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2 border border-zinc-200 p-4 text-sm text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                                    <span>Как устроена генерация</span>
                                    <ServiceHint>
                                        <p>
                                            Следующий этап после этого экрана: разбор плейсхолдеров, генерация DOCX,
                                            внедрение подписи и печати, финальная конвертация в PDF.
                                        </p>
                                    </ServiceHint>
                                </div>
                            </div>
                        </div>

                        <div
                            v-show="templateModalTab === 'placeholders'"
                            class="min-h-0 flex-1 overflow-y-auto px-5 py-5"
                        >
                            <div class="border border-zinc-200 p-4 dark:border-zinc-800">
                                <div class="mb-3 flex items-center gap-2">
                                    <div class="text-sm font-medium">Сопоставление плейсхолдеров (текст и данные)</div>
                                    <ServiceHint>
                                        <p>
                                            Здесь — подстановки заказа/лида. Плейсхолдеры подписи и печати настраиваются в блоке
                                            «Основное» → «Подпись и печать для DOCX».
                                        </p>
                                        <p>
                                            В списке — итоговое сопоставление (сохранённое в БД + автоправила для типовых имён).
                                            Пустое поле не перезаписывает legacy-алиасы при генерации. Нажмите «Сохранить»,
                                            чтобы зафиксировать явные привязки в БД.
                                        </p>
                                    </ServiceHint>
                                </div>
                                    <div v-if="form.variable_mappings.length > 0" class="grid gap-4 md:grid-cols-2">
                                    <div
                                        v-for="(mapping, index) in form.variable_mappings"
                                        :key="`${index}-${mapping.placeholder}`"
                                        class="grid gap-3 rounded-2xl border border-zinc-200 p-3 dark:border-zinc-800"
                                    >
                                        <div>
                                            <div class="text-xs uppercase tracking-[0.2em] text-zinc-500 dark:text-zinc-400">Плейсхолдер</div>
                                            <div class="mt-1 font-mono text-sm break-all">{{ mapping.placeholder }}</div>
                                        </div>
                                        <div class="space-y-2">
                                            <label class="text-sm font-medium">Поле источника</label>
                                            <select v-model="form.variable_mappings[index].source_path" :class="crmFieldFluid">
                                                <option value="">Не сопоставлено</option>
                                                <option v-for="option in activeVariableOptions" :key="option.value" :value="option.value">
                                                    {{ option.label }}
                                                </option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                <div v-else class="text-sm text-zinc-500 dark:text-zinc-400">
                                    Сначала загрузи DOCX или открой шаблон, в котором уже обнаружены плейсхолдеры.
                                </div>
                            </div>
                        </div>

                        <div class="flex shrink-0 items-center justify-end gap-3 border-t border-zinc-200 px-5 py-4 dark:border-zinc-800">
                            <button
                                type="button"
                                :class="crmBtnNeutral"
                                @click="closeModal"
                            >
                                Отмена
                            </button>
                            <button
                                type="submit"
                                :class="crmBtnCreate"
                                :disabled="form.processing"
                            >
                                {{ form.processing ? 'Сохранение...' : 'Сохранить' }}
                            </button>
                        </div>
                    </form>
                </section>
            </div>
        </Teleport>

        <Teleport to="body">
            <div
                v-if="showPlaceholderGuide"
                class="fixed inset-0 z-[80] flex items-center justify-center bg-black/50 p-4"
                @click.self="showPlaceholderGuide = false"
            >
                <section class="flex max-h-[90vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-xl dark:border-zinc-800 dark:bg-zinc-900">
                    <div class="flex items-start justify-between gap-4 border-b border-zinc-200 px-5 py-4 dark:border-zinc-800">
                        <div>
                            <h2 class="text-lg font-semibold">Справочник плейсхолдеров DOCX</h2>
                            <p class="mt-1 text-sm text-zinc-500">{{ placeholderGuide.intro }}</p>
                        </div>
                        <button type="button" class="rounded-lg p-2 text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-800" @click="showPlaceholderGuide = false">
                            <X class="h-5 w-5" />
                        </button>
                    </div>

                    <div class="border-b border-zinc-200 px-5 py-3 dark:border-zinc-800">
                        <input
                            v-model="placeholderGuideSearch"
                            type="search"
                            placeholder="Поиск по названию или макросу..."
                            class="w-full rounded-xl border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-950"
                        />
                    </div>

                    <div class="flex flex-wrap gap-2 border-b border-zinc-200 px-5 py-3 dark:border-zinc-800">
                        <button
                            v-for="tab in placeholderGuideTabs"
                            :key="tab.key"
                            type="button"
                            :class="placeholderGuideTab === tab.key ? crmPillActive : crmPill"
                            @click="placeholderGuideTab = tab.key"
                        >
                            {{ tab.label }}
                        </button>
                    </div>

                    <div class="min-h-0 flex-1 overflow-y-auto px-5 py-4">
                        <ol v-if="placeholderGuideTab === 'steps'" class="list-decimal space-y-2 pl-5 text-sm text-zinc-700 dark:text-zinc-300">
                            <li v-for="(step, index) in placeholderGuide.usage_steps" :key="index">{{ step }}</li>
                        </ol>

                        <template v-else-if="placeholderGuideTab === 'order' || placeholderGuideTab === 'lead'">
                            <div v-for="group in filteredGuideEntityGroups" :key="group.name" class="mb-6">
                                <h3 class="text-sm font-medium">{{ group.name }}</h3>
                                <ul class="mt-2 divide-y divide-zinc-100 dark:divide-zinc-800">
                                    <li v-for="item in group.items" :key="item.value" class="grid gap-1 py-2 text-sm md:grid-cols-2">
                                        <span class="font-mono text-sky-700 dark:text-sky-300">{{ item.macro }}</span>
                                        <span class="text-zinc-600 dark:text-zinc-400">{{ item.label }}</span>
                                    </li>
                                </ul>
                            </div>
                        </template>

                        <template v-else-if="placeholderGuideTab === 'legacy'">
                            <div v-for="section in filteredLegacySections" :key="section.key" class="mb-6">
                                <h3 class="text-sm font-medium">{{ section.label }}</h3>
                                <ul class="mt-2 divide-y divide-zinc-100 dark:divide-zinc-800">
                                    <li v-for="item in section.items" :key="item.macro" class="grid gap-1 py-2 text-sm md:grid-cols-3">
                                        <span class="font-mono text-sky-700 dark:text-sky-300">${{ item.macro }}</span>
                                        <span class="font-mono text-zinc-500">{{ item.path }}</span>
                                        <span class="text-zinc-600 dark:text-zinc-400">{{ item.label }}</span>
                                    </li>
                                </ul>
                            </div>
                        </template>

                        <ul v-else class="space-y-3 text-sm">
                            <li v-for="item in filteredSpecialMacros" :key="item.macro" class="rounded-xl border border-zinc-200 p-3 dark:border-zinc-800">
                                <div class="font-mono text-sky-700 dark:text-sky-300">{{ item.macro }}</div>
                                <div class="mt-1 text-zinc-600 dark:text-zinc-400">{{ item.description }}</div>
                            </li>
                        </ul>
                    </div>
                </section>
            </div>
        </Teleport>
    </div>
</template>

<script setup>
import { computed, markRaw, nextTick, onMounted, ref, shallowRef, toRaw, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { FileText, ChevronDown, ChevronUp, Pencil, Plus, Trash2, X } from 'lucide-vue-next';
import CrmLayout from '@/Layouts/CrmLayout.vue';
import CrmPageHeader from '@/Components/Crm/CrmPageHeader.vue';
import ServiceHint from '@/Components/Crm/ServiceHint.vue';
import { shouldHideFromVariableMapping } from '@/support/printFormClonePlaceholders.js';
import {
    crmBtnCreate,
    crmBtnNeutral,
    crmBtnPrimary,
    crmFieldFluid,
    crmModalFormShell,
    crmModalPanel,
    crmPageTitleSm,
    crmPanel,
    crmPill,
    crmPillActive,
    crmStatCard,
} from '@/support/crmUi.js';

defineOptions({
    layout: (h, page) => h(CrmLayout, { activeKey: 'settings', activeSubKey: 'configuration', activeLeafKey: 'templates', mainFill: true }, () => page),
});

const props = defineProps({
    pageTab: {
        type: String,
        default: 'templates',
    },
    templates: {
        type: Array,
        default: () => [],
    },
    editTemplateId: {
        type: Number,
        default: null,
    },
    contractorOptions: {
        type: Array,
        default: () => [],
    },
    ownCompanyOptions: {
        type: Array,
        default: () => [],
    },
    transportScopeOptions: {
        type: Array,
        default: () => [],
    },
    entityTypeOptions: {
        type: Array,
        default: () => [],
    },
    documentTypeOptions: {
        type: Array,
        default: () => [],
    },
    documentGroupOptions: {
        type: Array,
        default: () => [],
    },
    partyOptions: {
        type: Array,
        default: () => [],
    },
    sourceTypeOptions: {
        type: Array,
        default: () => [],
    },
    orderVariableOptions: {
        type: Array,
        default: () => [],
    },
    leadVariableOptions: {
        type: Array,
        default: () => [],
    },
    placeholderGuide: {
        type: Object,
        default: () => ({
            intro: '',
            usage_steps: [],
            entity_types: [],
            legacy_aliases: [],
            special_macros: [],
        }),
    },
    tenantPlaceholderAliases: {
        type: Array,
        default: () => [],
    },
    catalogPathOptions: {
        type: Array,
        default: () => [],
    },
    documentPreview: {
        type: Object,
        default: () => ({
            driver: 'html',
            gotenberg_url_configured: false,
            pdf_preview_available: false,
            hint: '',
        }),
    },
    basicTermsEditor: {
        type: Object,
        default: () => ({
            enabled: false,
            activeParty: 'customer',
            activeContractorId: null,
            rows: [],
            partyOptions: [],
            placeholderHelp: {},
            globalRowCounts: {},
        }),
    },
});

const showPlaceholderGuide = ref(false);
const placeholderGuideSearch = ref('');
const placeholderGuideTab = ref('steps');

const placeholderGuideTabs = [
    { key: 'steps', label: 'Как настроить' },
    { key: 'order', label: 'Заказ' },
    { key: 'lead', label: 'Лид / КП' },
    { key: 'legacy', label: 'Короткие имена' },
    { key: 'special', label: 'Таблицы и QR' },
];

const activeGuideEntity = computed(() =>
    props.placeholderGuide.entity_types?.find((entity) => entity.key === placeholderGuideTab.value) ?? null,
);

function matchesGuideSearch(...parts) {
    const query = placeholderGuideSearch.value.trim().toLowerCase();

    if (query === '') {
        return true;
    }

    return parts.some((part) => String(part ?? '').toLowerCase().includes(query));
}

const filteredGuideEntityGroups = computed(() => {
    const groups = activeGuideEntity.value?.groups ?? [];

    return groups
        .map((group) => ({
            ...group,
            items: (group.items ?? []).filter((item) => matchesGuideSearch(item.macro, item.label, item.value)),
        }))
        .filter((group) => group.items.length > 0);
});

const filteredLegacySections = computed(() =>
    (props.placeholderGuide.legacy_aliases ?? [])
        .map((section) => ({
            ...section,
            items: (section.items ?? []).filter((item) => matchesGuideSearch(item.macro, item.path, item.label)),
        }))
        .filter((section) => section.items.length > 0),
);

const filteredSpecialMacros = computed(() =>
    (props.placeholderGuide.special_macros ?? []).filter((item) => matchesGuideSearch(item.macro, item.description)),
);

let basicTermRowKey = 0;

function mapBasicTermsRows(rows) {
    return (rows ?? []).map((row) => ({
        key: `term-${basicTermRowKey += 1}`,
        body: String(row?.body ?? ''),
    }));
}

const pageTab = computed(() => {
    if (props.pageTab === 'basic-terms') return 'basic-terms';
    if (props.pageTab === 'aliases') return 'aliases';
    return 'templates';
});

const aliasForm = ref(
    (props.tenantPlaceholderAliases ?? []).map((row) => ({
        macro: String(row?.macro ?? ''),
        path: String(row?.path ?? ''),
    })),
);
const aliasSaving = ref(false);

function saveAliases() {
    aliasSaving.value = true;
    router.put(route('settings.templates.placeholder-aliases.update'), {
        aliases: aliasForm.value,
    }, {
        preserveScroll: true,
        onFinish: () => {
            aliasSaving.value = false;
        },
    });
}

const basicTermsParty = ref(props.basicTermsEditor.activeParty ?? 'customer');
const basicTermsContractorId = ref(props.basicTermsEditor.activeContractorId ?? null);

const basicTermsForm = useForm({
    party: basicTermsParty.value,
    contractor_id: basicTermsContractorId.value,
    items: mapBasicTermsRows(props.basicTermsEditor.rows),
});

const activeBasicTermsPlaceholderHelp = computed(() => {
    const help = props.basicTermsEditor.placeholderHelp?.[basicTermsParty.value] ?? {};

    return {
        anchor: help.anchor ?? 'cp_basic_terms_row_text',
        macros: Array.isArray(help.macros) ? help.macros : [],
    };
});

function basicTermsQueryParams(overrides = {}) {
    return {
        tab: 'basic-terms',
        party: overrides.party ?? basicTermsParty.value,
        contractor_id: overrides.contractor_id ?? basicTermsContractorId.value ?? undefined,
    };
}

function syncBasicTermsFormFromProps(editor) {
    basicTermsParty.value = editor?.activeParty ?? 'customer';
    basicTermsContractorId.value = editor?.activeContractorId ?? null;
    basicTermsForm.party = basicTermsParty.value;
    basicTermsForm.contractor_id = basicTermsContractorId.value;
    basicTermsForm.items = mapBasicTermsRows(editor?.rows);
    basicTermsForm.clearErrors();
}

watch(
    () => props.basicTermsEditor,
    (editor) => {
        syncBasicTermsFormFromProps(editor);
    },
    { deep: true },
);

function switchPageTab(tab) {
    if (tab === pageTab.value) {
        return;
    }

    const query = tab === 'basic-terms'
        ? basicTermsQueryParams()
        : (tab === 'aliases' ? { tab: 'aliases' } : {});

    router.get(
        route('settings.templates.index'),
        query,
        { preserveState: true, preserveScroll: true },
    );
}

function switchBasicTermsParty(party) {
    if (party === basicTermsParty.value) {
        return;
    }

    router.get(route('settings.templates.index'), basicTermsQueryParams({ party }), {
        preserveState: true,
        preserveScroll: true,
        only: ['basicTermsEditor', 'pageTab'],
    });
}

function reloadBasicTermsScope() {
    router.get(
        route('settings.templates.index'),
        basicTermsQueryParams({ contractor_id: basicTermsContractorId.value ?? undefined }),
        {
            preserveState: true,
            preserveScroll: true,
            only: ['basicTermsEditor', 'pageTab'],
        },
    );
}

function addBasicTermRow() {
    basicTermsForm.items.push({
        key: `term-${basicTermRowKey += 1}`,
        body: '',
    });
}

function removeBasicTermRow(index) {
    basicTermsForm.items.splice(index, 1);
}

function moveBasicTermRow(index, direction) {
    const target = index + direction;

    if (target < 0 || target >= basicTermsForm.items.length) {
        return;
    }

    const items = [...basicTermsForm.items];
    const [row] = items.splice(index, 1);
    items.splice(target, 0, row);
    basicTermsForm.items = items;
}

function saveBasicTerms() {
    basicTermsForm.party = basicTermsParty.value;
    basicTermsForm.contractor_id = basicTermsContractorId.value;
    basicTermsForm.transform((data) => ({
        party: data.party,
        contractor_id: data.contractor_id,
        items: (data.items ?? []).map((row) => String(row.body ?? '').trim()),
    }));
    basicTermsForm.put(route('settings.templates.basic-terms.update'), {
        preserveScroll: true,
    });
}

const showModal = ref(false);
const editingTemplate = ref(null);
const sourceDocxFileInputRef = ref(null);
const signatureImageFileInputRef = ref(null);
const stampImageFileInputRef = ref(null);
/** Plain (non-proxied) File picks — never store upload bytes on useForm(). */
const pendingSourceFile = shallowRef(null);
const pendingSignatureFile = shallowRef(null);
const pendingStampFile = shallowRef(null);
const pendingSignaturePreviewUrl = ref(null);
const pendingStampPreviewUrl = ref(null);
const templateModalTab = ref('main');
const previewOrderId = ref('');
const previewLeadId = ref('');

const signatureImagePreviewSrc = computed(
    () => pendingSignaturePreviewUrl.value || editingTemplate.value?.signature_image_preview_url || null,
);
const stampImagePreviewSrc = computed(
    () => pendingStampPreviewUrl.value || editingTemplate.value?.stamp_image_preview_url || null,
);

function revokePendingOverlayPreview(kind) {
    if (kind === 'signature' || kind === 'both') {
        if (pendingSignaturePreviewUrl.value) {
            URL.revokeObjectURL(pendingSignaturePreviewUrl.value);
            pendingSignaturePreviewUrl.value = null;
        }
    }
    if (kind === 'stamp' || kind === 'both') {
        if (pendingStampPreviewUrl.value) {
            URL.revokeObjectURL(pendingStampPreviewUrl.value);
            pendingStampPreviewUrl.value = null;
        }
    }
}

function clearOverlayFileInputs() {
    form.signature_image_file = null;
    form.stamp_image_file = null;
    form.source_file = null;
    pendingSignatureFile.value = null;
    pendingStampFile.value = null;
    pendingSourceFile.value = null;
    if (signatureImageFileInputRef.value) {
        signatureImageFileInputRef.value.value = '';
    }
    if (stampImageFileInputRef.value) {
        stampImageFileInputRef.value.value = '';
    }
    if (sourceDocxFileInputRef.value) {
        sourceDocxFileInputRef.value.value = '';
    }
}

/**
 * Vue reactive / useForm wraps File in a Proxy: `instanceof File` stays true, but
 * `FormData.append` throws "parameter 2 is not of type 'Blob'" (or sends an empty
 * part). Keep picks in shallowRef + rebuild File from the native input bytes.
 */
function plainFileFromNativeInput(inputRef) {
    const native = inputRef?.value?.files?.[0] ?? null;
    if (!native || !(native.size > 0)) {
        return null;
    }
    try {
        return new File([native], native.name, {
            type: native.type || 'application/octet-stream',
            lastModified: native.lastModified || Date.now(),
        });
    } catch {
        return null;
    }
}

function plainFileFromPending(pending) {
    const file = pending?.value ?? null;
    if (!file || !(file.size > 0)) {
        return null;
    }
    try {
        return new File([file], file.name, {
            type: file.type || 'application/octet-stream',
            lastModified: file.lastModified || Date.now(),
        });
    } catch {
        return null;
    }
}

function withTemplateFiles(data) {
    const payload = { ...toRaw(data) };
    // Never send useForm()'s proxied file slots — they break FormData.append.
    delete payload.signature_image_file;
    delete payload.stamp_image_file;
    delete payload.source_file;

    const signature = plainFileFromNativeInput(signatureImageFileInputRef)
        ?? plainFileFromPending(pendingSignatureFile);
    const stamp = plainFileFromNativeInput(stampImageFileInputRef)
        ?? plainFileFromPending(pendingStampFile);
    const source = plainFileFromNativeInput(sourceDocxFileInputRef)
        ?? plainFileFromPending(pendingSourceFile);

    if (signature) {
        payload.signature_image_file = signature;
    }
    if (stamp) {
        payload.stamp_image_file = stamp;
    }
    if (source) {
        payload.source_file = source;
    }

    return payload;
}

const form = useForm({
    code: '',
    name: '',
    entity_type: props.entityTypeOptions[0]?.value ?? 'order',
    document_type: props.documentTypeOptions[0]?.value ?? 'contract_request',
    document_group: props.documentGroupOptions[0]?.value ?? 'contractual',
    party: props.partyOptions[0]?.value ?? 'internal',
    source_type: props.sourceTypeOptions[0]?.value ?? 'system',
    contractor_id: null,
    own_company_id: null,
    transport_scope: props.transportScopeOptions[0]?.value ?? 'any',
    is_default: false,
    requires_internal_signature: true,
    requires_counterparty_signature: false,
    is_active: true,
    source_file: null,
    variable_mappings: [],
    internal_signature_placeholder: 'signature',
    internal_stamp_placeholder: 'stamp',
    signature_image_width_mm: 42,
    signature_image_height_mm: 18,
    signature_image_offset_x_mm: 0,
    signature_image_offset_y_mm: 0,
    stamp_image_width_mm: 40,
    stamp_image_height_mm: 40,
    stamp_image_offset_x_mm: 0,
    stamp_image_offset_y_mm: 0,
    apply_crm_overlay_offsets: true,
    signature_image_file: null,
    stamp_image_file: null,
});

const externalTemplateCount = computed(() => props.templates.filter((template) => template.source_type === 'external_docx').length);
const defaultTemplateCount = computed(() => props.templates.filter((template) => template.is_default).length);
const activeVariableOptions = computed(() => (form.entity_type === 'lead' ? props.leadVariableOptions : props.orderVariableOptions));

watch(() => form.source_type, (sourceType) => {
    if (sourceType !== 'external_docx') {
        form.contractor_id = null;
    }
});

function resetForm() {
    form.reset();
    form.clearErrors();
    form.code = '';
    form.name = '';
    form.entity_type = props.entityTypeOptions[0]?.value ?? 'order';
    form.document_type = props.documentTypeOptions[0]?.value ?? 'contract_request';
    form.document_group = props.documentGroupOptions[0]?.value ?? 'contractual';
    form.party = props.partyOptions[0]?.value ?? 'internal';
    form.source_type = props.sourceTypeOptions[0]?.value ?? 'system';
    form.contractor_id = null;
    form.own_company_id = null;
    form.transport_scope = props.transportScopeOptions[0]?.value ?? 'any';
    form.is_default = false;
    form.requires_internal_signature = true;
    form.requires_counterparty_signature = false;
    form.is_active = true;
    form.source_file = null;
    form.variable_mappings = [];
    form.internal_signature_placeholder = 'signature';
    form.internal_stamp_placeholder = 'stamp';
    form.signature_image_width_mm = 42;
    form.signature_image_height_mm = 18;
    form.signature_image_offset_x_mm = 0;
    form.signature_image_offset_y_mm = 0;
    form.stamp_image_width_mm = 40;
    form.stamp_image_height_mm = 40;
    form.stamp_image_offset_x_mm = 0;
    form.stamp_image_offset_y_mm = 0;
    form.apply_crm_overlay_offsets = true;
    clearOverlayFileInputs();
    revokePendingOverlayPreview('both');
    previewOrderId.value = '';
    previewLeadId.value = '';
}

function openCreateModal() {
    editingTemplate.value = null;
    resetForm();
    templateModalTab.value = 'main';
    showModal.value = true;
}

function openEditModal(template) {
    editingTemplate.value = template;
    form.clearErrors();
    form.code = template.code;
    form.name = template.name;
    form.entity_type = template.entity_type;
    form.document_type = template.document_type;
    form.document_group = template.document_group;
    form.party = template.party;
    form.source_type = template.source_type;
    form.contractor_id = template.contractor_id ?? null;
    form.own_company_id = template.own_company_id ?? null;
    form.transport_scope = template.transport_scope ?? props.transportScopeOptions[0]?.value ?? 'any';
    form.is_default = Boolean(template.is_default);
    form.requires_internal_signature = Boolean(template.requires_internal_signature);
    form.requires_counterparty_signature = Boolean(template.requires_counterparty_signature);
    form.is_active = Boolean(template.is_active);
    form.source_file = null;
    form.variable_mappings = buildVariableMappings(template);
    form.internal_signature_placeholder = template.internal_signature_placeholder ?? 'signature';
    form.internal_stamp_placeholder = template.internal_stamp_placeholder ?? 'stamp';
    form.signature_image_width_mm = Number(template.signature_image_width_mm ?? 42);
    form.signature_image_height_mm = Number(template.signature_image_height_mm ?? 18);
    form.signature_image_offset_x_mm = Number(template.signature_image_offset_x_mm ?? 0);
    form.signature_image_offset_y_mm = Number(template.signature_image_offset_y_mm ?? 0);
    form.stamp_image_width_mm = Number(template.stamp_image_width_mm ?? 40);
    form.stamp_image_height_mm = Number(template.stamp_image_height_mm ?? 40);
    form.stamp_image_offset_x_mm = Number(template.stamp_image_offset_x_mm ?? 0);
    form.stamp_image_offset_y_mm = Number(template.stamp_image_offset_y_mm ?? 0);
    form.apply_crm_overlay_offsets = template.apply_crm_overlay_offsets !== false;
    clearOverlayFileInputs();
    revokePendingOverlayPreview('both');
    previewOrderId.value = '';
    previewLeadId.value = '';
    templateModalTab.value = 'main';
    showModal.value = true;
}

function draftPreviewCacheBust(templateRef) {
    const stamp = Date.now();
    const t = templateRef;
    if (t?.updated_at) {
        const parsed = Date.parse(t.updated_at);
        if (!Number.isNaN(parsed)) {
            return `${parsed}-${stamp}`;
        }
    }

    return stamp;
}

function previewTemplateFromRow(template) {
    if (!template?.has_source_file) {
        window.alert('У шаблона нет загруженного DOCX-файла.');
        return;
    }

    if (template.entity_type === 'order') {
        const orderId = String(window.prompt('ID заказа для предпросмотра', String(previewOrderId.value || '')) || '').trim();
        if (orderId === '') {
            return;
        }
        previewOrderId.value = orderId;
        // v5: open generate-order-draft PDF/DOCX directly (PhpWord setImageValue overlays).
        window.open(
            route('settings.templates.generate-order-draft', {
                printFormTemplate: template.id,
                order_id: orderId,
                preview: 1,
                preview_mode: 'browser',
                cb: draftPreviewCacheBust(template),
            }),
            '_blank'
        );
        return;
    }

    if (template.entity_type === 'lead') {
        const leadId = String(window.prompt('ID лида для предпросмотра', String(previewLeadId.value || '')) || '').trim();
        if (leadId === '') {
            return;
        }
        previewLeadId.value = leadId;
        window.open(
            route('settings.templates.generate-lead-draft', {
                printFormTemplate: template.id,
                lead_id: leadId,
                preview: 1,
                preview_mode: 'browser',
                cb: draftPreviewCacheBust(template),
            }),
            '_blank'
        );
        return;
    }

    window.alert('Для этого типа шаблона быстрый предпросмотр пока не настроен.');
}

function closeModal() {
    showModal.value = false;
    editingTemplate.value = null;
    resetForm();
}

function onFileChange(event) {
    const file = event.target.files?.[0] ?? null;
    pendingSourceFile.value = file ? markRaw(file) : null;
    // Keep useForm slot null — proxied Files break multipart (see withTemplateFiles).
    form.source_file = null;
}

function onSignatureImageFileChange(event) {
    const file = event.target.files?.[0] ?? null;
    pendingSignatureFile.value = file ? markRaw(file) : null;
    form.signature_image_file = null;
    revokePendingOverlayPreview('signature');
    if (file && typeof file === 'object' && typeof file.size === 'number' && file.size > 0) {
        pendingSignaturePreviewUrl.value = URL.createObjectURL(file);
    }
}

function onStampImageFileChange(event) {
    const file = event.target.files?.[0] ?? null;
    pendingStampFile.value = file ? markRaw(file) : null;
    form.stamp_image_file = null;
    revokePendingOverlayPreview('stamp');
    if (file && typeof file === 'object' && typeof file.size === 'number' && file.size > 0) {
        pendingStampPreviewUrl.value = URL.createObjectURL(file);
    }
}

function labelFor(options, value) {
    return options.find((option) => option.value === value)?.label ?? value;
}

function entityTypeLabel(value) {
    return labelFor(props.entityTypeOptions, value);
}

function documentTypeLabel(value) {
    return labelFor(props.documentTypeOptions, value);
}

function documentGroupLabel(value) {
    return labelFor(props.documentGroupOptions, value);
}

function partyLabel(value) {
    return labelFor(props.partyOptions, value);
}

function transportScopeLabel(value) {
    return labelFor(props.transportScopeOptions, value);
}

function sourceTypeLabel(value) {
    return labelFor(props.sourceTypeOptions, value);
}

function imageOverlayPlaceholderSet(template) {
    const names = [
        template?.internal_signature_placeholder,
        template?.internal_stamp_placeholder,
        'signature',
        'stamp',
    ];

    return new Set(
        names
            .map((s) => String(s ?? '').trim())
            .filter((s) => s !== ''),
    );
}

function imageOverlayPlaceholderSetFromForm() {
    const names = [
        form.internal_signature_placeholder,
        form.internal_stamp_placeholder,
        'signature',
        'stamp',
    ];

    return new Set(
        names
            .map((s) => String(s ?? '').trim())
            .filter((s) => s !== ''),
    );
}

function buildVariableMappings(template) {
    const currentMapping = template.variable_mapping || {};
    const skipImages = imageOverlayPlaceholderSet(template);

    return (template.variables || [])
        .filter((placeholder) => !skipImages.has(placeholder) && !shouldHideFromVariableMapping(placeholder))
        .map((placeholder) => ({
            placeholder,
            source_path: currentMapping[placeholder] || '',
        }));
}

/**
 * После замены DOCX на сервере обновляются settings.variables; объект editingTemplate
 * мог остаться ссылкой на старую строку из props — тогда модалка показывает старые плейсхолдеры.
 */
function resyncEditingTemplateFromTemplatesList(templatesList) {
    if (!showModal.value || editingTemplate.value === null || !Array.isArray(templatesList)) {
        return;
    }
    const id = editingTemplate.value.id;
    const fresh = templatesList.find((t) => t.id === id);
    if (!fresh) {
        return;
    }
    const cur = editingTemplate.value;
    const varsEqual = JSON.stringify(cur.variables ?? []) === JSON.stringify(fresh.variables ?? []);
    const metaEqual = cur.updated_at === fresh.updated_at && cur.version === fresh.version && cur.original_filename === fresh.original_filename;
    const overlayEqual = cur.has_signature_image === fresh.has_signature_image
        && cur.has_stamp_image === fresh.has_stamp_image
        && cur.signature_image_preview_url === fresh.signature_image_preview_url
        && cur.stamp_image_preview_url === fresh.stamp_image_preview_url;
    if (varsEqual && metaEqual && overlayEqual) {
        return;
    }
    editingTemplate.value = fresh;
    form.variable_mappings = buildVariableMappings(fresh);
    form.source_file = null;
    if (sourceDocxFileInputRef.value) {
        sourceDocxFileInputRef.value.value = '';
    }
    // Drop stale File handles; keep blob thumbs until server URLs arrive.
    clearOverlayFileInputs();
    if (fresh.has_signature_image && fresh.signature_image_preview_url) {
        revokePendingOverlayPreview('signature');
    }
    if (fresh.has_stamp_image && fresh.stamp_image_preview_url) {
        revokePendingOverlayPreview('stamp');
    }
}

onMounted(() => {
    const editId = Number(props.editTemplateId || 0);
    if (!editId) {
        return;
    }
    const row = (props.templates ?? []).find((t) => Number(t.id) === editId);
    if (row) {
        openEditModal(row);
    }
});

watch(
    () => props.templates,
    (templatesList) => {
        resyncEditingTemplateFromTemplatesList(templatesList);
    },
    { deep: true },
);

watch(
    () => [form.internal_signature_placeholder, form.internal_stamp_placeholder],
    () => {
        const skip = imageOverlayPlaceholderSetFromForm();
        form.variable_mappings = form.variable_mappings.filter((row) => !skip.has(row.placeholder));
    },
);

function pipelineStatusLabel(value) {
    return {
        draft: 'Черновик',
        uploaded: 'Загружен',
        uploaded_without_placeholders: 'Без плейсхолдеров',
        placeholders_ready: 'Плейсхолдеры готовы',
    }[value] ?? value;
}

function pipelineStatusClass(value) {
    return {
        draft: 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300',
        uploaded: 'bg-sky-100 text-sky-700 dark:bg-sky-950/40 dark:text-sky-300',
        uploaded_without_placeholders: 'bg-rose-100 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300',
        placeholders_ready: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300',
    }[value] ?? 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300';
}

/**
 * Build multipart manually so Inertia never runs objectToFormData on Vue-proxied
 * File slots (those throw "parameter 2 is not of type 'Blob'" in Chromium).
 */
function buildTemplateFormData(data, { methodPatch = false } = {}) {
    const payload = withTemplateFiles(data);
    payload.apply_crm_overlay_offsets = data.apply_crm_overlay_offsets === true
        || data.apply_crm_overlay_offsets === '1'
        || data.apply_crm_overlay_offsets === 1
        ? '1'
        : '0';

    const fd = new FormData();
    if (methodPatch) {
        fd.append('_method', 'patch');
    }

    for (const [key, value] of Object.entries(payload)) {
        // Vue may leave a Proxy(File): instanceof File is true, but FormData.append
        // rejects it. Blob.slice() always returns a real Blob Chromium accepts.
        if (typeof Blob !== 'undefined' && value instanceof Blob && Number(value.size) > 0) {
            const filename = typeof value.name === 'string' && value.name !== ''
                ? value.name
                : `${key}.bin`;
            const blob = value.slice(0, value.size, value.type || undefined);
            fd.append(key, blob, filename);
            continue;
        }
        if (Array.isArray(value)) {
            value.forEach((row, index) => {
                if (row && typeof row === 'object') {
                    Object.entries(row).forEach(([rowKey, rowValue]) => {
                        fd.append(
                            `${key}[${index}][${rowKey}]`,
                            rowValue == null ? '' : String(rowValue),
                        );
                    });
                } else {
                    fd.append(`${key}[${index}]`, row == null ? '' : String(row));
                }
            });
            continue;
        }
        if (typeof value === 'boolean') {
            fd.append(key, value ? '1' : '0');
            continue;
        }
        if (value === null || value === undefined) {
            fd.append(key, '');
            continue;
        }
        fd.append(key, String(value));
    }

    return fd;
}

function submit() {
    if (editingTemplate.value === null) {
        form
            .transform((data) => buildTemplateFormData(data))
            .post(route('settings.templates.store'), {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    form.transform((data) => data);
                    const hadSignatureUpload = Boolean(pendingSignaturePreviewUrl.value);
                    const hadStampUpload = Boolean(pendingStampPreviewUrl.value);
                    clearOverlayFileInputs();
                    revokePendingOverlayPreview('both');
                    // Force fresh index props so has_* / preview URLs match DB (v5 relies on same redirect props).
                    router.reload({
                        only: ['templates'],
                        preserveScroll: true,
                        preserveState: true,
                        onSuccess: () => {
                            resyncEditingTemplateFromTemplatesList(props.templates);
                            const id = editingTemplate.value?.id;
                            const fresh = Array.isArray(props.templates)
                                ? props.templates.find((t) => t.id === id)
                                : null;
                            if (fresh && hadSignatureUpload && !fresh.has_signature_image) {
                                window.alert('Подпись не сохранилась на сервере. Проверьте формат PNG/JPG и права storage/app/private.');
                            }
                            if (fresh && hadStampUpload && !fresh.has_stamp_image) {
                                window.alert('Печать не сохранилась на сервере. Проверьте формат PNG/JPG и права storage/app/private.');
                            }
                        },
                    });
                },
                onError: () => {
                    form.transform((data) => data);
                },
            });
        return;
    }

    form
        .transform((data) => buildTemplateFormData(data, { methodPatch: true }))
        .post(route('settings.templates.update', editingTemplate.value.id), {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onSuccess: async () => {
                form.transform((data) => data);
                await nextTick();
                const id = editingTemplate.value?.id;
                const hadSignatureUpload = Boolean(pendingSignaturePreviewUrl.value);
                const hadStampUpload = Boolean(pendingStampPreviewUrl.value);
                // Drop blob thumbs after save — server URLs come from reloaded templates props.
                clearOverlayFileInputs();
                revokePendingOverlayPreview('both');
                router.reload({
                    only: ['templates'],
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: () => {
                        const fresh = Array.isArray(props.templates)
                            ? props.templates.find((t) => t.id === id)
                            : null;
                        if (fresh) {
                            editingTemplate.value = fresh;
                            if (hadSignatureUpload && !fresh.has_signature_image) {
                                window.alert('Подпись не сохранилась на сервере. Проверьте формат PNG/JPG и права storage/app/private.');
                            }
                            if (hadStampUpload && !fresh.has_stamp_image) {
                                window.alert('Печать не сохранилась на сервере. Проверьте формат PNG/JPG и права storage/app/private.');
                            }
                        }
                        resyncEditingTemplateFromTemplatesList(props.templates);
                    },
                });
            },
            onError: () => {
                form.transform((data) => data);
            },
        });
}

function removeTemplate(template) {
    if (!window.confirm(`Удалить шаблон ${template.name}?`)) {
        return;
    }

    router.delete(route('settings.templates.destroy', template.id), {
        preserveScroll: true,
    });
}

function previewOrderDraft() {
    if (editingTemplate.value === null) {
        return;
    }

    const orderId = String(previewOrderId.value || '').trim();

    if (orderId === '') {
        window.alert('Укажи ID заказа для тестовой генерации.');
        return;
    }

    // v5: generate-order-draft with overlays baked via PhpWord → Gotenberg PDF.
    window.open(
        route('settings.templates.generate-order-draft', {
            printFormTemplate: editingTemplate.value.id,
            order_id: orderId,
            preview: 1,
            preview_mode: 'browser',
            cb: draftPreviewCacheBust(editingTemplate.value),
        }),
        '_blank'
    );
}

function downloadOrderDraft() {
    if (editingTemplate.value === null) {
        return;
    }

    const orderId = String(previewOrderId.value || '').trim();

    if (orderId === '') {
        window.alert('Укажи ID заказа для тестовой генерации.');
        return;
    }

    window.location.href = route('settings.templates.generate-order-draft', {
        printFormTemplate: editingTemplate.value.id,
        order_id: orderId,
        cb: draftPreviewCacheBust(editingTemplate.value),
    });
}

function previewLeadDraft() {
    if (editingTemplate.value === null) {
        return;
    }

    const leadId = String(previewLeadId.value || '').trim();

    if (leadId === '') {
        window.alert('Укажи ID лида для тестовой генерации.');
        return;
    }

    window.open(
        route('settings.templates.generate-lead-draft', {
            printFormTemplate: editingTemplate.value.id,
            lead_id: leadId,
            preview: 1,
            preview_mode: 'browser',
            cb: draftPreviewCacheBust(editingTemplate.value),
        }),
        '_blank'
    );
}

function downloadLeadDraft() {
    if (editingTemplate.value === null) {
        return;
    }

    const leadId = String(previewLeadId.value || '').trim();

    if (leadId === '') {
        window.alert('Укажи ID лида для тестовой генерации.');
        return;
    }

    window.location.href = route('settings.templates.generate-lead-draft', {
        printFormTemplate: editingTemplate.value.id,
        lead_id: leadId,
        cb: draftPreviewCacheBust(editingTemplate.value),
    });
}
</script>

