<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, Save, Search } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Option = { id: number; name: string };
type Product = Option & {
    sku: string;
    product_category_id: number | null;
    location_ids: number[];
};
type Cashier = Option & { location_ids: number[] };
type Plan = {
    location_id: number;
    cashier_ids: number[];
    assignments: Array<{ cashier_id: number; product_ids: number[] }>;
};
type Campaign = {
    id: number;
    number: string;
    name: string;
    notes: string | null;
    scope_type: string;
    include_subcategories: boolean;
    scope_data: {
        location_ids: number[];
        category_ids: number[];
        product_ids: number[];
    };
    assignment_mode: string;
    assignment_plan: Plan[] | null;
    scheduled_at: string | null;
};

const props = defineProps<{
    locations: Option[];
    categories: Array<Option & { parent_id: number | null }>;
    products: Product[];
    cashiers: Cashier[];
    campaign?: Campaign;
}>();
const existing = props.campaign;
const productSearch = ref('');
const productView = ref<'all' | 'selected'>('all');
const productPage = ref(1);
const productsPerPage = 10;
const manualSearch = reactive<Record<number, string>>({});
const manualPage = reactive<Record<number, number>>({});
const form = useForm({
    name: existing?.name || '',
    notes: existing?.notes || '',
    location_ids: existing?.scope_data.location_ids || [],
    scope_type: existing?.scope_type || 'all',
    category_ids: existing?.scope_data.category_ids || [],
    product_ids: existing?.scope_data.product_ids || [],
    include_subcategories: existing?.include_subcategories || false,
    assignment_mode: existing?.assignment_mode || 'automatic',
    assignment_plan: existing?.assignment_plan || ([] as Plan[]),
    scheduled_at: existing?.scheduled_at?.slice(0, 16) || '',
});
const scopedProducts = computed(() => {
    if (form.scope_type === 'products')
        return props.products.filter((item) =>
            form.product_ids.includes(item.id),
        );
    if (form.scope_type === 'categories') {
        const categoryIds = [...form.category_ids];
        if (form.include_subcategories) {
            let added = true;
            while (added) {
                added = false;
                for (const category of props.categories) {
                    if (
                        category.parent_id !== null &&
                        categoryIds.includes(category.parent_id) &&
                        !categoryIds.includes(category.id)
                    ) {
                        categoryIds.push(category.id);
                        added = true;
                    }
                }
            }
        }
        return props.products.filter(
            (item) =>
                item.product_category_id !== null &&
                categoryIds.includes(item.product_category_id),
        );
    }
    return props.products;
});
const filteredProductOptions = computed(() => {
    const query = productSearch.value.trim().toLocaleLowerCase('id');
    return props.products.filter((product) => {
        if (
            productView.value === 'selected' &&
            !form.product_ids.includes(product.id)
        )
            return false;
        return (
            query === '' ||
            product.name.toLocaleLowerCase('id').includes(query) ||
            product.sku.toLocaleLowerCase('id').includes(query)
        );
    });
});
const productPageCount = computed(() =>
    Math.max(
        1,
        Math.ceil(filteredProductOptions.value.length / productsPerPage),
    ),
);
const visibleProductOptions = computed(() =>
    filteredProductOptions.value.slice(
        (productPage.value - 1) * productsPerPage,
        productPage.value * productsPerPage,
    ),
);
const unselectedFilteredCount = computed(
    () =>
        filteredProductOptions.value.filter(
            (product) => !form.product_ids.includes(product.id),
        ).length,
);
watch([productSearch, productView], () => {
    productPage.value = 1;
});
watch(productPageCount, (count) => {
    if (productPage.value > count) productPage.value = count;
});
function syncPlans(): void {
    form.assignment_plan = form.location_ids.map((locationId) => {
        const old = form.assignment_plan.find(
            (item) => item.location_id === locationId,
        );
        return (
            old || { location_id: locationId, cashier_ids: [], assignments: [] }
        );
    });
}
watch(() => form.location_ids.slice(), syncPlans);
function eligible(plan: Plan): Cashier[] {
    return props.cashiers.filter((cashier) =>
        cashier.location_ids.includes(plan.location_id),
    );
}
function productsFor(locationId: number): Product[] {
    return scopedProducts.value.filter((product) =>
        product.location_ids.includes(locationId),
    );
}
function toggle(list: number[], id: number): void {
    const index = list.indexOf(id);
    if (index < 0) {
        list.push(id);
        return;
    }
    list.splice(index, 1);
}
function selectFilteredProducts(): void {
    const selected = new Set(form.product_ids);
    for (const product of filteredProductOptions.value)
        selected.add(product.id);
    form.product_ids = [...selected];
}
function clearSelectedProducts(): void {
    form.product_ids = [];
}
function syncManual(plan: Plan): void {
    plan.assignments = plan.cashier_ids.map(
        (cashierId) =>
            plan.assignments.find((item) => item.cashier_id === cashierId) || {
                cashier_id: cashierId,
                product_ids: [],
            },
    );
}
watch(
    [
        () => form.scope_type,
        () => form.include_subcategories,
        () => form.category_ids.slice(),
        () => form.product_ids.slice(),
    ],
    () => {
        for (const plan of form.assignment_plan) {
            const allowed = new Set(
                productsFor(plan.location_id).map((product) => product.id),
            );
            for (const assignment of plan.assignments)
                assignment.product_ids = assignment.product_ids.filter((id) =>
                    allowed.has(id),
                );
        }
    },
);
function assignedCashier(plan: Plan, productId: number): number {
    return (
        plan.assignments.find((assignment) =>
            assignment.product_ids.includes(productId),
        )?.cashier_id || 0
    );
}
function assignProduct(plan: Plan, productId: number, cashierId: number): void {
    for (const assignment of plan.assignments) {
        const index = assignment.product_ids.indexOf(productId);
        if (index >= 0) assignment.product_ids.splice(index, 1);
    }
    if (cashierId)
        plan.assignments
            .find((assignment) => assignment.cashier_id === cashierId)
            ?.product_ids.push(productId);
}
function filteredManualProducts(plan: Plan): Product[] {
    const query = (manualSearch[plan.location_id] || '')
        .trim()
        .toLocaleLowerCase('id');
    return productsFor(plan.location_id).filter(
        (product) =>
            query === '' ||
            product.name.toLocaleLowerCase('id').includes(query) ||
            product.sku.toLocaleLowerCase('id').includes(query),
    );
}
function manualPageCount(plan: Plan): number {
    return Math.max(
        1,
        Math.ceil(filteredManualProducts(plan).length / productsPerPage),
    );
}
function visibleManualProducts(plan: Plan): Product[] {
    const page = Math.min(
        manualPage[plan.location_id] || 1,
        manualPageCount(plan),
    );
    return filteredManualProducts(plan).slice(
        (page - 1) * productsPerPage,
        page * productsPerPage,
    );
}
function setManualSearch(plan: Plan, value: string): void {
    manualSearch[plan.location_id] = value;
    manualPage[plan.location_id] = 1;
}
function manualAssignedCount(plan: Plan): number {
    return new Set(
        plan.assignments.flatMap((assignment) => assignment.product_ids),
    ).size;
}
function submit(): void {
    form.transform((data) => ({
        ...data,
        scheduled_at: data.scheduled_at || null,
    })).submit(
        existing ? 'put' : 'post',
        existing
            ? `/inventory/stock-opnames/${existing.number}`
            : '/inventory/stock-opnames',
    );
}
syncPlans();
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Inventory', href: '/inventory' },
            { title: 'Stock Opname', href: '/inventory/stock-opnames' },
            { title: 'Campaign', href: '#' },
        ],
    },
});
</script>

<template>
    <Head
        :title="
            existing ? 'Edit Campaign Stock Opname' : 'Buat Campaign Stock Opname'
        "
    />
    <main class="app-page">
        <header class="app-page-header">
            <h1 class="app-page-title">
                {{
                    existing
                        ? 'Edit Campaign Stock Opname'
                        : 'Buat Campaign Stock Opname'
                }}
            </h1>
            <p class="text-muted-foreground mt-2">
                Tentukan lokasi, cakupan produk, dan pembagian kasir sebelum
                dipublikasikan.
            </p>
        </header>
        <form class="app-card divide-y" @submit.prevent="submit">
            <section class="app-card-body flex flex-col gap-5">
                <div>
                    <h2 class="font-semibold">Informasi campaign</h2>
                    <p class="text-muted-foreground mt-1 text-sm">
                        Nama, jadwal, dan instruksi yang akan dilihat oleh
                        petugas.
                    </p>
                </div>
                <div class="grid gap-5 md:grid-cols-2">
                    <div class="app-form-field">
                        <Label for="name" required>Nama campaign</Label
                        ><Input
                            id="name"
                            v-model="form.name"
                            placeholder="Stock Opname Oktober 2026"
                        />
                    </div>
                    <div class="app-form-field">
                        <Label for="scheduled">Tanggal terjadwal</Label
                        ><Input
                            id="scheduled"
                            v-model="form.scheduled_at"
                            type="datetime-local"
                        />
                    </div>
                    <div class="app-form-field md:col-span-2">
                        <Label for="notes">Instruksi</Label
                        ><textarea
                            id="notes"
                            v-model="form.notes"
                            class="border-input min-h-24 w-full rounded-md border bg-transparent p-3 text-sm"
                        />
                    </div>
                </div>
            </section>

            <section class="app-card-body flex flex-col gap-5">
                <div>
                    <h2 class="font-semibold">Lokasi</h2>
                    <p class="text-muted-foreground mt-1 text-sm">
                        Pilih satu atau beberapa lokasi yang akan menjalankan
                        Stock Opname.
                    </p>
                </div>
                <div class="grid gap-2 md:grid-cols-3">
                    <label
                        v-for="location in locations"
                        :key="location.id"
                        class="flex items-center gap-2 rounded-lg border p-3"
                        ><input
                            type="checkbox"
                            :checked="form.location_ids.includes(location.id)"
                            @change="toggle(form.location_ids, location.id)"
                        />{{ location.name }}</label
                    >
                </div>
            </section>

            <section class="app-card-body flex flex-col gap-5">
                <div>
                    <h2 class="font-semibold">Cakupan produk</h2>
                    <p class="text-muted-foreground mt-1 text-sm">
                        Tentukan produk yang perlu dihitung pada setiap lokasi.
                    </p>
                </div>
                <div class="flex flex-wrap gap-5">
                    <label
                        v-for="scope in [
                            ['all', 'Semua produk'],
                            ['categories', 'Kategori'],
                            ['products', 'Produk terpilih'],
                        ]"
                        :key="scope[0]"
                        class="flex items-center gap-2"
                        ><input
                            v-model="form.scope_type"
                            type="radio"
                            :value="scope[0]"
                        />{{ scope[1] }}</label
                    >
                </div>
                <div
                    v-if="form.scope_type === 'categories'"
                    class="grid max-h-64 gap-2 overflow-auto md:grid-cols-3"
                >
                    <label
                        v-for="category in categories"
                        :key="category.id"
                        class="flex items-center gap-2 rounded border p-2"
                        ><input
                            type="checkbox"
                            :checked="form.category_ids.includes(category.id)"
                            @change="toggle(form.category_ids, category.id)"
                        />{{ category.name }}</label
                    ><label class="col-span-full flex items-center gap-2"
                        ><input
                            v-model="form.include_subcategories"
                            type="checkbox"
                        />Sertakan subkategori</label
                    >
                </div>
                <div
                    v-if="form.scope_type === 'products'"
                    class="overflow-hidden rounded-lg border"
                >
                    <div
                        class="flex flex-col gap-3 border-b p-3 lg:flex-row lg:items-center lg:justify-between"
                    >
                        <div class="relative min-w-0 flex-1 lg:max-w-md">
                            <Search
                                class="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2"
                            />
                            <Input
                                v-model="productSearch"
                                class="pl-9"
                                placeholder="Cari nama atau SKU produk"
                            />
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                size="sm"
                                :variant="
                                    productView === 'all'
                                        ? 'default'
                                        : 'outline'
                                "
                                @click="productView = 'all'"
                                >Semua</Button
                            >
                            <Button
                                type="button"
                                size="sm"
                                :variant="
                                    productView === 'selected'
                                        ? 'default'
                                        : 'outline'
                                "
                                @click="productView = 'selected'"
                                >Terpilih ({{
                                    form.product_ids.length
                                }})</Button
                            >
                            <Button
                                v-if="
                                    productView === 'all' &&
                                    unselectedFilteredCount
                                "
                                type="button"
                                size="sm"
                                variant="outline"
                                @click="selectFilteredProducts"
                                >Pilih semua hasil ({{
                                    filteredProductOptions.length
                                }})</Button
                            >
                            <Button
                                v-if="form.product_ids.length"
                                type="button"
                                size="sm"
                                variant="outline"
                                class="text-destructive"
                                @click="clearSelectedProducts"
                                >Kosongkan</Button
                            >
                        </div>
                    </div>
                    <div class="max-h-144 divide-y overflow-y-auto">
                        <label
                            v-for="product in visibleProductOptions"
                            :key="product.id"
                            class="hover:bg-muted/40 flex cursor-pointer items-center gap-3 px-4 py-3"
                        >
                            <input
                                type="checkbox"
                                :checked="form.product_ids.includes(product.id)"
                                @change="toggle(form.product_ids, product.id)"
                            />
                            <span class="min-w-0 flex-1"
                                ><span class="block truncate font-medium">{{
                                    product.name
                                }}</span
                                ><span
                                    class="text-muted-foreground block text-sm"
                                    >{{ product.sku }}</span
                                ></span
                            >
                            <span
                                v-if="form.location_ids.length"
                                class="text-muted-foreground shrink-0 text-xs"
                                >{{
                                    product.location_ids.filter((id) =>
                                        form.location_ids.includes(id),
                                    ).length
                                }}/{{ form.location_ids.length }} lokasi</span
                            >
                        </label>
                        <div
                            v-if="!visibleProductOptions.length"
                            class="text-muted-foreground px-4 py-10 text-center text-sm"
                        >
                            {{
                                productView === 'selected'
                                    ? 'Belum ada produk terpilih.'
                                    : 'Produk tidak ditemukan.'
                            }}
                        </div>
                    </div>
                    <div
                        class="flex items-center justify-between border-t px-3 py-2 text-sm"
                    >
                        <span class="text-muted-foreground"
                            >{{ filteredProductOptions.length }} hasil · halaman
                            {{ productPage }} dari {{ productPageCount }}</span
                        >
                        <div class="flex gap-1">
                            <Button
                                type="button"
                                size="icon"
                                variant="outline"
                                :disabled="productPage <= 1"
                                aria-label="Halaman sebelumnya"
                                @click="productPage--"
                                ><ChevronLeft class="size-4"
                            /></Button>
                            <Button
                                type="button"
                                size="icon"
                                variant="outline"
                                :disabled="productPage >= productPageCount"
                                aria-label="Halaman berikutnya"
                                @click="productPage++"
                                ><ChevronRight class="size-4"
                            /></Button>
                        </div>
                    </div>
                </div>
                <div
                    class="text-muted-foreground mt-3 flex flex-wrap gap-4 text-sm"
                >
                    <span
                        v-for="locationId in form.location_ids"
                        :key="locationId"
                        >{{
                            locations.find((item) => item.id === locationId)
                                ?.name
                        }}: {{ productsFor(locationId).length }} produk</span
                    >
                </div>
                <p class="text-muted-foreground mt-1 text-sm">
                    Produk dengan stok 0 tetap disertakan jika terdaftar di
                    lokasi. Produk dan konversi satuan dibekukan saat publish.
                </p>
            </section>

            <section class="app-card-body flex flex-col gap-5">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="font-semibold">Penugasan kasir</h2>
                        <p class="text-muted-foreground mt-1 text-sm">
                            Pilih petugas dan cara pembagian produk untuk setiap
                            lokasi.
                        </p>
                    </div>
                    <div class="flex gap-4">
                        <label class="flex gap-2"
                            ><input
                                v-model="form.assignment_mode"
                                type="radio"
                                value="automatic"
                            />Otomatis</label
                        ><label class="flex gap-2"
                            ><input
                                v-model="form.assignment_mode"
                                type="radio"
                                value="manual"
                            />Manual</label
                        >
                    </div>
                </div>
                <div
                    v-for="plan in form.assignment_plan"
                    :key="plan.location_id"
                    class="rounded-lg border p-4"
                >
                    <h3 class="font-medium">
                        {{
                            locations.find(
                                (item) => item.id === plan.location_id,
                            )?.name
                        }}
                    </h3>
                    <div class="mt-3 flex flex-wrap gap-3">
                        <label
                            v-for="cashier in eligible(plan)"
                            :key="cashier.id"
                            class="flex items-center gap-2"
                            ><input
                                type="checkbox"
                                :checked="plan.cashier_ids.includes(cashier.id)"
                                @change="
                                    toggle(plan.cashier_ids, cashier.id);
                                    syncManual(plan);
                                "
                            />{{ cashier.name }}</label
                        >
                    </div>
                    <div
                        v-if="
                            form.assignment_mode === 'manual' &&
                            plan.cashier_ids.length
                        "
                        class="mt-4 overflow-hidden rounded-lg border"
                    >
                        <div
                            class="flex flex-col gap-3 border-b p-3 md:flex-row md:items-center md:justify-between"
                        >
                            <div class="relative w-full md:max-w-sm">
                                <Search
                                    class="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2"
                                />
                                <Input
                                    :model-value="
                                        manualSearch[plan.location_id] || ''
                                    "
                                    class="pl-9"
                                    placeholder="Cari produk untuk dibagikan"
                                    @update:model-value="
                                        setManualSearch(plan, String($event))
                                    "
                                />
                            </div>
                            <p class="text-muted-foreground text-sm">
                                {{ manualAssignedCount(plan) }} dari
                                {{ productsFor(plan.location_id).length }}
                                produk sudah dibagikan
                            </p>
                        </div>
                        <div class="max-h-144 divide-y overflow-y-auto">
                            <div
                                v-for="product in visibleManualProducts(plan)"
                                :key="product.id"
                                class="grid gap-2 px-4 py-3 md:grid-cols-[minmax(0,1fr)_16rem] md:items-center"
                            >
                                <div class="min-w-0">
                                    <p class="truncate font-medium">
                                        {{ product.name }}
                                    </p>
                                    <p class="text-muted-foreground text-sm">
                                        {{ product.sku }}
                                    </p>
                                </div>
                                <select
                                    class="border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                                    :value="assignedCashier(plan, product.id)"
                                    @change="
                                        assignProduct(
                                            plan,
                                            product.id,
                                            Number(
                                                (
                                                    $event.target as HTMLSelectElement
                                                ).value,
                                            ),
                                        )
                                    "
                                >
                                    <option :value="0">Belum ditugaskan</option>
                                    <option
                                        v-for="cashierId in plan.cashier_ids"
                                        :key="cashierId"
                                        :value="cashierId"
                                    >
                                        {{
                                            cashiers.find(
                                                (item) => item.id === cashierId,
                                            )?.name
                                        }}
                                    </option>
                                </select>
                            </div>
                            <div
                                v-if="!visibleManualProducts(plan).length"
                                class="text-muted-foreground px-4 py-10 text-center text-sm"
                            >
                                Produk tidak ditemukan.
                            </div>
                        </div>
                        <div
                            class="flex items-center justify-between border-t px-3 py-2 text-sm"
                        >
                            <span class="text-muted-foreground"
                                >{{ filteredManualProducts(plan).length }} hasil
                                · halaman
                                {{
                                    Math.min(
                                        manualPage[plan.location_id] || 1,
                                        manualPageCount(plan),
                                    )
                                }}
                                dari {{ manualPageCount(plan) }}</span
                            >
                            <div class="flex gap-1">
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="outline"
                                    :disabled="
                                        (manualPage[plan.location_id] || 1) <= 1
                                    "
                                    aria-label="Halaman sebelumnya"
                                    @click="
                                        manualPage[plan.location_id] =
                                            (manualPage[plan.location_id] ||
                                                1) - 1
                                    "
                                    ><ChevronLeft class="size-4"
                                /></Button>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="outline"
                                    :disabled="
                                        (manualPage[plan.location_id] || 1) >=
                                        manualPageCount(plan)
                                    "
                                    aria-label="Halaman berikutnya"
                                    @click="
                                        manualPage[plan.location_id] =
                                            (manualPage[plan.location_id] ||
                                                1) + 1
                                    "
                                    ><ChevronRight class="size-4"
                                /></Button>
                            </div>
                        </div>
                    </div>
                    <p
                        v-else-if="form.assignment_mode === 'manual'"
                        class="text-muted-foreground mt-3 text-sm"
                    >
                        Pilih kasir terlebih dahulu untuk membagikan produk.
                    </p>
                    <p v-else class="text-muted-foreground mt-3 text-sm">
                        Produk dibagi bergiliran dan seimbang berdasarkan jumlah
                        produk.
                    </p>
                </div>
            </section>
            <div
                class="app-card-body flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <p
                    v-if="Object.keys(form.errors).length"
                    class="text-destructive text-sm"
                >
                    Periksa kembali kolom wajib dan pembagian produk.
                </p>
                <span v-else />
                <div class="flex justify-end gap-2">
                    <Button variant="outline" as-child
                        ><Link href="/inventory/stock-opnames"
                            >Batal</Link
                        ></Button
                    >
                    <Button type="submit" :disabled="form.processing">
                        <Save class="size-4" />
                        {{ form.processing ? 'Menyimpan…' : 'Simpan Campaign' }}
                    </Button>
                </div>
            </div>
        </form>
    </main>
</template>
