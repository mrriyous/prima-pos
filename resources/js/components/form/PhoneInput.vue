<script setup lang="ts">
import { Label } from '@/components/ui/label';
import { usePage } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

export interface Country {
    name: string;
    code: string;
    emoji: string;
    image: string;
    slug: string;
    dialCodes: string | string[];
}

export interface PhoneData {
    phone_dial_code: string;
    phone_country: string;
    phone_number: string;
    phone_number_full: string;
}

const props = withDefaults(
    defineProps<{
        modelValue?: PhoneData | string;
        countries?: Country[];
        disabled?: boolean;
        placeholder?: string;
        id?: string;
        defaultCountryCode?: string;
        class?: string;
        labelClass?: string;
        /** When false, keep dropdown in the DOM tree (e.g. rare overflow cases). Default: teleport to body to avoid clipping. */
        teleportTo?: boolean | string;
    }>(),
    {
        modelValue: () => '',
        countries: () => [],
        disabled: false,
        placeholder: 'Phone number',
        id: 'phone_number',
        defaultCountryCode: 'ID',
        class: '',
        labelClass: '',
        teleportTo: true,
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: PhoneData | string];
}>();

// Get countries from props or Inertia
const page = usePage();
const countries = computed<Country[]>(() => {
    const c = props.countries?.length ? props.countries : (page.props.countries as Country[] | undefined);
    return Array.isArray(c) ? c : [];
});

// Get dial code from country
function getDialCode(country: Country): string {
    if (typeof country.dialCodes === 'string') {
        return country.dialCodes;
    }
    if (Array.isArray(country.dialCodes) && country.dialCodes.length > 0) {
        return country.dialCodes[0];
    }
    return '';
}

// State
const selectedCountry = ref<Country | null>(null);
const phoneNumber = ref('');
const searchQuery = ref('');
const isSearchFocused = ref(false);
const isDropdownOpen = ref(false);
const dropdownRef = ref<HTMLElement | null>(null);
const triggerRef = ref<HTMLElement | null>(null);
const isSelectingCountry = ref(false);

const dropdownStyle = ref<Record<string, string>>({
    top: '0px',
    left: '0px',
    width: '288px',
});

const useTeleport = computed(() => props.teleportTo !== false);

const teleportTarget = computed(() =>
    typeof props.teleportTo === 'string' && props.teleportTo ? props.teleportTo : 'body',
);

function updateDropdownPosition() {
    if (!useTeleport.value || !triggerRef.value) {
        return;
    }

    const rect = triggerRef.value.getBoundingClientRect();
    const mt = 4;
    const viewportPadding = 8;
    const minWidth = 288;

    const dropdownHeight = dropdownRef.value?.getBoundingClientRect().height ?? 280;

    const spaceBelow = window.innerHeight - rect.bottom;
    const spaceAbove = rect.top;

    let top: number;
    if (spaceBelow >= dropdownHeight + mt) {
        top = rect.bottom + mt;
    } else if (spaceAbove >= dropdownHeight + mt) {
        top = rect.top - dropdownHeight - mt;
    } else {
        top = spaceBelow >= spaceAbove ? rect.bottom + mt : rect.top - dropdownHeight - mt;
    }

    const width = Math.min(Math.max(rect.width, minWidth), window.innerWidth - viewportPadding * 2);

    let left = rect.left;
    if (left + width > window.innerWidth - viewportPadding) {
        left = window.innerWidth - width - viewportPadding;
    }
    if (left < viewportPadding) {
        left = viewportPadding;
    }

    top = Math.max(viewportPadding, Math.min(top, window.innerHeight - dropdownHeight - viewportPadding));

    dropdownStyle.value = {
        position: 'fixed',
        top: `${top}px`,
        left: `${left}px`,
        width: `${width}px`,
    };
}

// Initialize selected country
function initCountry() {
    if (countries.value.length === 0) return;

    // Try to find country by defaultCountryCode
    const country = countries.value.find((c) => c.code === props.defaultCountryCode);
    selectedCountry.value = country || countries.value[0];
}

// Parse modelValue to set internal state
function parseModelValue() {
    const value = props.modelValue;

    if (!value) {
        phoneNumber.value = '';
        return;
    }

    // If it's a PhoneData object, use it directly
    if (typeof value === 'object' && 'phone_number_full' in value) {
        const country = countries.value.find((c) => c.code === value.phone_country);
        if (country) {
            selectedCountry.value = country;
        }
        phoneNumber.value = value.phone_number || '';
        return;
    }

    // If it's a string, try to parse it
    if (typeof value === 'string') {
        const cleanValue = value.replace(/\D/g, '');
        if (!cleanValue) {
            phoneNumber.value = '';
            return;
        }

        // Try to find matching country by dial code
        for (const country of countries.value) {
            const dialCode = getDialCode(country).replace(/\D/g, '');
            if (cleanValue.startsWith(dialCode)) {
                selectedCountry.value = country;
                phoneNumber.value = cleanValue.slice(dialCode.length);
                return;
            }
        }

        // If no match, use default country
        if (!selectedCountry.value) {
            initCountry();
        }
        phoneNumber.value = cleanValue;
    }
}

// Emit updated value
function emitValue() {
    if (!selectedCountry.value || !phoneNumber.value.trim()) {
        emit('update:modelValue', '');
        return;
    }

    const dialCode = getDialCode(selectedCountry.value).replace(/\D/g, '');
    let nationalNumber = phoneNumber.value.replace(/\D/g, '');
    // Indonesia (+62): national numbers are shown with a leading 0 domestically; strip it for international storage.
    if (selectedCountry.value.code === 'ID' && nationalNumber.length > 1) {
        while (nationalNumber.length > 1 && nationalNumber.startsWith('0')) {
            nationalNumber = nationalNumber.slice(1);
        }
    }

    if (!nationalNumber) {
        emit('update:modelValue', '');
        return;
    }

    const data: PhoneData = {
        phone_dial_code: dialCode,
        phone_country: selectedCountry.value.code,
        phone_number: nationalNumber,
        phone_number_full: `${dialCode}${nationalNumber}`,
    };

    emit('update:modelValue', data);
}

// Filter countries for search
const filteredCountries = computed(() => {
    // Always filter if there's a search query, regardless of focus state
    if (!searchQuery.value.trim()) {
        return countries.value;
    }

    const query = searchQuery.value.toLowerCase().trim();
    return countries.value.filter((country) => {
        const name = country.name.toLowerCase();
        const code = country.code.toLowerCase();
        const dialCode = getDialCode(country).toLowerCase();

        return name.includes(query) || code.includes(query) || dialCode.includes(query);
    });
});

// Handle country selection
function selectCountry(country: Country, e?: Event) {
    if (e) {
        e.stopPropagation();
        e.preventDefault();
    }
    isSelectingCountry.value = true;

    // Set the country
    selectedCountry.value = country;
    searchQuery.value = '';
    isSearchFocused.value = false;
    isDropdownOpen.value = false;

    // Emit the value
    emitValue();

    // Reset flag after a short delay
    setTimeout(() => {
        isSelectingCountry.value = false;
    }, 100);
}

// Toggle dropdown
function toggleDropdown(e?: Event) {
    if (props.disabled) return;
    if (e) {
        e.stopPropagation();
        e.preventDefault();
    }
    isDropdownOpen.value = !isDropdownOpen.value;
    if (isDropdownOpen.value) {
        searchQuery.value = '';
        nextTick(() => {
            updateDropdownPosition();
            nextTick(() => updateDropdownPosition());
        });
    }
}

// Close dropdown
function closeDropdown() {
    isDropdownOpen.value = false;
    isSearchFocused.value = false;
    searchQuery.value = '';
}

function onCountrySearchBlur() {
    window.setTimeout(() => {
        if (!isSelectingCountry.value) {
            isSearchFocused.value = false;
        }
    }, 200);
}

// Handle click outside
function handleClickOutside(event: MouseEvent) {
    // Don't close if we're in the process of selecting a country
    if (isSelectingCountry.value) {
        return;
    }

    const target = event.target as Node;
    if (
        dropdownRef.value &&
        triggerRef.value &&
        !dropdownRef.value.contains(target) &&
        !triggerRef.value.contains(target)
    ) {
        closeDropdown();
    }
}

// Watch for dropdown open/close to handle click outside + keep teleported panel aligned
watch(isDropdownOpen, (isOpen) => {
    if (isOpen) {
        setTimeout(() => {
            document.addEventListener('mousedown', handleClickOutside);
        }, 100);
        if (useTeleport.value) {
            window.addEventListener('scroll', updateDropdownPosition, true);
            window.addEventListener('resize', updateDropdownPosition);
        }
    } else {
        document.removeEventListener('mousedown', handleClickOutside);
        window.removeEventListener('scroll', updateDropdownPosition, true);
        window.removeEventListener('resize', updateDropdownPosition);
    }
});

watch(
    () => [filteredCountries.value.length, searchQuery.value],
    () => {
        if (isDropdownOpen.value && useTeleport.value) {
            nextTick(() => updateDropdownPosition());
        }
    },
);

onUnmounted(() => {
    document.removeEventListener('mousedown', handleClickOutside);
    window.removeEventListener('scroll', updateDropdownPosition, true);
    window.removeEventListener('resize', updateDropdownPosition);
});

// Handle phone number input - only allow digits
function handlePhoneInput(e: Event) {
    const input = e.target as HTMLInputElement;
    // Filter out non-numeric characters
    const numericValue = input.value.replace(/\D/g, '');
    phoneNumber.value = numericValue;
    // Update the input element to reflect the filtered value
    input.value = numericValue;
    emitValue();
}

// Prevent non-numeric key presses
function handleKeyDown(e: KeyboardEvent) {
    // Allow: backspace, delete, tab, escape, enter, arrow keys
    const allowedKeys = [
        'Backspace',
        'Delete',
        'Tab',
        'Escape',
        'Enter',
        'ArrowLeft',
        'ArrowRight',
        'ArrowUp',
        'ArrowDown',
        'Home',
        'End',
    ];
    if (allowedKeys.includes(e.key)) {
        return;
    }

    // Allow Ctrl/Cmd + A, C, V, X (select all, copy, paste, cut)
    if ((e.ctrlKey || e.metaKey) && ['a', 'c', 'v', 'x'].includes(e.key.toLowerCase())) {
        return;
    }

    // Block non-numeric characters
    if (!/^\d$/.test(e.key)) {
        e.preventDefault();
    }
}

// Handle dial code change
watch(selectedCountry, () => {
    if (selectedCountry.value) {
        emitValue();
    }
});

// Initialize on mount
onMounted(() => {
    initCountry();
    parseModelValue();
});

// Watch for countries loading
watch(
    countries,
    () => {
        if (countries.value.length > 0 && !selectedCountry.value) {
            initCountry();
        }
        parseModelValue();
    },
    { immediate: true },
);

// Watch for external modelValue changes
watch(
    () => props.modelValue,
    () => {
        parseModelValue();
    },
);
</script>

<template>
    <div :class="[props.class || 'space-y-2']">
        <Label
            v-if="$slots.label"
            :for="id"
            class="text-sm font-medium text-gray-700 dark:text-gray-300"
            :class="props.labelClass"
        >
            <slot name="label" />
        </Label>

        <div
            class="relative flex h-11 rounded-lg border border-input bg-white transition-all focus-within:border-primary focus-within:ring-2 focus-within:ring-primary/30 hover:border-primary"
        >
            <!-- Dial Code Selector -->
            <button
                ref="triggerRef"
                type="button"
                :disabled="disabled"
                class="flex min-w-0 shrink-0 items-center gap-1.5 rounded-l-lg border-r border-gray-200 bg-transparent px-3 py-2.5 text-sm text-gray-700 transition-all hover:bg-gray-100/50 focus:ring-0 focus:outline-none disabled:cursor-not-allowed disabled:opacity-50 dark:border-neutral-700 dark:text-gray-300 dark:hover:bg-neutral-700/50"
                @click="toggleDropdown"
            >
                <img
                    v-if="selectedCountry?.image"
                    :src="selectedCountry.image"
                    :alt="selectedCountry.name"
                    class="h-4 w-5 shrink-0 rounded-[2px] object-cover"
                />
                <span class="font-medium tabular-nums">
                    {{ selectedCountry ? getDialCode(selectedCountry) : '+1' }}
                </span>
                <ChevronDown
                    class="h-4 w-4 shrink-0 text-gray-500 transition-transform dark:text-gray-400"
                    :class="{ 'rotate-180': isDropdownOpen }"
                />
            </button>

            <!-- Dropdown: teleported so overflow-hidden parents (e.g. booking steps) cannot clip it -->
            <Teleport v-if="useTeleport" :to="teleportTarget">
                <div
                    v-if="isDropdownOpen"
                    ref="dropdownRef"
                    data-phone-input-country-dropdown
                    class="pointer-events-auto z-9999 flex max-h-[280px] flex-col overflow-hidden rounded-md border border-gray-200 bg-white shadow-lg dark:border-neutral-700 dark:bg-neutral-800"
                    :style="dropdownStyle"
                    @mousedown.stop
                >
                    <div
                        class="sticky top-0 z-10 border-b border-gray-100 bg-white p-2 dark:border-neutral-700 dark:bg-neutral-800"
                    >
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Cari negara atau kode…"
                            class="h-9 w-full rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-900 placeholder:text-gray-400 focus:border-primary focus:ring-2 focus:ring-primary/30 focus:outline-none dark:border-neutral-600 dark:bg-neutral-700 dark:text-gray-100 dark:placeholder:text-gray-500"
                            @click.stop
                            @focus="isSearchFocused = true"
                            @blur="onCountrySearchBlur"
                        />
                    </div>
                    <div class="max-h-[220px] overflow-y-auto py-1" @mousedown.stop>
                        <button
                            v-for="country in filteredCountries"
                            :key="country.code"
                            type="button"
                            class="flex w-full cursor-pointer items-center gap-3 px-3 py-2.5 transition-colors hover:bg-gray-100 focus:bg-gray-100 focus:outline-none dark:hover:bg-neutral-700 dark:focus:bg-neutral-700"
                            @mousedown.stop
                            @click.stop="selectCountry(country, $event)"
                        >
                            <img
                                v-if="country.image"
                                :src="country.image"
                                :alt="country.name"
                                class="h-4 w-5 shrink-0 rounded-[2px] object-cover"
                            />
                            <span class="flex-1 truncate text-left text-sm text-gray-700 dark:text-gray-300">
                                {{ country.name }}
                            </span>
                            <span class="shrink-0 text-sm text-gray-500 tabular-nums dark:text-gray-400">
                                {{ getDialCode(country) }}
                            </span>
                        </button>
                        <p
                            v-if="filteredCountries.length === 0"
                            class="px-3 py-4 text-center text-sm text-gray-500 dark:text-gray-400"
                        >
                            Negara tidak ditemukan
                        </p>
                    </div>
                </div>
            </Teleport>
            <div
                v-else-if="isDropdownOpen"
                ref="dropdownRef"
                class="absolute top-full left-0 z-50 mt-1 flex max-h-[280px] w-72 flex-col overflow-hidden rounded-md border border-gray-200 bg-white shadow-lg dark:border-neutral-700 dark:bg-neutral-800"
                @mousedown.stop
            >
                <div
                    class="sticky top-0 z-10 border-b border-gray-100 bg-white p-2 dark:border-neutral-700 dark:bg-neutral-800"
                >
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari negara atau kode…"
                        class="h-9 w-full rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-900 placeholder:text-gray-400 focus:border-primary focus:ring-2 focus:ring-primary/30 focus:outline-none dark:border-neutral-600 dark:bg-neutral-700 dark:text-gray-100 dark:placeholder:text-gray-500"
                        @click.stop
                        @focus="isSearchFocused = true"
                        @blur="onCountrySearchBlur"
                    />
                </div>
                <div class="max-h-[220px] overflow-y-auto py-1" @mousedown.stop>
                    <button
                        v-for="country in filteredCountries"
                        :key="country.code"
                        type="button"
                        class="flex w-full cursor-pointer items-center gap-3 px-3 py-2.5 transition-colors hover:bg-gray-100 focus:bg-gray-100 focus:outline-none dark:hover:bg-neutral-700 dark:focus:bg-neutral-700"
                        @mousedown.stop
                        @click.stop="selectCountry(country, $event)"
                    >
                        <img
                            v-if="country.image"
                            :src="country.image"
                            :alt="country.name"
                            class="h-4 w-5 shrink-0 rounded-[2px] object-cover"
                        />
                        <span class="flex-1 truncate text-left text-sm text-gray-700 dark:text-gray-300">
                            {{ country.name }}
                        </span>
                        <span class="shrink-0 text-sm text-gray-500 tabular-nums dark:text-gray-400">
                            {{ getDialCode(country) }}
                        </span>
                    </button>
                    <p
                        v-if="filteredCountries.length === 0"
                        class="px-3 py-4 text-center text-sm text-gray-500 dark:text-gray-400"
                    >
                        Negara tidak ditemukan
                    </p>
                </div>
            </div>

            <!-- Phone Number Input -->
            <input
                :id="id"
                :value="phoneNumber"
                type="tel"
                inputmode="numeric"
                :placeholder="placeholder"
                :disabled="disabled"
                autocomplete="tel-national"
                class="h-11 min-w-0 flex-1 rounded-none border-0 bg-transparent px-4 py-3 text-sm text-gray-900 shadow-none transition-all outline-none placeholder:text-gray-400 focus-visible:ring-0 focus-visible:ring-offset-0 disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 dark:text-gray-100 dark:placeholder:text-gray-500"
                @keydown="handleKeyDown"
                @input="handlePhoneInput"
            />
        </div>

        <slot name="error" />
    </div>
</template>
