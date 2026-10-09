<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { CalendarClock, ChevronDown, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/form/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { CurrencyInput } from '@/components/ui/currency-input';
import { DatePicker } from '@/components/ui/date-picker';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type {
    ProductLocationPrice,
    ProductPriceHistory,
    ProductUnitRow,
} from '@/types';

const props = defineProps<{
    productId: number;
    unit: ProductUnitRow | null;
    price?: ProductPriceHistory | null;
}>();

const open = defineModel<boolean>('open', { default: false });

const form = useForm({
    scope: 'standard' as 'standard' | 'locations',
    location_ids: [] as number[],
    amount: null as number | null,
    amount_wholesale: null as number | null,
    starts_date: '',
    starts_time: '',
    ends_date: '',
    ends_time: '',
    reason: '',
});

const locations = computed(() => props.unit?.location_prices ?? []);
const editing = computed(
    () => props.price !== null && props.price !== undefined,
);
const allLocationsSelected = computed(() => form.scope === 'standard');
const locationMenuOpen = ref(false);
const locationSearch = ref('');
const filteredLocations = computed(() => {
    const query = locationSearch.value.trim().toLocaleLowerCase('id');
    if (!query) return locations.value;

    return locations.value.filter((location) =>
        `${location.location_name} ${location.location_code}`
            .toLocaleLowerCase('id')
            .includes(query),
    );
});
const locationSelectionLabel = computed(() => {
    if (allLocationsSelected.value) return 'Semua Lokasi';
    const selected = locations.value.filter((location) =>
        form.location_ids.includes(location.location_id),
    );
    if (selected.length === 0) return 'Pilih satu atau beberapa lokasi';
    if (selected.length <= 2)
        return selected.map((location) => location.location_name).join(', ');

    return `${selected.length} lokasi dipilih`;
});

watch(
    [() => open.value, () => props.unit?.id, () => props.price?.id],
    ([isOpen]) => {
        if (!isOpen || !props.unit) return;
        const price = props.price;
        locationMenuOpen.value = false;
        locationSearch.value = '';
        form.clearErrors();
        form.defaults({
            scope: price?.location_id === null ? 'standard' : 'locations',
            location_ids:
                price?.location_id === null || price?.location_id === undefined
                    ? []
                    : [price.location_id],
            amount: price?.amount ?? props.unit.price,
            amount_wholesale:
                price?.amount_wholesale ?? props.unit.price_wholesale,
            starts_date: price?.starts_date ?? '',
            starts_time: price?.starts_time ?? '',
            ends_date: price?.ends_date ?? '',
            ends_time: price?.ends_time ?? '',
            reason: price?.reason ?? '',
        });
        form.reset();
    },
);

watch(
    () => form.starts_date,
    (date) => {
        if (date && !form.starts_time) form.starts_time = '00:00';
        if (!date) form.starts_time = '';
    },
);

watch(
    () => form.ends_date,
    (date) => {
        if (date && !form.ends_time) form.ends_time = '23:59';
        if (!date) form.ends_time = '';
    },
);

function toggleAllLocations(checked: boolean | 'indeterminate'): void {
    form.scope = checked === true ? 'standard' : 'locations';
    form.location_ids = [];
}

function toggleLocation(
    location: ProductLocationPrice,
    checked: boolean | 'indeterminate',
): void {
    if (checked !== true) {
        form.location_ids = form.location_ids.filter(
            (id) => id !== location.location_id,
        );
        return;
    }
    form.scope = 'locations';
    form.location_ids = editing.value
        ? [location.location_id]
        : [...new Set([...form.location_ids, location.location_id])];
}

function submit(): void {
    if (!props.unit) return;
    const options = {
        preserveScroll: true,
        preserveState: true,
        only: ['product', 'units', 'barcodes'],
        onSuccess: () => {
            open.value = false;
        },
    };
    if (props.price) {
        form.put(
            `/products/${props.productId}/units/${props.unit.id}/prices/${props.price.id}`,
            options,
        );
        return;
    }

    form.post(
        `/products/${props.productId}/units/${props.unit.id}/prices`,
        options,
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="max-h-[92vh] w-full max-w-[calc(100%-2rem)] gap-0 overflow-y-auto p-0 sm:max-w-2xl"
        >
            <DialogHeader class="border-b px-5 py-4 text-left sm:px-6">
                <DialogTitle
                    >{{ editing ? 'Edit harga' : 'Harga' }}
                    {{ unit?.name }}</DialogTitle
                >
                <DialogDescription>
                    {{
                        editing
                            ? 'Ubah harga dan periode berlakunya.'
                            : 'Pilih lokasi, harga, dan periode berlakunya.'
                    }}
                </DialogDescription>
            </DialogHeader>

            <form
                v-if="unit"
                class="app-form-stack p-5 sm:p-6"
                @submit.prevent="submit"
            >
                <div class="app-form-field">
                    <Label required>Lokasi</Label>
                    <DropdownMenu v-model:open="locationMenuOpen">
                        <DropdownMenuTrigger as-child>
                            <Button
                                type="button"
                                variant="outline"
                                class="h-11 w-full justify-between px-4 font-normal"
                            >
                                <span class="truncate">{{
                                    locationSelectionLabel
                                }}</span>
                                <ChevronDown
                                    class="text-muted-foreground size-4 shrink-0"
                                />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            align="start"
                            class="w-(--reka-dropdown-menu-trigger-width) max-w-[calc(100vw-2rem)] overflow-hidden p-0"
                        >
                            <div class="border-b p-2" @keydown.stop>
                                <div class="relative">
                                    <Search
                                        class="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2"
                                    />
                                    <Input
                                        v-model="locationSearch"
                                        class="h-9 pl-9"
                                        placeholder="Cari lokasi…"
                                        autocomplete="off"
                                    />
                                </div>
                            </div>

                            <DropdownMenuItem
                                class="cursor-pointer gap-3 rounded-none px-3 py-2.5"
                                @select.prevent="
                                    toggleAllLocations(!allLocationsSelected)
                                "
                            >
                                <Checkbox
                                    :model-value="allLocationsSelected"
                                    tabindex="-1"
                                    class="pointer-events-none"
                                />
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm font-medium"
                                        >Semua lokasi</span
                                    >
                                    <span
                                        class="text-muted-foreground block text-xs"
                                        >Termasuk lokasi baru</span
                                    >
                                </span>
                            </DropdownMenuItem>

                            <DropdownMenuSeparator class="m-0" />

                            <div class="max-h-56 overflow-y-auto p-1">
                                <DropdownMenuItem
                                    v-for="location in filteredLocations"
                                    :key="location.location_id"
                                    class="cursor-pointer gap-3 py-2.5"
                                    @select.prevent="
                                        toggleLocation(
                                            location,
                                            !form.location_ids.includes(
                                                location.location_id,
                                            ),
                                        )
                                    "
                                >
                                    <Checkbox
                                        :model-value="
                                            form.location_ids.includes(
                                                location.location_id,
                                            )
                                        "
                                        tabindex="-1"
                                        class="pointer-events-none"
                                    />
                                    <span class="min-w-0 flex-1">
                                        <span
                                            class="block truncate text-sm font-medium"
                                            >{{ location.location_name }}</span
                                        >
                                        <span
                                            class="text-muted-foreground block truncate text-xs"
                                        >
                                            {{ location.location_code }} ·
                                            {{ location.amount_label }}
                                        </span>
                                    </span>
                                </DropdownMenuItem>
                                <p
                                    v-if="filteredLocations.length === 0"
                                    class="text-muted-foreground px-3 py-6 text-center text-sm"
                                >
                                    Lokasi tidak ditemukan.
                                </p>
                            </div>

                            <div
                                class="text-muted-foreground flex items-center justify-between gap-3 border-t px-3 py-2 text-xs"
                            >
                                <span>{{ locationSelectionLabel }}</span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    @click="locationMenuOpen = false"
                                >
                                    Selesai
                                </Button>
                            </div>
                        </DropdownMenuContent>
                    </DropdownMenu>
                    <InputError :message="form.errors.scope" />
                    <InputError :message="form.errors.location_ids" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="app-form-field">
                        <Label for="new-price" required>Harga Jual</Label>
                        <CurrencyInput id="new-price" v-model="form.amount" />
                        <InputError :message="form.errors.amount" />
                    </div>
                    <div class="app-form-field">
                        <Label for="new-wholesale-price" required
                            >Harga Grosir</Label
                        >
                        <CurrencyInput
                            id="new-wholesale-price"
                            v-model="form.amount_wholesale"
                        />
                        <InputError :message="form.errors.amount_wholesale" />
                    </div>
                </div>

                <div class="app-form-field">
                    <Label>Periode harga</Label>
                    <div class="grid gap-3">
                        <div class="rounded-lg border p-3">
                            <div class="mb-3 flex items-center gap-2">
                                <CalendarClock
                                    class="text-muted-foreground size-4"
                                />
                                <span class="text-sm font-medium"
                                    >Tanggal Mulai</span
                                >
                            </div>
                            <div
                                class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_8rem]"
                            >
                                <DatePicker
                                    v-model="form.starts_date"
                                    placeholder="Tanggal mulai"
                                    :min-date="new Date()"
                                    :teleport-to="false"
                                />
                                <Input
                                    v-model="form.starts_time"
                                    type="time"
                                    aria-label="Jam mulai"
                                />
                            </div>
                            <InputError :message="form.errors.starts_date" />
                            <InputError :message="form.errors.starts_time" />
                        </div>
                        <div class="rounded-lg border p-3">
                            <div class="mb-3 flex items-center gap-2">
                                <CalendarClock
                                    class="text-muted-foreground size-4"
                                />
                                <span class="text-sm font-medium"
                                    >Tanggal Berakhir</span
                                >
                            </div>
                            <div
                                class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_8rem]"
                            >
                                <DatePicker
                                    v-model="form.ends_date"
                                    placeholder="Tanggal berakhir"
                                    :min-date="new Date()"
                                    :teleport-to="false"
                                />
                                <Input
                                    v-model="form.ends_time"
                                    type="time"
                                    aria-label="Jam berakhir"
                                />
                            </div>
                            <InputError :message="form.errors.ends_date" />
                            <InputError :message="form.errors.ends_time" />
                        </div>
                    </div>
                    <p class="text-muted-foreground text-xs leading-5">
                        Isi Periode Harga. Jika semua dikosongkan, harga berlaku
                        sekarang tanpa batas waktu.
                    </p>
                </div>

                <div class="app-form-field">
                    <Label for="price-reason">Alasan perubahan</Label>
                    <Input
                        id="price-reason"
                        v-model="form.reason"
                        placeholder="Opsional"
                    />
                    <InputError :message="form.errors.reason" />
                </div>

                <div
                    class="flex flex-col-reverse gap-2 border-t pt-5 sm:flex-row sm:justify-end"
                >
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                    >
                        Batal
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        {{ editing ? 'Simpan perubahan' : 'Simpan harga' }}
                    </Button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
