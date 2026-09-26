<script setup lang="ts">
import { Check, ChevronDown, Search } from '@lucide/vue';
import { computed, nextTick, onUnmounted, ref, useId, watch } from 'vue';
import { cn } from '@/lib/utils';

export type CustomSelectOption = {
    value: string;
    label: string;
};

const props = withDefaults(
    defineProps<{
        modelValue?: string;
        options: CustomSelectOption[];
        placeholder?: string;
        disabled?: boolean;
        id?: string;
        searchThreshold?: number;
        searchPlaceholder?: string;
        emptyText?: string;
        teleportTo?: boolean | string;
        class?: string;
    }>(),
    {
        modelValue: '',
        placeholder: 'Pilih opsi',
        disabled: false,
        searchThreshold: 10,
        searchPlaceholder: 'Cari…',
        emptyText: 'Pilihan tidak ditemukan.',
        teleportTo: true,
        class: '',
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

const generatedId = useId();
const listboxId = computed(() => `${props.id ?? generatedId}-options`);
const isOpen = ref(false);
const searchQuery = ref('');
const triggerRef = ref<HTMLButtonElement | null>(null);
const dropdownRef = ref<HTMLElement | null>(null);
const searchRef = ref<HTMLInputElement | null>(null);
const dropdownStyle = ref<Record<string, string>>({});

const selectedOption = computed(
    () =>
        props.options.find((option) => option.value === props.modelValue) ??
        null,
);
const showSearch = computed(
    () =>
        props.searchThreshold > 0 &&
        props.options.length >= props.searchThreshold,
);
const filteredOptions = computed(() => {
    const query = searchQuery.value.trim().toLocaleLowerCase('id');
    if (!query) return props.options;

    return props.options.filter((option) =>
        option.label.toLocaleLowerCase('id').includes(query),
    );
});

function updateDropdownPosition(): void {
    if (!triggerRef.value || !props.teleportTo) return;

    const rect = triggerRef.value.getBoundingClientRect();
    const viewportPadding = 8;
    const gap = 4;
    const dropdownHeight =
        dropdownRef.value?.getBoundingClientRect().height ?? 288;
    const spaceBelow = window.innerHeight - rect.bottom;
    const spaceAbove = rect.top;
    const width = Math.min(
        Math.max(rect.width, 220),
        window.innerWidth - viewportPadding * 2,
    );
    let left = Math.min(
        Math.max(rect.left, viewportPadding),
        window.innerWidth - width - viewportPadding,
    );
    let top =
        spaceBelow >= dropdownHeight + gap || spaceBelow >= spaceAbove
            ? rect.bottom + gap
            : rect.top - dropdownHeight - gap;
    top = Math.max(
        viewportPadding,
        Math.min(top, window.innerHeight - dropdownHeight - viewportPadding),
    );

    dropdownStyle.value = {
        position: 'fixed',
        top: `${top}px`,
        left: `${left}px`,
        width: `${width}px`,
    };
}

function open(): void {
    if (props.disabled || isOpen.value) return;
    searchQuery.value = '';
    isOpen.value = true;
    nextTick(() => {
        updateDropdownPosition();
        if (showSearch.value) searchRef.value?.focus();
    });
}

function close(): void {
    isOpen.value = false;
    searchQuery.value = '';
}

function toggle(): void {
    if (isOpen.value) close();
    else open();
}

function select(option: CustomSelectOption): void {
    emit('update:modelValue', option.value);
    close();
    nextTick(() => triggerRef.value?.focus());
}

function focusOption(direction: 'first' | 'last'): void {
    nextTick(() => {
        const options = dropdownRef.value?.querySelectorAll<HTMLButtonElement>(
            '[data-custom-select-option]',
        );
        const option =
            direction === 'first'
                ? options?.[0]
                : options?.[options.length - 1];
        option?.focus();
    });
}

function handleTriggerKeydown(event: KeyboardEvent): void {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        open();
        if (!showSearch.value) {
            focusOption(event.key === 'ArrowDown' ? 'first' : 'last');
        }
    }
    if (event.key === 'Escape') close();
}

function handleDropdownKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        event.preventDefault();
        close();
        nextTick(() => triggerRef.value?.focus());
        return;
    }
    if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;

    const options = Array.from(
        dropdownRef.value?.querySelectorAll<HTMLButtonElement>(
            '[data-custom-select-option]',
        ) ?? [],
    );
    if (!options.length) return;
    event.preventDefault();
    const current = options.indexOf(
        document.activeElement as HTMLButtonElement,
    );
    const next =
        event.key === 'ArrowDown'
            ? options[(current + 1 + options.length) % options.length]
            : options[(current - 1 + options.length) % options.length];
    next?.focus();
}

function handleClickOutside(event: MouseEvent): void {
    const target = event.target as Node;
    if (
        !triggerRef.value?.contains(target) &&
        !dropdownRef.value?.contains(target)
    ) {
        close();
    }
}

watch(isOpen, (openState) => {
    if (openState) {
        setTimeout(
            () => document.addEventListener('mousedown', handleClickOutside),
            0,
        );
        window.addEventListener('resize', updateDropdownPosition);
        window.addEventListener('scroll', updateDropdownPosition, true);
    } else {
        document.removeEventListener('mousedown', handleClickOutside);
        window.removeEventListener('resize', updateDropdownPosition);
        window.removeEventListener('scroll', updateDropdownPosition, true);
    }
});

watch([filteredOptions, searchQuery], () => {
    if (isOpen.value) nextTick(updateDropdownPosition);
});

onUnmounted(() => {
    document.removeEventListener('mousedown', handleClickOutside);
    window.removeEventListener('resize', updateDropdownPosition);
    window.removeEventListener('scroll', updateDropdownPosition, true);
});

defineExpose({ close, open });
</script>

<template>
    <div class="relative">
        <button
            :id="id"
            ref="triggerRef"
            type="button"
            role="combobox"
            :aria-controls="listboxId"
            :aria-expanded="isOpen"
            aria-haspopup="listbox"
            :disabled="disabled"
            :class="
                cn(
                    'border-input bg-white focus-visible:border-primary focus-visible:ring-primary/20 flex h-11 w-full cursor-pointer items-center justify-between gap-3 rounded-lg border px-4 py-2 text-left text-sm shadow-xs transition-all outline-none hover:border-emerald-300 hover:shadow-md focus-visible:shadow-lg focus-visible:ring-3 disabled:pointer-events-none disabled:opacity-50 dark:hover:border-emerald-800',
                    props.class,
                )
            "
            @click="toggle"
            @keydown="handleTriggerKeydown"
        >
            <span
                class="min-w-0 truncate"
                :class="
                    selectedOption ? 'text-foreground' : 'text-muted-foreground'
                "
                >{{ selectedOption?.label ?? placeholder }}</span
            >
            <ChevronDown
                class="text-muted-foreground size-4 shrink-0 transition-transform"
                :class="{ 'rotate-180': isOpen }"
            />
        </button>

        <Teleport
            v-if="teleportTo"
            :to="typeof teleportTo === 'string' ? teleportTo : 'body'"
        >
            <div
                v-if="isOpen"
                ref="dropdownRef"
                data-custom-select-dropdown
                class="bg-popover text-popover-foreground pointer-events-auto fixed z-[200] flex max-h-72 min-w-0 flex-col overflow-hidden rounded-lg border shadow-xl"
                :style="dropdownStyle"
                @mousedown.stop
                @pointerdown.stop
                @keydown="handleDropdownKeydown"
            >
                <div v-if="showSearch" class="border-b p-2">
                    <div class="relative">
                        <Search
                            class="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2"
                        />
                        <input
                            ref="searchRef"
                            v-model="searchQuery"
                            type="search"
                            :placeholder="searchPlaceholder"
                            class="border-input bg-background focus:border-primary focus:ring-primary/20 h-9 w-full rounded-md border pr-3 pl-9 text-sm outline-none focus:ring-2"
                        />
                    </div>
                </div>
                <div :id="listboxId" role="listbox" class="overflow-y-auto p-1">
                    <button
                        v-for="option in filteredOptions"
                        :key="option.value"
                        type="button"
                        role="option"
                        data-custom-select-option
                        :aria-selected="modelValue === option.value"
                        class="hover:bg-accent focus-visible:bg-accent flex w-full cursor-pointer items-center justify-between gap-3 rounded-md px-3 py-2.5 text-left text-sm outline-none"
                        :class="{
                            'bg-primary/10 text-primary font-medium':
                                modelValue === option.value,
                        }"
                        @click="select(option)"
                    >
                        <slot name="option" :option="option">
                            <span class="truncate">{{ option.label }}</span>
                        </slot>
                        <Check
                            v-if="modelValue === option.value"
                            class="size-4 shrink-0"
                        />
                    </button>
                    <p
                        v-if="!filteredOptions.length"
                        class="text-muted-foreground px-3 py-5 text-center text-sm"
                    >
                        {{ emptyText }}
                    </p>
                </div>
                <div v-if="$slots.footer" class="shrink-0 border-t p-1">
                    <slot name="footer" />
                </div>
            </div>
        </Teleport>

        <div
            v-else-if="isOpen"
            ref="dropdownRef"
            class="bg-popover text-popover-foreground absolute top-full left-0 z-50 mt-1 flex max-h-72 min-w-full flex-col overflow-hidden rounded-lg border shadow-xl"
            @mousedown.stop
            @keydown="handleDropdownKeydown"
        >
            <div v-if="showSearch" class="border-b p-2">
                <div class="relative">
                    <Search
                        class="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2"
                    />
                    <input
                        ref="searchRef"
                        v-model="searchQuery"
                        type="search"
                        :placeholder="searchPlaceholder"
                        class="border-input bg-background focus:border-primary focus:ring-primary/20 h-9 w-full rounded-md border pr-3 pl-9 text-sm outline-none focus:ring-2"
                    />
                </div>
            </div>
            <div :id="listboxId" role="listbox" class="overflow-y-auto p-1">
                <button
                    v-for="option in filteredOptions"
                    :key="option.value"
                    type="button"
                    role="option"
                    data-custom-select-option
                    :aria-selected="modelValue === option.value"
                    class="hover:bg-accent focus-visible:bg-accent flex w-full items-center justify-between gap-3 rounded-md px-3 py-2.5 text-left text-sm outline-none"
                    :class="{
                        'bg-primary/10 text-primary font-medium':
                            modelValue === option.value,
                    }"
                    @click="select(option)"
                >
                    <span class="truncate">{{ option.label }}</span>
                    <Check
                        v-if="modelValue === option.value"
                        class="size-4 shrink-0"
                    />
                </button>
                <p
                    v-if="!filteredOptions.length"
                    class="text-muted-foreground px-3 py-5 text-center text-sm"
                >
                    {{ emptyText }}
                </p>
            </div>
            <div v-if="$slots.footer" class="shrink-0 border-t p-1">
                <slot name="footer" />
            </div>
        </div>
    </div>
</template>
