<script setup>
import { computed, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import Modal from '@/Components/Modal.vue';
import CrmModalHeader from '@/Components/Crm/CrmModalHeader.vue';

const props = defineProps({
    show: { type: Boolean, default: false },
});

const emit = defineEmits(['close', 'opened']);

const page = usePage();
const stepIndex = ref(0);
const saving = ref(false);

const authUser = computed(() => page.props.auth?.user ?? null);
const tenantFeatures = computed(() => page.props.tenant?.features ?? null);
const visibleAreas = computed(() => authUser.value?.role?.visibility_areas ?? []);
const isAdminUser = computed(
    () => Boolean(authUser.value?.role?.is_admin) || authUser.value?.role?.name === 'admin',
);

const hasLegacyAllSettingsAccess = computed(() => {
    const areas = visibleAreas.value;
    return areas.includes('settings')
        && !areas.includes('settings_system')
        && !areas.includes('settings_motivation');
});

const hasSettingsSystemAccess = computed(() => {
    const areas = visibleAreas.value;
    return isAdminUser.value || hasLegacyAllSettingsAccess.value || areas.includes('settings_system');
});

function tenantHasFeature(feature) {
    const features = tenantFeatures.value;
    if (!feature || !Array.isArray(features)) {
        return true;
    }
    return features.includes(feature);
}

function areaVisible(area) {
    if (isAdminUser.value) {
        return true;
    }
    return visibleAreas.value.includes(area);
}

const allSteps = [
    {
        id: 'menu',
        title: 'Меню слева',
        body: 'Слева — разделы кабинета. Для ежедневной работы достаточно Лиды, Заказы и Контрагенты; остальное откроется по мере нужды.',
        visible: () => true,
    },
    {
        id: 'leads-orders',
        title: 'Лиды и заказы',
        body: 'Заявку заводите в Лидах, сделку ведёте в Заказах. Не нужно обходить всё меню в первый день — начните с одной заявки.',
        visible: () => areaVisible('leads') || areaVisible('orders'),
    },
    {
        id: 'contractors',
        title: 'Контрагенты',
        body: 'Здесь база заказчиков и перевозчиков (и своё юрлицо из онбординга). Без карточки контрагента документы и оплаты привязать некуда.',
        visible: () => areaVisible('contractors'),
    },
    {
        id: 'team',
        title: 'Команда',
        body: 'Добавьте коллег в Настройки → Администрирование → Пользователи, роли — рядом в Роли. Сначала люди, потом тонкая настройка процессов.',
        visible: () => hasSettingsSystemAccess.value,
    },
    {
        id: 'templates',
        title: 'Шаблоны документов',
        body: 'Печатные DOCX и базовые условия — в Настройки → Конфигурация → Печатные формы. Загрузите формы и отметьте шаблон по умолчанию; справочник плейсхолдеров — на этой же странице.',
        visible: () => hasSettingsSystemAccess.value && tenantHasFeature('print'),
    },
    {
        id: 'sales-book',
        title: 'Инструкции',
        body: 'Регламенты и инструкции — в Помощник продавца → Книга продаж. Положите сюда «как у нас работают лиды и заказы».',
        visible: () => areaVisible('sales_assistant_book') && tenantHasFeature('sales_book'),
    },
    {
        id: 'command-bar',
        title: 'Спросить или найти',
        body: 'Внизу экрана — строка поиска/агента: можно спросить, где раздел или что написано в Книге продаж. Тур можно закрыть и открыть снова во Внешнем виде.',
        visible: () => true,
    },
    {
        id: 'favorites',
        title: 'Избранное',
        body: 'Часто нужные разделы закрепляйте ★ — они появятся в Избранном сверху меню. Удобно, когда меню длинное.',
        visible: () => true,
    },
];

const steps = computed(() => allSteps.filter((step) => step.visible()));

const currentStep = computed(() => steps.value[stepIndex.value] ?? steps.value[0] ?? null);
const totalSteps = computed(() => steps.value.length);
const isFirst = computed(() => stepIndex.value <= 0);
const isLast = computed(() => stepIndex.value >= totalSteps.value - 1);

watch(
    () => props.show,
    (visible) => {
        if (visible) {
            stepIndex.value = 0;
            emit('opened');
        }
    },
);

watch(totalSteps, (count) => {
    if (stepIndex.value > count - 1) {
        stepIndex.value = Math.max(0, count - 1);
    }
});

function patchTour(payload, { closeAfter = false } = {}) {
    if (saving.value) {
        return;
    }
    saving.value = true;
    router.patch(route('profile.crm-tour'), payload, {
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            saving.value = false;
            if (closeAfter) {
                emit('close');
            }
        },
    });
}

function dismissAndClose() {
    patchTour({ dismiss: true }, { closeAfter: true });
}

function next() {
    if (isLast.value) {
        dismissAndClose();
        return;
    }
    stepIndex.value += 1;
}

function prev() {
    if (!isFirst.value) {
        stepIndex.value -= 1;
    }
}

function onClose() {
    dismissAndClose();
}
</script>

<template>
    <Modal :show="show" max-width="md" @close="onClose">
        <section class="bg-white dark:bg-zinc-900">
            <CrmModalHeader
                eyebrow="Ознакомление"
                :title="currentStep?.title ?? 'Тур по кабинету'"
                close-label="Закрыть"
                @close="onClose"
            >
                Краткий обзор разделов Traklo — без лишней теории.
            </CrmModalHeader>

            <div class="space-y-4 px-5 py-5 sm:px-6">
                <p class="text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">
                    {{ currentStep?.body }}
                </p>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    Шаг {{ Math.min(stepIndex + 1, totalSteps) }} из {{ totalSteps }}
                </p>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-zinc-200 px-5 py-4 dark:border-zinc-800 sm:px-6">
                <button
                    type="button"
                    class="text-sm text-zinc-500 transition hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200"
                    :disabled="saving"
                    @click="dismissAndClose"
                >
                    Пропустить
                </button>
                <div class="flex gap-2">
                    <button
                        type="button"
                        class="crm-btn-neutral"
                        :disabled="isFirst || saving"
                        @click="prev"
                    >
                        Назад
                    </button>
                    <button
                        type="button"
                        class="crm-btn-create"
                        :disabled="saving || totalSteps === 0"
                        @click="next"
                    >
                        {{ isLast ? 'Готово' : 'Далее' }}
                    </button>
                </div>
            </div>
        </section>
    </Modal>
</template>
