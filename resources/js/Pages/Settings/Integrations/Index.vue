<template>
    <div class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto">
        <CrmPageHeader
            title="Интеграция"
            lead="Типовые коннекторы 1С и банков. Не путать со «Связями MCP» — там внешний ИИ читает CRM."
        />

        <div
            v-if="!feature_enabled"
            class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-100"
        >
            <div class="flex items-start gap-2 font-medium">
                <Lock class="mt-0.5 h-4 w-4 shrink-0" />
                {{ upsell.title }}
            </div>
            <p class="mt-1 text-amber-900/90 dark:text-amber-100/90">{{ upsell.body }}</p>
        </div>

        <p
            v-else-if="!can_manage"
            class="rounded-xl border border-zinc-200 bg-zinc-50 px-4 py-3 text-sm text-zinc-700 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200"
        >
            Просмотр доступен. Менять коннекторы может только администратор тенанта.
        </p>

        <section v-if="feature_enabled" :class="`${crmPanel} space-y-2 p-3`">
            <h2 class="text-sm font-semibold">Подключённые</h2>
            <p v-if="connectors.length === 0" class="text-sm text-zinc-500">Пока ничего не подключено — выберите карточку каталога ниже.</p>
            <div v-else class="space-y-1.5">
                <div
                    v-for="row in connectors"
                    :key="row.id"
                    class="flex flex-col gap-2 rounded-lg border border-zinc-200 px-2.5 py-2 dark:border-zinc-700 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="flex min-w-0 items-center gap-2.5">
                        <IntegrationBrandMark :adapter-key="row.adapter_key" :label="row.label" />
                        <div class="min-w-0">
                            <div class="truncate text-sm font-medium">{{ row.label }}</div>
                            <div class="truncate text-[11px] text-zinc-500">
                                {{ row.enabled ? 'вкл' : 'выкл' }}
                                · {{ row.runtime_status }}
                                · {{ row.managed_by === 'platform' ? 'платформа' : 'тенант' }}
                                · секреты: {{ row.has_secrets ? 'заданы' : 'нет' }}
                                <template v-if="row.adapter_key === 'vtb_bank'">
                                    · шлюз: {{ gatewaySeenLabel(row) }}
                                </template>
                            </div>
                        </div>
                    </div>
                    <div v-if="can_manage && row.managed_by !== 'platform'" class="flex flex-wrap gap-1.5">
                        <button type="button" :class="crmBtnSecondary" class="!px-2 !py-1 text-xs" @click="runTest(row)">Проверить</button>
                        <button
                            v-if="row.adapter_key === 'vtb_bank'"
                            type="button"
                            :class="crmBtnSecondary"
                            class="!px-2 !py-1 text-xs disabled:opacity-60"
                            :disabled="syncBusy"
                            @click="runSync(row)"
                        >
                            {{ syncBusy ? 'Синхронизация…' : 'Синхронизировать' }}
                        </button>
                        <button
                            v-if="row.adapter_key === 'vtb_bank'"
                            type="button"
                            :class="crmBtnSecondary"
                            class="!px-2 !py-1 text-xs"
                            @click="copyGatewayToken(row)"
                        >
                            Токен шлюза
                        </button>
                        <button type="button" :class="crmBtnSecondary" class="!px-2 !py-1 text-xs" @click="toggleEnabled(row)">
                            {{ row.enabled ? 'Выключить' : 'Включить' }}
                        </button>
                        <button type="button" :class="crmBtnSecondary" class="!px-2 !py-1 text-xs text-rose-700 dark:text-rose-300" @click="removeConnector(row)">
                            Удалить
                        </button>
                    </div>
                </div>
            </div>
            <p v-if="lastTestMessage" class="text-sm text-zinc-600 dark:text-zinc-300">
                {{ lastTestMessage }}
                <Link
                    v-if="syncHref"
                    :href="syncHref"
                    class="ml-1 font-medium text-sky-700 underline dark:text-sky-300"
                >
                    Открыть сверку выписки
                </Link>
            </p>
        </section>

        <section :class="`${crmPanel} space-y-2 p-3`">
            <h2 class="text-sm font-semibold">Каталог</h2>
            <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                <article
                    v-for="item in catalog"
                    :key="item.key"
                    class="flex flex-col gap-1.5 rounded-lg border border-zinc-200 p-2.5 dark:border-zinc-700"
                >
                    <div class="flex items-start gap-2.5">
                        <IntegrationBrandMark :adapter-key="item.key" :label="item.label" />
                        <div class="min-w-0">
                            <div class="truncate text-sm font-medium leading-tight">{{ item.label }}</div>
                            <p class="mt-0.5 line-clamp-2 text-[11px] leading-snug text-zinc-500">{{ item.description }}</p>
                        </div>
                    </div>
                    <div class="truncate text-[11px] text-zinc-400">
                        {{ item.auth_model }} · {{ item.runtime_status }}
                        <template v-if="item.docs_open && item.docs_url">
                            ·
                            <a
                                :href="item.docs_url"
                                target="_blank"
                                rel="noopener"
                                class="underline"
                            >docs</a>
                        </template>
                    </div>
                    <button
                        v-if="can_manage"
                        type="button"
                        :class="crmBtnPrimary"
                        class="mt-auto !px-2 !py-1 text-xs"
                        @click="openAdd(item)"
                    >
                        Подключить
                    </button>
                    <div
                        v-else-if="!feature_enabled"
                        class="mt-auto inline-flex items-center gap-1 text-[11px] font-medium text-amber-700 dark:text-amber-300"
                    >
                        <Lock class="h-3 w-3" /> Enterprise
                    </div>
                </article>
            </div>
        </section>

        <div
            v-if="draft"
            class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 p-4 sm:items-center"
            @click.self="draft = null"
        >
            <form :class="`${crmPanel} w-full max-w-lg space-y-3 p-4`" @submit.prevent="submitAdd">
                <h3 class="text-base font-semibold">{{ draft.label }}</h3>
                <p class="text-xs text-zinc-500">{{ draft.description }}</p>

                <div v-if="draft.key === 'one_c_bp'" class="space-y-2">
                    <label class="text-sm font-medium">URL публикации OData</label>
                    <input v-model="form.endpoints.base_url" type="url" :class="crmFieldFluid" placeholder="https://…" required>
                    <label class="text-sm font-medium">Логин</label>
                    <input v-model="form.secrets.username" type="text" :class="crmFieldFluid" autocomplete="off">
                    <label class="text-sm font-medium">Пароль</label>
                    <input v-model="form.secrets.password" type="password" :class="crmFieldFluid" autocomplete="new-password">
                </div>

                <div v-else-if="draft.key === 'vtb_bank'" class="space-y-2 text-sm text-zinc-600 dark:text-zinc-300">
                    <p>Нужны CustId из ЛК ВТБ, логин/пароль ДБО и Windows-шлюз с КриптоПро. Токен шлюза выдастся после сохранения.</p>
                    <label class="text-sm font-medium text-zinc-900 dark:text-zinc-100">CustId организации</label>
                    <input v-model="form.endpoints.cust_id" type="text" :class="crmFieldFluid" required placeholder="из блока Идентификатор организации">
                    <label class="text-sm font-medium text-zinc-900 dark:text-zinc-100">Логин ДБО</label>
                    <input v-model="form.secrets.login" type="text" :class="crmFieldFluid" autocomplete="off" required>
                    <label class="text-sm font-medium text-zinc-900 dark:text-zinc-100">Пароль ДБО</label>
                    <input v-model="form.secrets.password" type="password" :class="crmFieldFluid" autocomplete="new-password" required>
                    <label class="flex items-center gap-2">
                        <input v-model="form.endpoints.onboarding.settlement_account_opened" type="checkbox">
                        Расчётный счёт открыт
                    </label>
                    <label class="flex items-center gap-2">
                        <input v-model="form.endpoints.onboarding.ibk_service_enabled" type="checkbox">
                        Сервис ИБК включён
                    </label>
                </div>

                <div v-else class="space-y-2">
                    <label class="text-sm font-medium">Токен / client secret</label>
                    <input v-model="form.secrets.token" type="password" :class="crmFieldFluid" autocomplete="new-password" placeholder="Bearer / JWT / ApiKey">
                    <label class="text-sm font-medium">Client ID (если нужен)</label>
                    <input v-model="form.secrets.client_id" type="text" :class="crmFieldFluid" autocomplete="off">
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" :class="crmBtnSecondary" @click="draft = null">Отмена</button>
                    <button type="submit" :class="crmBtnPrimary" :disabled="form.processing">Сохранить</button>
                </div>
            </form>
        </div>
    </div>
</template>

<script setup>
import { Lock } from 'lucide-vue-next';
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import CrmPageHeader from '@/Components/Crm/CrmPageHeader.vue';
import IntegrationBrandMark from '@/Components/Settings/IntegrationBrandMark.vue';
import CrmLayout from '@/Layouts/CrmLayout.vue';
import { crmBtnPrimary, crmBtnSecondary, crmFieldFluid, crmPanel } from '@/support/crmUi.js';

defineOptions({
    layout: (h, page) => h(CrmLayout, {
        activeKey: 'settings',
        activeSubKey: 'configuration',
        activeLeafKey: 'integrations',
    }, () => page),
});

const props = defineProps({
    feature_enabled: { type: Boolean, default: false },
    can_manage: { type: Boolean, default: false },
    catalog: { type: Array, default: () => [] },
    connectors: { type: Array, default: () => [] },
    upsell: { type: Object, default: () => ({ title: '', body: '' }) },
});

const draft = ref(null);
const lastTestMessage = ref('');
const syncBusy = ref(false);
const syncHref = ref('');
let syncTicket = 0;

const localListenUrl = 'http://127.0.0.1:17871/sync';
const listenHint = 'Синхронизация выполняется только на компьютере с сертификатом УНЭП. В папке шлюза выполните: php gateway.php listen';

const form = useForm({
    adapter_key: '',
    enabled: true,
    endpoints: { base_url: '', cust_id: '', onboarding: { settlement_account_opened: false, ibk_service_enabled: false } },
    mapping: {},
    secrets: { token: '', username: '', login: '', password: '', client_id: '', client_secret: '' },
});

function openAdd(item) {
    draft.value = item;
    form.adapter_key = item.key;
    form.endpoints = { base_url: '', cust_id: '', onboarding: { settlement_account_opened: false, ibk_service_enabled: false } };
    form.secrets = { token: '', username: '', login: '', password: '', client_id: '', client_secret: '' };
    form.clearErrors();
}

function submitAdd() {
    const payload = {
        adapter_key: form.adapter_key,
        enabled: true,
        endpoints: form.adapter_key === 'vtb_bank'
            ? {
                cust_id: form.endpoints.cust_id,
                onboarding: { ...form.endpoints.onboarding },
            }
            : (form.endpoints.base_url ? { base_url: form.endpoints.base_url } : {}),
        secrets: Object.fromEntries(
            Object.entries(form.secrets).filter(([, value]) => String(value || '').trim() !== ''),
        ),
    };

    form.transform(() => payload).post(route('settings.integrations.store'), {
        preserveScroll: true,
        onSuccess: () => {
            draft.value = null;
        },
    });
}

function toggleEnabled(row) {
    router.put(route('settings.integrations.update', row.id), { enabled: !row.enabled }, { preserveScroll: true });
}

function removeConnector(row) {
    if (!window.confirm(`Удалить коннектор «${row.label}»?`)) {
        return;
    }
    router.delete(route('settings.integrations.destroy', row.id), { preserveScroll: true });
}

function runTest(row) {
    lastTestMessage.value = 'Проверка…';
    router.post(route('settings.integrations.test', row.id), {}, {
        preserveScroll: true,
        onSuccess: (page) => {
            lastTestMessage.value = page.props.flash?.message || 'Готово';
        },
        onError: () => {
            lastTestMessage.value = 'Не удалось выполнить проверку';
        },
    });
}

function pluralLines(count) {
    const n10 = count % 10;
    const n100 = count % 100;
    if (n10 === 1 && n100 !== 11) {
        return 'строка';
    }
    if (n10 >= 2 && n10 <= 4 && (n100 < 12 || n100 > 14)) {
        return 'строки';
    }

    return 'строк';
}

function isoDate(date) {
    const z = (n) => String(n).padStart(2, '0');

    return `${date.getFullYear()}-${z(date.getMonth() + 1)}-${z(date.getDate())}`;
}

function showLocalSync(data) {
    const created = Number(data.lines_created) || 0;
    const skipped = Number(data.lines_skipped) || 0;
    syncHref.value = data.reconcile_path || '/finance?section=cashflow&cashflow_tab=reconcile';

    if (!data.ok) {
        lastTestMessage.value = data.error || 'Не удалось подписать запрос и отправить его в банк.';
        return;
    }

    if (created > 0) {
        const skippedNote = skipped > 0 ? ` Пропущено дублей: ${skipped}.` : '';
        lastTestMessage.value = `Готово: в управленческий учёт добавлено ${created} ${pluralLines(created)}.${skippedNote} Строки в разделе Финансы → Управленческий учёт → сверка выписки.`;
        router.visit(syncHref.value);
        return;
    }

    lastTestMessage.value = data.message
        || 'Запрос подписан и отправлен в банк. Новых строк для управленческого учёта нет.';
}

function runSync() {
    const ticket = ++syncTicket;
    syncBusy.value = true;
    syncHref.value = '';
    lastTestMessage.value = 'Подписываем запрос выписки на этом компьютере и отправляем его в ВТБ…';
    const today = new Date();
    const from = new Date(today);
    from.setDate(today.getDate() - 3);

    fetch(localListenUrl, {
        method: 'POST',
        mode: 'cors',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
        },
        body: JSON.stringify({
            date_from: isoDate(from),
            date_to: isoDate(today),
        }),
    }).then(async (response) => {
        if (ticket !== syncTicket) {
            return;
        }
        let data = {};
        try {
            data = await response.json();
        } catch {
            data = {};
        }
        if (!response.ok && !data.error) {
            data = { ok: false, error: `Локальная подпись ответила ошибкой HTTP ${response.status}.` };
        }
        showLocalSync(data);
    }).catch(() => {
        if (ticket !== syncTicket) {
            return;
        }
        lastTestMessage.value = listenHint;
    }).finally(() => {
        if (ticket === syncTicket) {
            syncBusy.value = false;
        }
    });
}

async function copyGatewayToken(row) {
    lastTestMessage.value = 'Загружаем токен…';
    try {
        const response = await fetch(route('settings.integrations.gateway-token', row.id), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        const data = await response.json();
        if (!response.ok || !data.gateway_token) {
            lastTestMessage.value = 'Токен недоступен';
            return;
        }
        await navigator.clipboard.writeText(data.gateway_token);
        lastTestMessage.value = 'Токен шлюза скопирован в буфер.';
    } catch {
        lastTestMessage.value = 'Не удалось скопировать токен.';
    }
}

function gatewaySeenLabel(row) {
    const seen = row.gateway?.last_seen_at;
    if (!seen) {
        return 'не был на связи';
    }
    try {
        return `был ${new Date(seen).toLocaleString('ru-RU')}`;
    } catch {
        return String(seen);
    }
}
</script>
