<script setup lang="ts">
import { Head, Link, usePage } from "@inertiajs/vue3";
import SettingsPageHeader from '@/components/layout/SettingsPageHeader.vue';
import type { LucideIcon } from "@lucide/vue";
import {
    ChevronRight,
    Boxes,
    CreditCard,
    DatabaseBackup,
    FileUp,
    Lock,
    ReceiptText,
    Store,
    Wallet,
} from "@lucide/vue";
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from "vue";

type TabId = "business" | "operations" | "data" | "account";

type SettingCard = {
    title: string;
    description: string;
    href: string;
    icon: LucideIcon;
    permission?: string;
};

const page = usePage();
const canManageStore = computed(() =>
    (page.props.auth?.permissions ?? []).includes("store.manage"),
);
const storeName = computed(() => page.props.saas?.business?.name || page.props.business.name);

defineOptions({
    layout: {
        breadcrumbs: [{ title: "Pengaturan", href: "/settings" }],
    },
});

const sections: { id: TabId; label: string; cards: SettingCard[] }[] = [
    {
        id: "business",
        label: "Bisnis",
        cards: [
            {
                title: "Pengaturan Bisnis",
                description:
                    "Kelola informasi bisnis dan atur, tambah, atau ubah lokasi toko Anda.",
                href: "/settings/business",
                icon: Store,
                permission: "store.manage",
            },
            {
                title: "Langganan",
                description: "Atur paket langganan dan kelola tagihan bisnis Anda.",
                href: "/settings/subscription",
                icon: CreditCard,
                permission: "store.manage",
            },
        ],
    },
    {
        id: "operations",
        label: "Operasional",
        cards: [
            {
                title: "Persediaan",
                description: "Pilih metode perhitungan harga pokok penjualan (HPP) untuk stok Anda.",
                href: "/settings/inventory",
                icon: Boxes,
                permission: "store.manage",
            },
            {
                title: "Struk",
                description: "Sesuaikan pesan dan detail yang akan dicetak di struk pelanggan.",
                href: "/settings/receipt",
                icon: ReceiptText,
                permission: "store.manage",
            },
            {
                title: "Pembayaran",
                description: "Kelola metode pembayaran seperti tunai, QRIS, dan transfer bank.",
                href: "/settings/payment-methods",
                icon: Wallet,
                permission: "store.manage",
            },
        ],
    },
    {
        id: "data",
        label: "Data",
        cards: [
            {
                title: "Import Data",
                description:
                    "Import produk baru dan stok awal dari file Excel, lalu pantau hasilnya.",
                href: "/settings/import-data",
                icon: FileUp,
                permission: "store.manage",
            },
            {
                title: "Backup",
                description: "Unduh salinan lengkap database dalam format SQL.",
                href: "/settings/backup",
                icon: DatabaseBackup,
                permission: "store.manage",
            },
        ],
    },
    {
        id: "account",
        label: "Akun",
        cards: [
            {
                title: "Keamanan",
                description: "Perbarui kata sandi akun Anda.",
                href: "/settings/security",
                icon: Lock,
            },
        ],
    },
];

const visibleSections = computed(() =>
    sections
        .map((section) => ({
            ...section,
            cards: section.cards.filter((card) => !card.permission || canManageStore.value),
        }))
        .filter((section) => section.cards.length > 0),
);

const activeTab = ref<TabId>("business");
const sectionRefs = ref<Record<TabId, HTMLElement | null>>({
    business: null,
    operations: null,
    data: null,
    account: null,
});

watch(
    visibleSections,
    (items) => {
        if (items.length && !items.some((section) => section.id === activeTab.value)) {
            activeTab.value = items[0].id;
        }
    },
    { immediate: true },
);

function scrollToSection(id: TabId): void {
    activeTab.value = id;
    sectionRefs.value[id]?.scrollIntoView({
        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? "instant" : "smooth",
        block: "start",
    });
}

let observer: IntersectionObserver | null = null;

function attachSectionObserver(): void {
    observer?.disconnect();
    observer = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (!entry.isIntersecting) continue;
                const id = entry.target.getAttribute("data-section-id") as TabId | null;
                if (id && visibleSections.value.some((section) => section.id === id)) {
                    activeTab.value = id;
                }
                break;
            }
        },
        { rootMargin: "-120px 0px -60% 0px", threshold: 0 },
    );
    nextTick(() => {
        for (const section of visibleSections.value) {
            const element = sectionRefs.value[section.id];
            if (element) observer?.observe(element);
        }
    });
}

onMounted(attachSectionObserver);
watch(visibleSections, () => attachSectionObserver(), { flush: "post" });
onUnmounted(() => observer?.disconnect());
</script>

<template>
    <Head title="Pengaturan" />

    <div class="space-y-6">
        <SettingsPageHeader title="Pengaturan" :description="`Kelola pengaturan ${storeName}.`" />

        <nav
            v-if="visibleSections.length > 1"
            class="sticky top-16 z-10 flex gap-6 overflow-x-auto border-b bg-white pt-3"
            aria-label="Kategori pengaturan"
        >
            <button
                v-for="section in visibleSections"
                :key="section.id"
                type="button"
                class="relative -mb-px shrink-0 cursor-pointer pt-1 pb-3 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                :aria-current="activeTab === section.id ? 'location' : undefined"
                :class="
                    activeTab === section.id
                        ? 'text-brand-dark'
                        : 'text-muted-foreground hover:text-brand-dark'
                "
                @click="scrollToSection(section.id)"
            >
                {{ section.label }}
                <span
                    v-if="activeTab === section.id"
                    class="bg-brand absolute inset-x-0 bottom-0 h-0.5"
                />
            </button>
        </nav>

        <div class="space-y-12">
            <section
                v-for="section in visibleSections"
                :key="section.id"
                :ref="
                    (element) => {
                        sectionRefs[section.id] = (element as HTMLElement) ?? null;
                    }
                "
                :data-section-id="section.id"
                class="scroll-mt-20"
            >
                <h2 class="mb-4 text-lg font-semibold">{{ section.label }}</h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <Link
                        v-for="card in section.cards"
                        :key="card.href"
                        :href="card.href"
                        class="group flex items-start gap-4 rounded-xl border bg-white p-5 transition-colors hover:border-brand/40 hover:bg-brand/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                    >
                        <div
                            class="bg-muted flex size-11 shrink-0 items-center justify-center rounded-xl group-hover:bg-brand/10"
                        >
                            <component :is="card.icon" class="text-brand-dark size-5" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <h3 class="text-base font-semibold">
                                {{ card.title }}
                            </h3>
                            <p class="text-muted-foreground mt-1 text-sm">
                                {{ card.description }}
                            </p>
                        </div>
                        <ChevronRight class="text-muted-foreground mt-1 size-4 shrink-0" aria-hidden="true" />
                    </Link>
                </div>
            </section>
        </div>
    </div>
</template>
