<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId } from 'vue';
import { Check, ChevronDown, Search } from '@lucide/vue';

type Option = { value: string | number; label: string; description?: string };
const props = withDefaults(defineProps<{
    modelValue: string | number | null;
    options: Option[];
    label: string;
    placeholder?: string;
    searchable?: boolean;
    searchPlaceholder?: string;
    emptyMessage?: string;
    disabled?: boolean;
}>(), {
    placeholder: 'Choose an option',
    searchable: false,
    searchPlaceholder: 'Type to search…',
    emptyMessage: 'No matching options',
    disabled: false,
});
const emit = defineEmits<{ 'update:modelValue': [value: string | number] }>();
const root = ref<HTMLElement | null>(null);
const searchInput = ref<HTMLInputElement | null>(null);
const isOpen = ref(false);
const search = ref('');
const listId = useId();
const selected = computed(() => props.options.find((option) => String(option.value) === String(props.modelValue)));
const filteredOptions = computed(() => {
    const query = search.value.trim().toLocaleLowerCase();
    if (!query) return props.options;
    return props.options.filter((option) => (option.label + ' ' + (option.description ?? '')).toLocaleLowerCase().includes(query));
});

function close() {
    isOpen.value = false;
    search.value = '';
}
async function toggle() {
    if (props.disabled) return;
    isOpen.value = !isOpen.value;
    if (isOpen.value && props.searchable) {
        await nextTick();
        searchInput.value?.focus();
    } else if (!isOpen.value) {
        search.value = '';
    }
}
function choose(option: Option) {
    emit('update:modelValue', option.value);
    close();
}
function onDocumentPointerDown(event: PointerEvent) {
    if (root.value && event.target instanceof Node && !root.value.contains(event.target)) close();
}
function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape') close();
    if (event.key === 'ArrowDown' && !isOpen.value) {
        event.preventDefault();
        void toggle();
    }
}
function focusFirstOption() {
    root.value?.querySelector<HTMLButtonElement>('[role="option"]')?.focus();
}
onMounted(() => document.addEventListener('pointerdown', onDocumentPointerDown));
onBeforeUnmount(() => document.removeEventListener('pointerdown', onDocumentPointerDown));
</script>

<template>
    <div ref="root" class="relative w-full" @keydown="onKeydown">
        <button
            type="button"
            :disabled="disabled"
            :aria-label="label"
            :aria-haspopup="'listbox'"
            :aria-expanded="isOpen"
            :aria-controls="listId"
            class="flex h-11 w-full items-center justify-between gap-3 rounded-xl border border-[#d5e0e8] bg-white px-3.5 text-left text-sm font-medium text-[#25445d] shadow-[0_1px_2px_rgba(23,50,77,0.03)] outline-none transition hover:border-[#b8ccd8] focus:border-[#168f82] focus:ring-2 focus:ring-[#168f82]/10 disabled:cursor-not-allowed disabled:opacity-60"
            @click="toggle"
        >
            <span class="min-w-0 truncate" :class="selected ? 'text-[#17324d]' : 'text-[#91a1ad]'">{{ selected?.label ?? placeholder }}</span>
            <ChevronDown class="size-4 shrink-0 text-[#708496] transition-transform" :class="isOpen ? 'rotate-180 text-[#168f82]' : ''" />
        </button>
        <div v-if="isOpen" class="absolute left-0 top-[calc(100%+7px)] z-[110] w-full min-w-[220px] overflow-hidden rounded-2xl border border-[#dce6ed] bg-white p-1.5 shadow-[0_18px_48px_rgba(23,50,77,0.18)] ring-1 ring-black/[0.03]">
            <div v-if="searchable" class="relative border-b border-[#edf1f4] p-1 pb-2">
                <Search class="absolute left-3.5 top-[17px] size-4 text-[#91a1ad]" />
                <input
                    :id="listId + '-search'"
                    ref="searchInput"
                    v-model="search"
                    type="search"
                    :placeholder="searchPlaceholder"
                    :aria-label="'Search ' + label.toLowerCase()"
                    class="h-10 w-full rounded-xl border border-[#e2eaf0] bg-[#f8fafb] pl-9 pr-3 text-sm text-[#25445d] outline-none placeholder:text-[#9aa8b3] focus:border-[#9ed7cd] focus:bg-white"
                    @keydown.esc.stop.prevent="close"
                    @keydown.down.prevent="focusFirstOption"
                >
            </div>
            <div :id="listId" role="listbox" :aria-label="label" class="max-h-64 overflow-y-auto py-1">
                <button
                    v-for="option in filteredOptions"
                    :key="String(option.value)"
                    type="button"
                    role="option"
                    :aria-selected="String(option.value) === String(modelValue)"
                    class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left transition hover:bg-[#f3f8f7] focus:bg-[#f3f8f7] focus:outline-none"
                    :class="String(option.value) === String(modelValue) ? 'bg-[#edf8f5]' : ''"
                    @click="choose(option)"
                >
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-semibold" :class="String(option.value) === String(modelValue) ? 'text-[#11796f]' : 'text-[#365168]'">{{ option.label }}</span>
                        <span v-if="option.description" class="mt-0.5 block truncate text-[11px] text-[#8293a0]">{{ option.description }}</span>
                    </span>
                    <Check v-if="String(option.value) === String(modelValue)" class="size-4 shrink-0 text-[#168f82]" />
                </button>
                <p v-if="!filteredOptions.length" class="px-3 py-5 text-center text-xs text-[#8293a0]">{{ emptyMessage }}</p>
            </div>
        </div>
    </div>
</template>
