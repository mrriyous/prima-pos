<script setup lang="ts">
import { Head, Link, router, useForm } from "@inertiajs/vue3";
import {
    ChevronLeft,
    ChevronRight,
    EllipsisVertical,
    Pencil,
    Plus,
    Save,
    Search,
    Trash2,
} from "@lucide/vue";
import { computed, reactive, ref } from "vue";
import { toast } from "vue-sonner";
import CustomSelect from "@/components/form/CustomSelect.vue";
import InputError from "@/components/form/InputError.vue";
import { Button } from "@/components/ui/button";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog";
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { confirmDialog } from "@/composables/useConfirmDialog";

type CategoryRow = {
    id: number;
    name: string;
    code: string;
    parent_id: number | null;
    parent_name: string | null;
    description: string | null;
    products_count: number;
    children_count: number;
};
type ParentOption = { id: number; name: string; code: string; option_label: string };
type LinkItem = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    categories: {
        data: CategoryRow[];
        links: LinkItem[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: { search?: string; parent?: string | null };
    parentOptions: ParentOption[];
    parentFilterOptions: ParentOption[];
}>();

const filters = reactive({
    search: props.filters.search ?? "",
    parent: props.filters.parent ?? "all",
});
const parentFilterSelectOptions = computed(() => [
    { value: "all", label: "Semua kategori induk" },
    { value: "none", label: "Tanpa kategori induk" },
    ...props.parentFilterOptions.map((category) => ({
        value: String(category.id),
        label: category.option_label,
    })),
]);
const dialogOpen = ref(false);
const selectedCategory = ref<CategoryRow | null>(null);
const form = useForm({ name: "", code: "", parent_id: "", description: "" });
const parentSelectOptions = computed(() => [
    { value: "", label: "Tanpa kategori induk" },
    ...props.parentOptions
        .filter((category) => category.id !== selectedCategory.value?.id)
        .map((category) => ({
            value: String(category.id),
            label: category.option_label,
        })),
]);

defineOptions({
    layout: {
        breadcrumbs: [{ title: "Kategori", href: "/product-categories" }],
    },
});

function isPrevLink(label: string): boolean {
    return /previous|sebelumnya|«/i.test(label);
}
function isNextLink(label: string): boolean {
    return /next|selanjutnya|»/i.test(label);
}
function applyFilters(): void {
    router.get(
        "/product-categories",
        {
            search: filters.search || undefined,
            parent: filters.parent === "all" ? undefined : filters.parent,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
function resetFilters(): void {
    filters.search = "";
    filters.parent = "all";
    applyFilters();
}
function openCreate(): void {
    selectedCategory.value = null;
    form.reset();
    form.clearErrors();
    dialogOpen.value = true;
}
function openEdit(category: CategoryRow): void {
    selectedCategory.value = category;
    form.name = category.name;
    form.code = category.code;
    form.parent_id = category.parent_id ? String(category.parent_id) : "";
    form.description = category.description ?? "";
    form.clearErrors();
    dialogOpen.value = true;
}
function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            dialogOpen.value = false;
            form.reset();
        },
    };
    if (selectedCategory.value) {
        form.put(`/product-categories/${selectedCategory.value.id}`, options);
        return;
    }
    form.post("/product-categories", options);
}
async function deleteCategory(category: CategoryRow): Promise<void> {
    const confirmed = await confirmDialog({
        title: "Hapus kategori?",
        description: `${category.name} akan dihapus dari daftar kategori. Kategori yang masih memiliki produk atau kategori turunan tidak dapat dihapus.`,
        confirmLabel: "Hapus",
        cancelLabel: "Batal",
        variant: "destructive",
    });
    if (!confirmed) return;

    router.delete(`/product-categories/${category.id}`, {
        preserveScroll: true,
        onError: (errors) =>
            toast.error(String(errors.category ?? "Kategori belum dapat dihapus.")),
    });
}
</script>

<template>
    <Head title="Kategori" />
    <main class="app-page">
        <header class="app-page-header sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="app-page-title">Kategori</h1>
                <p class="text-muted-foreground mt-2 max-w-2xl">
                    Susun produk dalam kategori dan kategori turunan agar katalog lebih mudah
                    dicari.
                </p>
            </div>
            <Button @click="openCreate"><Plus />Tambah kategori</Button>
        </header>

        <section class="app-card overflow-hidden">
            <form
                class="app-card-header grid gap-3 md:grid-cols-[minmax(220px,1fr)_240px_auto]"
                @submit.prevent="applyFilters"
            >
                <div class="relative">
                    <Label for="category-search" class="sr-only">Cari</Label>
                    <Search
                        class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                    />
                    <Input
                        id="category-search"
                        v-model="filters.search"
                        class="pl-10"
                        placeholder="Nama, kode, induk, atau deskripsi"
                    />
                </div>
                <div>
                    <Label for="parent-filter" class="sr-only">Kategori Induk</Label>
                    <CustomSelect
                        id="parent-filter"
                        v-model="filters.parent"
                        :options="parentFilterSelectOptions"
                    />
                </div>
                <div class="app-filter-actions">
                    <Button type="submit" size="field">Cari</Button>
                    <Button type="button" size="field" variant="outline" @click="resetFilters"
                        >Reset</Button
                    >
                </div>
            </form>
            <div class="overflow-x-auto">
                <table class="w-full min-w-200 text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-2.5 text-left">Kode</th>
                            <th class="px-5 py-2.5 text-left">Nama Kategori</th>
                            <th class="px-5 py-2.5 text-left">Kategori Induk</th>
                            <th class="px-5 py-2.5 text-left">Deskripsi</th>
                            <th class="px-5 py-2.5 text-right">Jumlah Produk</th>
                            <th class="w-16 px-5 py-2.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="category in categories.data"
                            :key="category.id"
                            class="hover:bg-muted/30 border-t"
                        >
                            <td class="px-5 py-2 font-medium whitespace-nowrap">
                                {{ category.code }}
                            </td>
                            <td class="px-5 py-2 font-medium">{{ category.name }}</td>
                            <td class="text-muted-foreground px-5 py-2">
                                {{ category.parent_name ?? "—" }}
                            </td>
                            <td class="text-muted-foreground max-w-80 px-5 py-2">
                                <p class="truncate">{{ category.description || "—" }}</p>
                            </td>
                            <td class="px-5 py-2 text-right tabular-nums">
                                {{ category.products_count }}
                            </td>
                            <td class="px-5 py-1.5">
                                <div class="flex justify-end">
                                    <DropdownMenu>
                                        <DropdownMenuTrigger as-child>
                                            <Button
                                                variant="ghost"
                                                size="icon-sm"
                                                :aria-label="`Aksi untuk ${category.name}`"
                                                ><EllipsisVertical
                                            /></Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end" class="w-44 rounded-lg">
                                            <DropdownMenuItem
                                                class="cursor-pointer"
                                                @select="openEdit(category)"
                                            >
                                                <Pencil />Edit
                                            </DropdownMenuItem>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem
                                                variant="destructive"
                                                class="cursor-pointer"
                                                @select="deleteCategory(category)"
                                            >
                                                <Trash2 />Hapus
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!categories.data.length">
                            <td colspan="6" class="px-5 py-12 text-center">
                                <p class="font-semibold">Kategori tidak ditemukan</p>
                                <p class="text-muted-foreground mt-1 text-sm">
                                    Ubah filter atau tambahkan kategori baru.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="categories.total"
                class="flex items-center justify-between border-t px-5 py-3"
            >
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ categories.from }}–{{ categories.to }} dari
                    {{ categories.total }} kategori
                </p>
                <div v-if="categories.links.length > 3" class="flex gap-1">
                    <Button
                        v-for="link in categories.links"
                        :key="link.label"
                        as-child
                        variant="outline"
                        size="icon"
                        :disabled="!link.url"
                        :class="link.active && 'border-primary text-primary'"
                    >
                        <Link v-if="link.url" :href="link.url" preserve-scroll>
                            <ChevronLeft v-if="isPrevLink(link.label)" />
                            <ChevronRight v-else-if="isNextLink(link.label)" />
                            <span v-else v-html="link.label" />
                        </Link>
                        <span v-else
                            ><ChevronLeft v-if="isPrevLink(link.label)" /><ChevronRight v-else
                        /></span>
                    </Button>
                </div>
            </div>
        </section>

        <Dialog v-model:open="dialogOpen">
            <DialogContent class="sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{{
                        selectedCategory ? "Ubah kategori" : "Tambah kategori"
                    }}</DialogTitle>
                    <DialogDescription>
                        Kategori induk bersifat opsional dan dapat digunakan untuk menyusun katalog
                        bertingkat.
                    </DialogDescription>
                </DialogHeader>
                <form class="app-form-stack" @submit.prevent="submit">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div class="app-form-field">
                            <Label for="category-name" required>Nama</Label>
                            <Input
                                id="category-name"
                                v-model="form.name"
                                placeholder="Contoh: Minuman dingin"
                                maxlength="100"
                                :aria-invalid="Boolean(form.errors.name)"
                            />
                            <InputError :message="form.errors.name" />
                        </div>
                        <div class="app-form-field">
                            <Label for="category-code" required>Kode</Label>
                            <Input
                                id="category-code"
                                v-model="form.code"
                                class="uppercase"
                                placeholder="Contoh: MND"
                                maxlength="20"
                                :aria-invalid="Boolean(form.errors.code)"
                            />
                            <InputError :message="form.errors.code" />
                        </div>
                    </div>
                    <div class="app-form-field">
                        <Label for="category-parent">Kategori Induk</Label>
                        <CustomSelect
                            id="category-parent"
                            v-model="form.parent_id"
                            :options="parentSelectOptions"
                            placeholder="Tanpa kategori induk"
                        />
                        <InputError :message="form.errors.parent_id" />
                    </div>
                    <div class="app-form-field">
                        <Label for="category-description">Deskripsi</Label>
                        <Textarea
                            id="category-description"
                            v-model="form.description"
                            rows="4"
                            maxlength="1000"
                            placeholder="Jelaskan jenis produk yang termasuk dalam kategori ini."
                            :aria-invalid="Boolean(form.errors.description)"
                        />
                        <InputError :message="form.errors.description" />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="form.processing"
                            @click="dialogOpen = false"
                            >Batal</Button
                        >
                        <Button type="submit" :disabled="form.processing">
                            <Save v-if="selectedCategory" />
                            <Plus v-else />
                            {{
                                form.processing
                                    ? "Menyimpan…"
                                    : selectedCategory
                                      ? "Simpan perubahan"
                                      : "Simpan kategori"
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </main>
</template>
