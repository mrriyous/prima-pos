<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import {
    ChevronRight,
    CreditCard,
    DatabaseBackup,
    Lock,
    ReceiptText,
    Store,
    Wallet,
} from '@lucide/vue';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

type TabId = 'general-settings' | 'account';

type SettingCard = {
    title: string;
    description: string;
    href: string;
    icon: LucideIcon;
    permission?: string;
};

const page = usePage();
const canManageStore = computed(() =>
    (page.props.auth?.permissions ?? []).includes('store.manage'),
);
const storeName = computed(
    () => page.props.saas?.business?.name || page.props.business.name,
);

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Pengaturan', href: '/settings' }],
    },
});

const sections: { id: TabId; label: string; cards: SettingCard[] }[] = [
    {
        id: 'general-settings',
        label: 'Pengaturan Umum',
        cards: [
            {
                title: 'Pengaturan Bisnis',
                description:
                    'Kelola informasi bisnis dan atur, tambah, atau ubah lokasi toko Anda.',
                href: '/settings/business',
                icon: Store,
                permission: 'store.manage',
            },
            {
                title: 'Struk',
                description:
                    'Sesuaikan pesan dan detail yang akan dicetak di struk pelanggan.',
                href: '/settings/receipt',
                icon: ReceiptText,
                permission: 'store.manage',
            },
            {
                title: 'Pembayaran',
                description:
                    'Kelola metode pembayaran seperti tunai, QRIS, dan transfer bank.',
                href: '/settings/payment-methods',
                icon: Wallet,
                permission: 'store.manage',
            },
            // {
            //     title: 'Langganan',
            //     description:
            //         'Atur paket langganan dan kelola tagihan toko Anda.',
            //     href: '/settings/subscription',
            //     icon: CreditCard,
            //     permission: 'store.manage',
            // },
            {
                title: 'Backup',
                description:
                    'Unduh salinan lengkap database dalam format SQL.',
                href: '/settings/backup',
                icon: DatabaseBackup,
                permission: 'store.manage',
            },
        ],
    },
    {
        id: 'account',
        label: 'Akun',
        cards: [
            {
                title: 'Keamanan',
                description: 'Perbarui kata sandi akun Anda.',
                href: '/settings/security',
                icon: Lock,
            },
        ],
    },
];

const visibleSections = computed(() =>
    sections
        .map((section) => ({
            ...section,
            cards: section.cards.filter(
                (card) => !card.permission || canManageStore.value,
            ),
        }))
        .filter((section) => section.cards.length > 0),
);

const activeTab = ref<TabId>('general-settings');
const sectionRefs = ref<Record<TabId, HTMLElement | null>>({
    'general-settings': null,
    account: null,
});

watch(
    visibleSections,
    (items) => {
        if (
            items.length &&
            !items.some((section) => section.id === activeTab.value)
        ) {
            activeTab.value = items[0].id;
        }
    },
    { immediate: true },
);

function scrollToSection(id: TabId): void {
    activeTab.value = id;
    sectionRefs.value[id]?.scrollIntoView({
        behavior: 'smooth',
        block: 'start',
    });
}

let observer: IntersectionObserver | null = null;

function attachSectionObserver(): void {
    observer?.disconnect();
    observer = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (!entry.isIntersecting) continue;
                const id = entry.target.getAttribute(
                    'data-section-id',
                ) as TabId | null;
                if (
                    id &&
                    visibleSections.value.some((section) => section.id === id)
                ) {
                    activeTab.value = id;
                }
                break;
            }
        },
        { rootMargin: '-120px 0px -60% 0px', threshold: 0 },
    );
    nextTick(() => {
        for (const section of visibleSections.value) {
            const element = sectionRefs.value[section.id];
            if (element) observer?.observe(element);
        }
    });
}

onMounted(attachSectionObserver);
watch(visibleSections, () => attachSectionObserver(), { flush: 'post' });
onUnmounted(() => observer?.disconnect());
</script>

<template>
    <Head title="Pengaturan" />

    <div class="app-page mx-auto w-full max-w-7xl">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Pengaturan</h1>
            <p class="text-muted-foreground mt-1 text-sm">
                Kelola pengaturan {{ storeName }}.
            </p>
        </div>

        <nav
            v-if="visibleSections.length > 1"
            class="sticky top-16 z-10 flex gap-6 border-b bg-white pt-3"
            aria-label="Kategori pengaturan"
        >
            <button
                v-for="section in visibleSections"
                :key="section.id"
                type="button"
                class="relative -mb-px cursor-pointer pt-1 pb-3 text-sm font-medium"
                :class="
                    activeTab === section.id
                        ? 'text-primary'
                        : 'text-muted-foreground hover:text-primary'
                "
                @click="scrollToSection(section.id)"
            >
                {{ section.label }}
                <span
                    v-if="activeTab === section.id"
                    class="bg-primary absolute inset-x-0 bottom-0 h-0.5"
                />
            </button>
        </nav>

        <div class="space-y-12">
            <section
                v-for="section in visibleSections"
                :key="section.id"
                :ref="
                    (element) => {
                        sectionRefs[section.id] =
                            (element as HTMLElement) ?? null;
                    }
                "
                :data-section-id="section.id"
                class="scroll-mt-20"
            >
                <h2 class="mb-4 text-lg font-semibold">{{ section.label }}</h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Link
                        v-for="card in section.cards"
                        :key="card.href"
                        :href="card.href"
                        class="settings-card group flex flex-col rounded-2xl border bg-white p-5 transition-colors"
                    >
                        <div
                            class="settings-card-icon bg-muted flex size-11 items-center justify-center rounded-xl"
                        >
                            <component
                                :is="card.icon"
                                class="text-muted-foreground size-5"
                            />
                        </div>
                        <h3 class="mt-4 text-base font-semibold">
                            {{ card.title }}
                        </h3>
                        <p class="text-muted-foreground mt-1 flex-1 text-sm">
                            {{ card.description }}
                        </p>
                        <span
                            class="settings-card-link text-muted-foreground mt-3 inline-flex items-center text-sm font-medium"
                        >
                            Lihat
                            <ChevronRight class="ml-0.5 size-4" />
                        </span>
                    </Link>
                </div>
            </section>
        </div>
    </div>
</template>

<style scoped>
.settings-card:hover {
    border-color: color-mix(in srgb, #059669 25%, transparent);
    background: linear-gradient(
        to bottom right,
        color-mix(in srgb, #059669 10%, transparent),
        transparent
    );
}

.settings-card:hover .settings-card-icon {
    background: #059669;
}

.settings-card:hover .settings-card-icon :deep(svg) {
    color: white;
}

.settings-card:hover .settings-card-link {
    color: #059669;
    text-decoration: underline;
}
</style>
