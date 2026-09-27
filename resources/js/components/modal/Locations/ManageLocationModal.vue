<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Clock, Info, LayoutList, Plus, Settings, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import InputError from '@/components/form/InputError.vue';
import PhoneInput, { type Country, type PhoneData } from '@/components/form/PhoneInput.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { browserStoreTimezone } from '@/lib/browserTimezone';

type TimeSegment = {
    start: string;
    end: string;
};

type OpeningHour = {
    day: number;
    is_open: boolean;
    segments: TimeSegment[];
};

export type LocationFormValue = {
    id: number;
    name: string;
    code: string;
    address: string | null;
    city: string | null;
    zip_code: string | null;
    country: string | null;
    phone: string | null;
    email: string | null;
    timezone: string;
    opening_hours: OpeningHour[];
    is_active: boolean;
};

const props = defineProps<{
    open: boolean;
    location: LocationFormValue | null;
    timezones: { value: string; label: string }[];
    countries: { value: string; label: string }[];
    phoneCountries: Country[];
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const dayNames = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
const MAX_TIME_MIN = 23 * 60 + 55;
const MIN_SEGMENT_GAP_MINUTES = 5;
const MAX_SEGMENTS_PER_DAY = 2;

const TIME_OPTIONS = (() => {
    const options: { value: string; label: string }[] = [];
    for (let hour = 0; hour < 24; hour++) {
        for (let minute = 0; minute < 60; minute += 5) {
            const value = `${String(hour).padStart(2, '0')}:${String(minute).padStart(2, '0')}`;
            options.push({ value, label: value });
        }
    }
    return options;
})();

function timeToMin(value: string): number {
    const [hour, minute] = value.split(':').map((part) => parseInt(part, 10) || 0);
    return hour * 60 + minute;
}

function minToTime(minutes: number): string {
    const clamped = Math.max(0, Math.min(MAX_TIME_MIN, minutes));
    return `${String(Math.floor(clamped / 60)).padStart(2, '0')}:${String(clamped % 60).padStart(2, '0')}`;
}

function normalizeTimeForSelect(value: string): string {
    const [hour = '8', minute = '0'] = (value || '08:00').split(':');
    const snapped = Math.min(55, Math.max(0, Math.round((Number(minute) || 0) / 5) * 5));
    return `${String(Math.min(23, Math.max(0, Number(hour) || 0))).padStart(2, '0')}:${String(snapped).padStart(2, '0')}`;
}

function getFreeBlocks(others: TimeSegment[]): { start: number; end: number }[] {
    if (others.length === 0) return [{ start: 0, end: MAX_TIME_MIN }];
    const sorted = others
        .map((segment) => ({ start: timeToMin(segment.start), end: timeToMin(segment.end) }))
        .sort((left, right) => left.start - right.start);
    const blocks: { start: number; end: number }[] = [];
    let cursor = 0;
    for (const segment of sorted) {
        const upper = segment.start - MIN_SEGMENT_GAP_MINUTES;
        if (upper > cursor) blocks.push({ start: cursor, end: upper });
        cursor = Math.max(cursor, segment.end + MIN_SEGMENT_GAP_MINUTES);
    }
    if (MAX_TIME_MIN > cursor) blocks.push({ start: cursor, end: MAX_TIME_MIN });
    return blocks;
}

function blockContaining(
    blocks: { start: number; end: number }[],
    minute: number,
): { start: number; end: number } | null {
    return blocks.find((block) => minute >= block.start && minute <= block.end) ?? null;
}

function previousSegments(day: OpeningHour, excludeIndex: number): TimeSegment[] {
    return day.segments.filter((_, index) => index < excludeIndex);
}

function otherSegments(day: OpeningHour, excludeIndex: number): TimeSegment[] {
    return day.segments.filter((_, index) => index !== excludeIndex);
}

function nextSegments(day: OpeningHour, excludeIndex: number): TimeSegment[] {
    return day.segments.filter((_, index) => index > excludeIndex);
}

function getSegmentStartOptions(_segmentEnd: string, earlier: TimeSegment[]): { value: string; label: string }[] {
    const lastEnd = earlier.length > 0 ? timeToMin(earlier[earlier.length - 1].end) : 0;
    const minStart = lastEnd === 0 ? 0 : lastEnd + MIN_SEGMENT_GAP_MINUTES;
    const maxStart = MAX_TIME_MIN - MIN_SEGMENT_GAP_MINUTES;
    return TIME_OPTIONS.filter((option) => {
        const minute = timeToMin(option.value);
        return minute >= minStart && minute <= maxStart;
    });
}

function getSegmentEndOptions(segmentStart: string, earlier: TimeSegment[]): { value: string; label: string }[] {
    const blocks = getFreeBlocks(earlier);
    const startMin = timeToMin(normalizeTimeForSelect(segmentStart));
    const block = blockContaining(blocks, startMin);
    if (!block) return [];
    return TIME_OPTIONS.filter((option) => {
        const minute = timeToMin(option.value);
        return minute > startMin && minute <= block.end;
    });
}

function canAddSegment(day: OpeningHour): boolean {
    if (day.segments.length >= MAX_SEGMENTS_PER_DAY) return false;
    if (day.segments.length === 0) return true;
    const sorted = [...day.segments].sort((left, right) => timeToMin(left.start) - timeToMin(right.start));
    const lastEnd = timeToMin(sorted[sorted.length - 1].end);
    return lastEnd + MIN_SEGMENT_GAP_MINUTES + MIN_SEGMENT_GAP_MINUTES <= MAX_TIME_MIN;
}

function segmentsOverlapOrTooClose(segments: TimeSegment[]): boolean {
    if (segments.length < 2) return false;
    const sorted = segments
        .map((segment) => ({ start: timeToMin(segment.start), end: timeToMin(segment.end) }))
        .sort((left, right) => left.start - right.start);
    for (let index = 1; index < sorted.length; index++) {
        if (sorted[index].start - sorted[index - 1].end < MIN_SEGMENT_GAP_MINUTES) return true;
    }
    return false;
}

function dayValidationMessage(day: OpeningHour): string {
    if (!day.is_open) return '';
    if (day.segments.length === 0) {
        return 'Isi minimal satu rentang jam, atau tandai hari ini tutup.';
    }
    for (const segment of day.segments) {
        if (!segment.start || !segment.end) return 'Setiap rentang butuh jam mulai dan jam selesai.';
        if (timeToMin(segment.start) >= timeToMin(segment.end)) {
            return 'Jam selesai harus setelah jam mulai.';
        }
    }
    if (segmentsOverlapOrTooClose(day.segments)) {
        return 'Rentang jam harus berjarak minimal 5 menit.';
    }
    return '';
}

const tabs = [
    { id: 'details', label: 'Detail', icon: LayoutList },
    { id: 'hours', label: 'Jam Operasional', icon: Clock },
    { id: 'settings', label: 'Pengaturan', icon: Settings },
] as const;

type TabId = (typeof tabs)[number]['id'];

const activeTab = ref<TabId>('details');

function defaultHours(): OpeningHour[] {
    return dayNames.map((_, index) => ({
        day: index + 1,
        is_open: true,
        segments: [{ start: '08:00', end: '21:00' }],
    }));
}

function cloneHours(hours: OpeningHour[]): OpeningHour[] {
    return [...hours]
        .sort((left, right) => left.day - right.day)
        .map((hour) => ({
            day: hour.day,
            is_open: hour.is_open,
            segments: (hour.segments ?? []).map((segment) => ({
                start: normalizeTimeForSelect(segment.start),
                end: normalizeTimeForSelect(segment.end),
            })),
        }));
}

const phone = ref<PhoneData | string>('');

function submittedPhone(): string {
    if (typeof phone.value === 'object' && phone.value.phone_number_full) {
        return phone.value.phone_number_full;
    }

    return typeof phone.value === 'string' ? phone.value : '';
}

const form = useForm({
    name: '',
    code: '',
    address: '',
    city: '',
    zip_code: '',
    country: 'Indonesia',
    phone: '',
    email: '',
    timezone: browserStoreTimezone(),
    opening_hours: defaultHours(),
    is_active: true,
});

const isEditing = computed(() => props.location !== null);
const dialogOpen = computed({
    get: () => props.open,
    set: (value: boolean) => emit('update:open', value),
});
const showOpeningHoursForm = ref(false);
const showCopyHoursAlert = ref(false);
const updatedDayIndex = ref<number | null>(null);
const copyHoursPayload = ref<{ segments: TimeSegment[] } | null>(null);

const openingHoursSummaryDays = computed(() =>
    form.opening_hours.map((hour) => ({
        day: hour.day,
        day_name: dayNames[hour.day - 1] ?? '',
        is_open: hour.is_open,
        segments: hour.segments.map((segment) => ({
            start: normalizeTimeForSelect(segment.start),
            end: normalizeTimeForSelect(segment.end),
        })),
    })),
);

function resetCopyHoursAlert(): void {
    showCopyHoursAlert.value = false;
    updatedDayIndex.value = null;
    copyHoursPayload.value = null;
}

function openCopyHoursAlert(segments: TimeSegment[], dayIndex: number): void {
    copyHoursPayload.value = {
        segments: segments.map((segment) => ({
            start: normalizeTimeForSelect(segment.start),
            end: normalizeTimeForSelect(segment.end),
        })),
    };
    updatedDayIndex.value = dayIndex;
    showCopyHoursAlert.value = true;
}

function copyHoursToAllDays(): void {
    if (!copyHoursPayload.value) return;
    const segments = copyHoursPayload.value.segments;
    form.opening_hours.forEach((day) => {
        day.segments = segments.map((segment) => ({ ...segment }));
        day.is_open = day.is_open && day.segments.length > 0;
    });
    resetCopyHoursAlert();
}

function findDay(dayNumber: number): OpeningHour | undefined {
    return form.opening_hours.find((hour) => hour.day === dayNumber);
}

function addSegment(dayNumber: number, dayIndex: number): void {
    const day = findDay(dayNumber);
    if (!day) return;
    const existing = [...day.segments].sort((left, right) => timeToMin(left.start) - timeToMin(right.start));
    const blocks = getFreeBlocks(existing);
    const last = existing[existing.length - 1];
    let startMin: number | null = null;
    if (last) {
        const desired = timeToMin(last.end) + 60;
        const block = blockContaining(blocks, desired);
        if (block && desired + 60 <= block.end) startMin = desired;
    }
    if (startMin === null) {
        const block = blocks.find((candidate) => candidate.end - candidate.start >= 60);
        startMin = block ? block.start : null;
    }
    if (startMin === null) {
        const block = blocks.find((candidate) => candidate.end - candidate.start >= MIN_SEGMENT_GAP_MINUTES);
        if (!block) return;
        startMin = block.start;
    }
    const block = blockContaining(blocks, startMin);
    if (!block) return;
    const endMin = Math.min(startMin + 60, block.end);
    day.segments = [...existing, { start: minToTime(startMin), end: minToTime(endMin) }].sort(
        (left, right) => timeToMin(left.start) - timeToMin(right.start),
    );
    day.is_open = true;
    openCopyHoursAlert(day.segments, dayIndex);
}

function removeSegment(dayNumber: number, segmentIndex: number, dayIndex: number): void {
    const day = findDay(dayNumber);
    if (!day) return;
    day.segments = day.segments.filter((_, index) => index !== segmentIndex);
    if (day.segments.length === 0) day.is_open = false;
    openCopyHoursAlert(day.segments, dayIndex);
}

function updateSegment(
    dayNumber: number,
    segmentIndex: number,
    patch: { start?: string; end?: string },
    dayIndex: number,
): void {
    const day = findDay(dayNumber);
    if (!day) return;
    const current = day.segments[segmentIndex];
    if (!current) return;
    const blocks = getFreeBlocks(otherSegments(day, segmentIndex));
    let startMin = timeToMin(patch.start ?? current.start);
    let endMin = timeToMin(patch.end ?? current.end);

    if (patch.start !== undefined) {
        const block = blockContaining(blocks, startMin) ?? blocks[0];
        if (!block) return;
        startMin = Math.max(block.start, Math.min(startMin, block.end - MIN_SEGMENT_GAP_MINUTES));
        if (endMin <= startMin || endMin > block.end) {
            endMin = Math.min(startMin + 60, block.end);
        }
    } else if (patch.end !== undefined) {
        const next = nextSegments(day, segmentIndex);
        if (next[0] !== undefined) {
            let nextStartMin = timeToMin(next[0].start);
            let nextEndMin = timeToMin(next[0].end);
            if (endMin + MIN_SEGMENT_GAP_MINUTES > nextStartMin) {
                nextStartMin = Math.min(endMin + MIN_SEGMENT_GAP_MINUTES, MAX_TIME_MIN);
                if (nextEndMin <= nextStartMin) {
                    nextEndMin = Math.min(nextStartMin + 60, MAX_TIME_MIN);
                }
                day.segments = day.segments.map((segment, index) =>
                    index === segmentIndex + 1
                        ? { start: minToTime(nextStartMin), end: minToTime(nextEndMin) }
                        : segment,
                );
            }
        }
    }

    day.segments = day.segments.map((segment, index) =>
        index === segmentIndex ? { start: minToTime(startMin), end: minToTime(endMin) } : segment,
    );
    openCopyHoursAlert(day.segments, dayIndex);
}

watch(
    () => [props.open, props.location] as const,
    ([open]) => {
        if (!open) return;
        activeTab.value = 'details';
        showOpeningHoursForm.value = false;
        resetCopyHoursAlert();
        form.clearErrors();
        const location = props.location;
        if (!location) {
            form.reset();
            phone.value = '';
            form.timezone = browserStoreTimezone();
            form.country = 'Indonesia';
            form.opening_hours = defaultHours();
            form.is_active = true;
            return;
        }
        form.name = location.name;
        form.code = location.code;
        form.address = location.address ?? '';
        form.city = location.city ?? '';
        form.zip_code = location.zip_code ?? '';
        form.country = location.country || 'Indonesia';
        phone.value = location.phone ?? '';
        form.phone = location.phone ?? '';
        form.email = location.email ?? '';
        form.timezone = location.timezone || browserStoreTimezone();
        form.opening_hours = location.opening_hours?.length
            ? cloneHours(location.opening_hours)
            : defaultHours();
        form.is_active = location.is_active;
    },
);

function submit(): void {
    const invalidDay = form.opening_hours.find((day) => dayValidationMessage(day) !== '');
    if (invalidDay) {
        activeTab.value = 'hours';
        showOpeningHoursForm.value = true;
        return;
    }
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            dialogOpen.value = false;
        },
        onError: (errors: Record<string, string>) => {
            if (errors.opening_hours) {
                activeTab.value = 'hours';
                showOpeningHoursForm.value = true;
            } else if (errors.is_active) activeTab.value = 'settings';
            else activeTab.value = 'details';
        },
    };
    form.phone = submittedPhone();
    if (props.location) {
        form.put(`/locations/${props.location.id}`, options);
        return;
    }
    form.post('/locations', options);
}
</script>

<template>
    <Dialog v-model:open="dialogOpen">
        <DialogContent
            class="flex min-h-[50vh] max-h-[92vh] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-h-[95vh] sm:max-w-6xl!"
            :show-close-button="false"
        >
            <DialogHeader class="border-b px-4 py-4 text-left sm:px-6">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <DialogTitle class="text-xl font-semibold tracking-tight">
                        {{ isEditing ? 'Ubah lokasi' : 'Tambah lokasi' }}
                    </DialogTitle>
                    <div class="flex shrink-0 gap-2">
                        <Button type="button" variant="outline" @click="dialogOpen = false">
                            Batal
                        </Button>
                        <Button type="button" :disabled="form.processing" @click="submit">
                            {{ isEditing ? 'Simpan' : 'Tambah lokasi' }}
                        </Button>
                    </div>
                </div>
                <DialogDescription class="sr-only">
                    Detail lokasi, jam operasional, dan pengaturan.
                </DialogDescription>
            </DialogHeader>

            <div class="min-h-0 flex-1 overflow-y-auto">
                <div class="flex flex-col gap-4 px-4 py-4 md:flex-row md:items-start md:gap-6 md:px-6">
                    <nav
                        class="bg-muted flex h-fit w-full shrink-0 gap-1 self-start overflow-x-auto rounded-xl p-1.5 md:sticky md:top-2 md:w-48 md:flex-col"
                        aria-label="Bagian lokasi"
                    >
                        <button
                            v-for="tab in tabs"
                            :key="tab.id"
                            type="button"
                            class="flex cursor-pointer shrink-0 items-center gap-2 rounded-lg px-3 py-2.5 text-sm font-medium whitespace-nowrap"
                            :class="
                                activeTab === tab.id
                                    ? 'text-primary bg-white shadow-sm'
                                    : 'text-muted-foreground hover:bg-white/70'
                            "
                            @click="activeTab = tab.id"
                        >
                            <component :is="tab.icon" class="size-4" />
                            {{ tab.label }}
                        </button>
                    </nav>

                    <div class="min-w-0 flex-1">
                        <div v-show="activeTab === 'details'" class="space-y-5">
                            <h2 class="text-xl font-semibold">Detail</h2>
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 mb-0">
                                <div class="app-form-field">
                                    <Label for="location-name" required>Nama Lokasi</Label>
                                    <Input
                                        id="location-name"
                                        v-model="form.name"
                                        placeholder="contoh: Maju Jaya Medan"
                                    />
                                    <InputError :message="form.errors.name" />
                                </div>
                                <div class="app-form-field">
                                    <Label for="location-code" required>Kode Lokasi</Label>
                                    <Input
                                        id="location-code"
                                        v-model="form.code"
                                        class="uppercase"
                                        maxlength="30"
                                        placeholder="contoh: MJ"
                                    />
                                    <p class="text-muted-foreground text-xs leading-5">
                                        Dipakai di awal nomor struk kasir, digabung dengan kode mesin dan tanggal.
                                        Contoh: MJJ01260926.
                                    </p>
                                    <InputError :message="form.errors.code" />
                                </div>
                            </div>

                            <section class="space-y-5">
                                <h3 class="text-xl font-semibold">Alamat Toko</h3>
                                <div class="app-form-field">
                                    <Label for="location-address">Alamat</Label>
                                    <Input
                                        id="location-address"
                                        v-model="form.address"
                                        placeholder="Jl. Melati No. 1"
                                    />
                                    <InputError :message="form.errors.address" />
                                </div>
                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div class="app-form-field">
                                        <Label for="location-city">Kota</Label>
                                        <Input
                                            id="location-city"
                                            v-model="form.city"
                                            placeholder="Jakarta"
                                        />
                                        <InputError :message="form.errors.city" />
                                    </div>
                                    <div class="app-form-field">
                                        <Label for="location-zip">Kode Pos</Label>
                                        <Input
                                            id="location-zip"
                                            v-model="form.zip_code"
                                            placeholder="10110"
                                        />
                                        <InputError :message="form.errors.zip_code" />
                                    </div>
                                </div>
                                <div class="app-form-field">
                                    <Label for="location-country">Negara</Label>
                                    <CustomSelect
                                        id="location-country"
                                        v-model="form.country"
                                        :options="countries"
                                        placeholder="Pilih negara"
                                        :search-threshold="5"
                                    />
                                    <InputError :message="form.errors.country" />
                                </div>
                                <div class="app-form-field">
                                    <Label for="location-timezone" required>Zona Waktu</Label>
                                    <CustomSelect
                                        id="location-timezone"
                                        v-model="form.timezone"
                                        :options="timezones"
                                        placeholder="Pilih zona waktu"
                                    />
                                    <InputError :message="form.errors.timezone" />
                                </div>
                            </section>

                            <section class="space-y-5">
                                <h3 class="text-xl font-semibold">Kontak Lokasi</h3>
                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div class="app-form-field">
                                        <Label for="location-phone">Telepon</Label>
                                        <PhoneInput
                                            id="location-phone"
                                            v-model="phone"
                                            class="w-full"
                                            :countries="phoneCountries"
                                            default-country-code="ID"
                                            placeholder="812 3456 7890"
                                        />
                                        <InputError :message="form.errors.phone" />
                                    </div>
                                    <div class="app-form-field">
                                        <Label for="location-email">Email</Label>
                                        <Input
                                            id="location-email"
                                            v-model="form.email"
                                            type="email"
                                            placeholder="toko@contoh.com"
                                        />
                                        <InputError :message="form.errors.email" />
                                    </div>
                                </div>
                            </section>
                        </div>

                        <div v-show="activeTab === 'hours'" class="space-y-5">
                            <template v-if="!showOpeningHoursForm">
                                <div class="@container overflow-hidden rounded-2xl border bg-white">
                                    <div class="flex items-start justify-between gap-4 p-5 pb-3">
                                        <div>
                                            <h2 class="text-xl font-semibold">Jam Operasional</h2>
                                            <p class="text-muted-foreground mt-1.5 text-sm">
                                                Jam operasional lokasi ini. Kasir tetap bisa berjualan di luar jam ini.
                                            </p>
                                        </div>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="text-primary hover:bg-primary/10 hover:text-primary shrink-0"
                                            @click="showOpeningHoursForm = true"
                                        >
                                            Ubah
                                        </Button>
                                    </div>
                                    <div class="grid grid-cols-2 gap-3 px-5 pb-5 @min-[40rem]:grid-cols-4 @min-[52rem]:grid-cols-7">
                                        <div
                                            v-for="day in openingHoursSummaryDays"
                                            :key="day.day"
                                            class="min-w-0 overflow-hidden rounded-xl border"
                                            :class="
                                                day.is_open
                                                    ? 'border-primary/20 bg-white'
                                                    : 'bg-muted/40 border-border'
                                            "
                                        >
                                            <div
                                                class="px-2 py-2 text-center"
                                                :class="day.is_open ? 'bg-primary/10' : 'bg-muted'"
                                            >
                                                <span
                                                    class="text-sm font-semibold"
                                                    :class="day.is_open ? 'text-primary' : 'text-muted-foreground'"
                                                >
                                                    {{ day.day_name }}
                                                </span>
                                            </div>
                                            <div
                                                class="flex min-h-12 flex-col items-center justify-center divide-y text-center"
                                                :class="
                                                    day.is_open
                                                        ? 'text-foreground font-medium'
                                                        : 'text-muted-foreground'
                                                "
                                            >
                                                <template v-if="day.is_open && day.segments.length > 0">
                                                    <div
                                                        v-for="(segment, segmentIndex) in day.segments"
                                                        :key="segmentIndex"
                                                        class="w-full px-1 py-2 text-center text-xs leading-4 whitespace-nowrap tabular-nums"
                                                    >
                                                        {{ segment.start }}<span class="text-muted-foreground mx-0.5">–</span>{{ segment.end }}
                                                    </div>
                                                </template>
                                                <span v-else class="py-3 text-sm">Tutup</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </template>
                            <template v-else>
                                <div class="rounded-2xl border bg-white px-4 pt-4 pb-6 sm:px-6">
                                    <div class="flex items-start justify-between gap-4">
                                        <div>
                                            <h2 class="text-lg font-semibold">Jam Operasional</h2>
                                            <p class="text-muted-foreground mt-0.5 text-sm">
                                                Atur kapan lokasi ini buka.
                                            </p>
                                        </div>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="text-primary hover:bg-primary/10 hover:text-primary shrink-0"
                                            @click="showOpeningHoursForm = false"
                                        >
                                            Selesai
                                        </Button>
                                    </div>
                                    <div class="mt-4 w-full divide-y">
                                        <div
                                            v-for="(day, dayIndex) in form.opening_hours"
                                            :key="day.day"
                                            class="grid grid-cols-1 gap-x-6 gap-y-2 py-3 sm:grid-cols-[180px_1fr] sm:items-start"
                                        >
                                            <Label
                                                :for="`location-avail-${day.day}`"
                                                class="flex cursor-pointer items-center gap-2.5 sm:pt-2"
                                            >
                                                <Checkbox
                                                    :id="`location-avail-${day.day}`"
                                                    :model-value="day.is_open"
                                                    @update:model-value="
                                                        (value: boolean | 'indeterminate') =>
                                                            (day.is_open = value === true)
                                                    "
                                                />
                                                <span class="text-sm font-medium">
                                                    {{ dayNames[dayIndex] }}
                                                </span>
                                            </Label>

                                            <div v-if="!day.is_open" class="flex items-center sm:pt-2">
                                                <span class="text-muted-foreground text-sm">Tutup</span>
                                            </div>

                                            <div v-else class="flex flex-col gap-2">
                                                <div
                                                    v-for="(segment, segmentIndex) in day.segments"
                                                    :key="segmentIndex"
                                                    class="flex items-center gap-2"
                                                >
                                                    <CustomSelect
                                                        :model-value="normalizeTimeForSelect(segment.start)"
                                                        :options="
                                                            getSegmentStartOptions(
                                                                segment.end,
                                                                previousSegments(day, segmentIndex),
                                                            )
                                                        "
                                                        placeholder="Mulai"
                                                        :search-threshold="0"
                                                        class="w-28 shrink-0 tabular-nums"
                                                        @update:model-value="
                                                            (value) =>
                                                                updateSegment(
                                                                    day.day,
                                                                    segmentIndex,
                                                                    { start: value || '08:00' },
                                                                    dayIndex,
                                                                )
                                                        "
                                                    />
                                                    <span class="text-muted-foreground shrink-0 text-xs">ke</span>
                                                    <CustomSelect
                                                        :model-value="normalizeTimeForSelect(segment.end)"
                                                        :options="
                                                            getSegmentEndOptions(
                                                                segment.start,
                                                                previousSegments(day, segmentIndex),
                                                            )
                                                        "
                                                        placeholder="Selesai"
                                                        :search-threshold="0"
                                                        class="w-28 shrink-0 tabular-nums"
                                                        @update:model-value="
                                                            (value) =>
                                                                updateSegment(
                                                                    day.day,
                                                                    segmentIndex,
                                                                    { end: value || '21:00' },
                                                                    dayIndex,
                                                                )
                                                        "
                                                    />
                                                    <button
                                                        v-if="day.segments.length > 1"
                                                        type="button"
                                                        class="ml-1 rounded p-1.5 text-gray-400 transition-colors hover:bg-red-50 hover:text-red-500"
                                                        title="Hapus rentang jam"
                                                        @click="removeSegment(day.day, segmentIndex, dayIndex)"
                                                    >
                                                        <X class="size-3.5" />
                                                    </button>
                                                </div>
                                                <Button
                                                    v-if="canAddSegment(day)"
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    class="text-primary hover:bg-primary/10 hover:text-primary h-7 w-fit gap-1 px-2 text-xs"
                                                    @click="addSegment(day.day, dayIndex)"
                                                >
                                                    <Plus class="size-3" />
                                                    Tambah waktu
                                                </Button>
                                                <p
                                                    v-if="dayValidationMessage(day)"
                                                    class="text-destructive text-xs"
                                                >
                                                    {{ dayValidationMessage(day) }}
                                                </p>
                                            </div>

                                            <div
                                                v-if="showCopyHoursAlert && updatedDayIndex === dayIndex"
                                                class="bg-muted/40 mt-1 flex items-start gap-3 rounded-xl border p-3 sm:col-span-2"
                                            >
                                                <div
                                                    class="bg-primary/10 text-primary flex size-9 shrink-0 items-center justify-center rounded-xl"
                                                >
                                                    <Info class="size-5" aria-hidden="true" />
                                                </div>
                                                <div class="min-w-0 flex-1">
                                                    <p class="text-sm font-medium">
                                                        Salin jam ini ke semua hari?
                                                    </p>
                                                    <Button type="button" class="mt-3" @click="copyHoursToAllDays">
                                                        Ya, salin
                                                    </Button>
                                                </div>
                                                <button
                                                    type="button"
                                                    class="text-muted-foreground hover:bg-muted shrink-0 rounded p-1.5"
                                                    aria-label="Tutup"
                                                    @click="resetCopyHoursAlert"
                                                >
                                                    <X class="size-4" />
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <InputError class="mt-3" :message="form.errors.opening_hours" />
                                </div>
                            </template>
                        </div>

                        <div v-show="activeTab === 'settings'">
                            <div class="space-y-6 rounded-2xl border bg-white px-4 py-4 sm:px-6">
                                <h2 class="text-lg font-semibold">Pengaturan</h2>
                                <section class="space-y-4">
                                    <h3 class="text-base font-semibold">Status</h3>
                                    <div class="rounded-xl border bg-white px-4 py-4">
                                        <div class="flex items-center justify-between gap-4">
                                            <div>
                                                <Label for="location-active">Aktif</Label>
                                                <p class="text-muted-foreground text-sm">
                                                    {{
                                                        form.is_active
                                                            ? 'Lokasi bisa digunakan'
                                                            : 'Lokasi tidak bisa digunakan'
                                                    }}
                                                </p>
                                            </div>
                                            <button
                                                id="location-active"
                                                type="button"
                                                role="switch"
                                                :aria-checked="form.is_active"
                                                class="relative h-6 w-11 shrink-0 rounded-full transition-colors"
                                                :class="form.is_active ? 'bg-primary' : 'bg-muted'"
                                                @click="form.is_active = !form.is_active"
                                            >
                                                <span class="sr-only">Aktif</span>
                                                <span
                                                    class="absolute top-0.5 size-5 rounded-full bg-white shadow transition-transform"
                                                    :class="
                                                        form.is_active
                                                            ? 'translate-x-0'
                                                            : '-translate-x-full'
                                                    "
                                                />
                                            </button>
                                        </div>
                                        <InputError :message="form.errors.is_active" />
                                    </div>
                                </section>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
