<template>
    <div ref="root" class="relative">
        <input
            ref="input"
            v-model="query"
            type="text"
            :class="inputClass"
            :placeholder="placeholder"
            autocomplete="off"
            @focus="openList"
            @click="openList"
            @input="onInput"
            @keydown.escape="closeAndRestore"
        />
        <ul
            v-if="open && filteredOptions.length > 0"
            class="absolute z-30 mt-1 max-h-56 w-full overflow-y-auto border border-zinc-200 bg-white py-1 text-sm shadow-lg dark:border-zinc-700 dark:bg-zinc-950"
        >
            <li v-if="allowUnset">
                <button
                    type="button"
                    class="block w-full px-3 py-2 text-left text-zinc-500 hover:bg-zinc-50 dark:text-zinc-400 dark:hover:bg-zinc-900"
                    @mousedown.prevent="selectUnset"
                >
                    Не указана
                </button>
            </li>
            <li v-for="option in filteredOptions" :key="option.value">
                <button
                    type="button"
                    class="block w-full px-3 py-2 text-left hover:bg-zinc-50 dark:hover:bg-zinc-900"
                    @mousedown.prevent="selectOption(option)"
                >
                    {{ option.label }}
                </button>
            </li>
        </ul>
        <p
            v-else-if="open && query.trim() !== ''"
            class="absolute z-30 mt-1 w-full border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-500 shadow-lg dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-400"
        >
            Ничего не найдено
        </p>
    </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { crmFieldFluid } from '@/support/crmUi.js';

const props = defineProps({
    modelValue: {
        type: String,
        default: '',
    },
    options: {
        type: Array,
        default: () => [],
    },
    allowUnset: {
        type: Boolean,
        default: false,
    },
    placeholder: {
        type: String,
        default: 'Страна',
    },
    inputClass: {
        type: String,
        default: crmFieldFluid,
    },
});

const emit = defineEmits(['update:modelValue']);

const query = ref('');
const open = ref(false);
const root = ref(null);
const input = ref(null);

const selectedOption = computed(() =>
    props.options.find((option) => String(option.value) === String(props.modelValue ?? '')) ?? null,
);

const filteredOptions = computed(() => {
    const normalized = query.value.trim().toLowerCase();
    const selectedLabel = selectedOption.value?.label?.toLowerCase() ?? '';
    const list = props.options;

    if (normalized === '' || normalized === selectedLabel || normalized === 'не указана') {
        return list;
    }

    return list.filter((option) => {
        const label = String(option.label ?? '').toLowerCase();
        const code = String(option.value ?? '').toLowerCase();

        return label.includes(normalized) || code.includes(normalized);
    });
});

function displayValue() {
    if (selectedOption.value) {
        return selectedOption.value.label;
    }

    return props.allowUnset && !props.modelValue ? 'Не указана' : '';
}

function syncQueryFromModel() {
    query.value = displayValue();
}

function openList() {
    open.value = true;
    input.value?.select?.();
}

function onInput() {
    open.value = true;
}

function selectOption(option) {
    emit('update:modelValue', String(option.value));
    query.value = option.label;
    open.value = false;
}

function selectUnset() {
    emit('update:modelValue', '');
    query.value = 'Не указана';
    open.value = false;
}

function closeAndRestore() {
    open.value = false;
    syncQueryFromModel();
}

function commitTypedCountry() {
    const typed = query.value.trim().toLowerCase();

    if (typed === '' || typed === 'не указана') {
        if (props.allowUnset) {
            emit('update:modelValue', '');
        }
        syncQueryFromModel();
        return;
    }

    const exact = props.options.find((option) => String(option.label ?? '').toLowerCase() === typed
        || String(option.value ?? '').toLowerCase() === typed);

    if (exact) {
        selectOption(exact);
        return;
    }

    syncQueryFromModel();
}

function onDocumentClick(event) {
    if (!root.value?.contains(event.target)) {
        open.value = false;
        commitTypedCountry();
    }
}

watch(() => props.modelValue, () => {
    if (!open.value) {
        syncQueryFromModel();
    }
});

onMounted(() => {
    syncQueryFromModel();
    document.addEventListener('click', onDocumentClick);
});

onUnmounted(() => {
    document.removeEventListener('click', onDocumentClick);
});
</script>
