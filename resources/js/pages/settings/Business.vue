<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Building2,
    Mail,
    MapPin,
    Pencil,
    Phone,
    Plus,
    Trash,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import ManageBusinessInfoModal from '@/components/modal/Business/ManageBusinessInfoModal.vue';
import ManageLocationModal from '@/components/modal/Locations/ManageLocationModal.vue';
import type { LocationFormValue } from '@/components/modal/Locations/ManageLocationModal.vue';
import { confirmDialog } from '@/composables/useConfirmDialog';
import { Button } from '@/components/ui/button';
type Section = 'business' | 'locations';

type BusinessSettings = {
    name: string;
    address: string | null;
    phone: string | null;
    location_code: string;
    name_display: string;
    address_display: string;
    phone_display: string;
    location_code_display: string;
};

type LocationRow = LocationFormValue & {
    users_count: number;
    pos_machines_count: number;
    address_line: string;
    initial: string;
    status_label: string;
};

const props = defineProps<{
    business: BusinessSettings;
    section: Section;
    locations: LocationRow[];
    timezones: { value: string; label: string }[];
    countries: { value: string; label: string }[];
    phoneCountries: {
        name: string;
        code: string;
        emoji: string;
        image: string;
        slug: string;
        dialCodes: string | string[];
    }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Pengaturan', href: '/settings' },
            { title: 'Pengaturan bisnis', href: '/settings/business' },
        ],
    },
});

const tabs: {
    id: Section;
    title: string;
    description: string;
    href: string;
    icon: typeof Building2;
}[] = [
    {
        id: 'business',
        title: 'Informasi Bisnis',
        description: 'Detail dasar toko Anda',
        href: '/settings/business',
        icon: Building2,
    },
    {
        id: 'locations',
        title: 'Lokasi Toko',
        description: 'Lokasi toko Anda',
        href: '/settings/business/locations',
        icon: MapPin,
    },
];

const businessDialogOpen = ref(false);

const locationDialogOpen = ref(false);
const selectedLocation = ref<LocationRow | null>(null);

const locationCountLabel = computed(() => {
    const count = props.locations.length;
    return `${count} lokasi`;
});

function openBusinessEdit(): void {
    businessDialogOpen.value = true;
}

function openCreateLocation(): void {
    selectedLocation.value = null;
    locationDialogOpen.value = true;
}

function openEditLocation(location: LocationRow): void {
    selectedLocation.value = location;
    locationDialogOpen.value = true;
}

async function deleteLocation(location: LocationRow): Promise<void> {
    const confirmed = await confirmDialog({
        title: 'Hapus lokasi?',
        description: `${location.name} akan dihapus dari toko.`,
        confirmLabel: 'Hapus',
        cancelLabel: 'Batal',
        variant: 'destructive',
    });
    if (!confirmed) return;
    router.delete(`/locations/${location.id}`, {
        preserveScroll: true,
        onError: (errors) =>
            toast.error(
                String(errors.location ?? 'Lokasi belum dapat dihapus.'),
            ),
    });
}
</script>

<template>
    <Head title="Pengaturan bisnis" />

    <div class="flex flex-col gap-6">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Pengaturan bisnis</h1>
            <p class="text-muted-foreground mt-1 text-sm">
                Kelola informasi toko dan lokasi.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-[240px_1fr]">
            <aside class="relative hidden lg:block">
                <nav class="sticky top-24 flex w-60 flex-col gap-2">
                    <Link
                        v-for="tab in tabs"
                        :key="tab.id"
                        :href="tab.href"
                        class="group flex w-full items-start gap-3 rounded-xl border p-3 text-left transition-all"
                        :class="
                            section === tab.id
                                ? 'border-primary/20 bg-white'
                                : 'hover:bg-muted border-transparent'
                        "
                    >
                        <div
                            class="flex size-10 shrink-0 items-center justify-center rounded-lg transition-all"
                            :class="
                                section === tab.id
                                    ? 'bg-primary'
                                    : 'bg-muted group-hover:bg-muted'
                            "
                        >
                            <component
                                :is="tab.icon"
                                class="size-5"
                                :class="
                                    section === tab.id
                                        ? 'text-white'
                                        : 'text-muted-foreground'
                                "
                            />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium">{{ tab.title }}</p>
                            <p class="text-muted-foreground mt-0.5 text-xs">
                                {{ tab.description }}
                            </p>
                        </div>
                    </Link>
                </nav>
            </aside>

            <nav
                class="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1 lg:hidden"
                aria-label="Bagian pengaturan bisnis"
            >
                <Link
                    v-for="tab in tabs"
                    :key="tab.id"
                    :href="tab.href"
                    class="flex shrink-0 items-center gap-2 rounded-xl px-4 py-2.5 whitespace-nowrap"
                    :class="
                        section === tab.id
                            ? 'bg-primary text-white'
                            : 'bg-muted text-foreground'
                    "
                >
                    <component :is="tab.icon" class="size-4" />
                    <span class="text-sm font-medium">{{ tab.title }}</span>
                </Link>
            </nav>

            <div class="min-w-0">
                <section v-if="section === 'business'" class="group relative">
                    <div
                        class="hover:border-primary/30 relative overflow-hidden rounded-2xl border bg-white px-4 py-4 transition-colors md:px-6 md:py-6"
                    >
                        <div
                            class="mb-6 flex items-start justify-between gap-4"
                        >
                            <div class="flex items-center gap-3">
                                <div
                                    class="bg-primary flex size-11 shrink-0 items-center justify-center rounded-xl"
                                >
                                    <Building2 class="size-5 text-white" />
                                </div>
                                <div>
                                    <h2 class="text-lg font-semibold">
                                        Informasi bisnis
                                    </h2>
                                    <p class="text-muted-foreground text-sm">
                                        Detail toko dan informasi kontak
                                    </p>
                                </div>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                class="shrink-0"
                                @click="openBusinessEdit"
                            >
                                <Pencil class="size-4" />
                                Ubah
                            </Button>
                        </div>

                        <div class="space-y-5">
                            <dl class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <dt
                                        class="text-muted-foreground text-sm font-medium tracking-wide"
                                    >
                                        Nama bisnis
                                    </dt>
                                    <dd class="mt-0.5 text-sm font-semibold">
                                        {{ business.name_display }}
                                    </dd>
                                </div>
                                <div>
                                    <dt
                                        class="text-muted-foreground text-sm font-medium tracking-wide"
                                    >
                                        Telepon
                                    </dt>
                                    <dd class="mt-0.5 text-sm font-semibold">
                                        {{ business.phone_display }}
                                    </dd>
                                </div>
                            </dl>
                            <hr class="border-border" />
                            <div>
                                <dt
                                    class="text-muted-foreground text-sm font-medium tracking-wide"
                                >
                                    Alamat
                                </dt>
                                <dd
                                    class="mt-0.5 text-sm font-semibold whitespace-pre-line"
                                >
                                    {{ business.address_display }}
                                </dd>
                            </div>
                        </div>
                    </div>
                </section>

                <section v-else>
                    <div
                        class="rounded-2xl border bg-white px-4 py-4 md:px-6 md:py-6"
                    >
                        <div
                            class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
                        >
                            <div class="flex items-start gap-3">
                                <div
                                    class="bg-primary flex size-11 shrink-0 items-center justify-center rounded-xl"
                                >
                                    <MapPin class="size-5 text-white" />
                                </div>
                                <div>
                                    <h2 class="text-lg font-semibold">
                                        Lokasi toko
                                    </h2>
                                    <p class="text-muted-foreground text-sm">
                                        Kelola cabang, staf, dan Mesin POS.
                                    </p>
                                </div>
                            </div>
                            <Button
                                type="button"
                                class="shrink-0"
                                @click="openCreateLocation"
                            >
                                <Plus class="size-4" />
                                Tambah lokasi
                            </Button>
                        </div>

                        <h3 class="mb-4 text-lg font-semibold">
                            {{ locationCountLabel }}
                        </h3>

                        <div v-if="locations.length" class="space-y-3">
                            <article
                                v-for="location in locations"
                                :key="location.id"
                                class="hover:border-primary/30 overflow-hidden rounded-2xl border bg-white transition-colors"
                            >
                                <div
                                    class="flex min-w-0 flex-col gap-4 p-4 sm:flex-row sm:items-stretch sm:gap-5 sm:p-5"
                                >
                                    <div
                                        class="bg-muted relative h-40 w-full shrink-0 overflow-hidden rounded-xl ring-1 ring-black/5 sm:h-auto sm:min-h-37 sm:w-40 sm:self-stretch"
                                    >
                                        <div
                                            class="from-primary/10 to-muted flex h-full min-h-35 w-full items-center justify-center bg-linear-to-br sm:min-h-0"
                                        >
                                            <span
                                                class="bg-primary/15 text-primary ring-primary/20 flex size-14 items-center justify-center rounded-full text-xl font-bold ring-2"
                                            >
                                                {{ location.initial }}
                                            </span>
                                        </div>
                                    </div>

                                    <div class="flex min-w-0 flex-1 flex-col">
                                        <div
                                            class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
                                        >
                                            <div class="min-w-0">
                                                <h3
                                                    class="text-base font-semibold"
                                                >
                                                    {{ location.name }}
                                                </h3>
                                                <div
                                                    class="mt-2 flex flex-wrap gap-1.5"
                                                >
                                                    <span
                                                        class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium"
                                                        :class="
                                                            location.is_active
                                                                ? 'bg-emerald-500/15 text-emerald-700'
                                                                : 'bg-red-500/15 text-red-700'
                                                        "
                                                    >
                                                        {{
                                                            location.status_label
                                                        }}
                                                    </span>
                                                    <span
                                                        class="bg-muted text-muted-foreground inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium"
                                                    >
                                                        {{ location.code }}
                                                    </span>
                                                </div>
                                            </div>
                                            <div
                                                class="flex shrink-0 gap-2 self-start"
                                            >
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    @click="
                                                        openEditLocation(
                                                            location,
                                                        )
                                                    "
                                                >
                                                    <Pencil class="size-4" />
                                                    Ubah
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="destructive"
                                                    size="sm"
                                                    @click="
                                                        deleteLocation(location)
                                                    "
                                                >
                                                    <Trash class="size-4" />
                                                    Hapus
                                                </Button>
                                            </div>
                                        </div>

                                        <p
                                            class="text-muted-foreground mt-3 flex items-start gap-2 text-sm leading-relaxed"
                                        >
                                            <MapPin
                                                class="mt-0.5 size-4 shrink-0"
                                            />
                                            <span>{{
                                                location.address_line
                                            }}</span>
                                        </p>

                                        <div class="mt-4 border-t pt-3">
                                            <p
                                                class="text-muted-foreground mb-1.5 text-xs font-medium tracking-wide uppercase"
                                            >
                                                Kontak
                                            </p>
                                            <div
                                                v-if="
                                                    location.phone ||
                                                    location.email
                                                "
                                                class="flex flex-col gap-2 text-sm sm:flex-row sm:flex-wrap sm:gap-x-6"
                                            >
                                                <a
                                                    v-if="location.phone"
                                                    :href="`tel:${location.phone}`"
                                                    class="hover:text-primary inline-flex items-center gap-2 transition-colors"
                                                >
                                                    <Phone
                                                        class="text-muted-foreground size-4 shrink-0"
                                                    />
                                                    {{ location.phone }}
                                                </a>
                                                <a
                                                    v-if="location.email"
                                                    :href="`mailto:${location.email}`"
                                                    class="hover:text-primary inline-flex min-w-0 items-center gap-2 break-all transition-colors"
                                                >
                                                    <Mail
                                                        class="text-muted-foreground size-4 shrink-0"
                                                    />
                                                    {{ location.email }}
                                                </a>
                                            </div>
                                            <p
                                                v-else
                                                class="text-muted-foreground text-sm"
                                            >
                                                Belum ada telepon atau email
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        </div>
                        <div
                            v-else
                            class="bg-muted/40 rounded-2xl border border-dashed px-6 py-12 text-center"
                        >
                            <div
                                class="bg-primary/10 mx-auto mb-4 flex size-14 items-center justify-center rounded-2xl"
                            >
                                <MapPin class="text-primary size-7" />
                            </div>
                            <p class="mb-1 text-base font-medium">
                                Belum ada lokasi
                            </p>
                            <p
                                class="text-muted-foreground mx-auto mb-6 max-w-sm text-sm"
                            >
                                Tambah lokasi pertama untuk mulai berjualan.
                            </p>
                            <Button type="button" @click="openCreateLocation">
                                <Plus class="size-4" />
                                Tambah lokasi
                            </Button>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>

    <ManageBusinessInfoModal
        v-model:open="businessDialogOpen"
        :business="business"
        :phone-countries="phoneCountries"
    />

    <ManageLocationModal
        v-model:open="locationDialogOpen"
        :location="selectedLocation"
        :timezones="timezones"
        :countries="countries"
        :phone-countries="phoneCountries"
    />
</template>
