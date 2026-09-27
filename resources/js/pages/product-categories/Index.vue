<script setup lang="ts">
import { Head, Link, router, useForm } from "@inertiajs/vue3";
import {
    ChevronLeft,
    ChevronRight,
    FolderTree,
    Pencil,
    Plus,
    Save,
    Search,
    Trash,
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
type ParentOption = { id: number; name: string; code: string; parent_label: string };
type LinkItem = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    categories: {
        data: CategoryRow[];
        links: LinkItem[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: { search?: string };
    parentOptions: ParentOption[];
}>();

const filters = reactive({ search: props.filters.search ?? "" });
const dialogOpen = ref(false);
const selectedCategory = ref<CategoryRow | null>(null);
const form = useForm({ name: "", code: "", parent_id: "", description: "" });
const parentSelectOptions = computed(() => [
    { value: "", label: "Tanpa kategori induk" },
    ...props.parentOptions
        .filter((category) => category.id !== selectedCategory.value?.id)
        .map((category) => ({
            value: String(category.id),
            label: category.parent_label,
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
        { search: filters.search || undefined },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
function resetFilters(): void {
    filters.search = "";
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

        <section class="app-card p-5">
            <form
                class="grid gap-4 md:grid-cols-[minmax(220px,1fr)_auto] md:items-end"
                @submit.prevent="applyFilters"
            >
                <div class="app-form-field">
                    <Label for="category-search">Cari</Label>
                    <div class="relative">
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
                </div>
                <div class="app-filter-actions">
                    <Button type="submit" size="field">Cari</Button>
                    <Button type="button" size="field" variant="outline" @click="resetFilters"
                        >Reset</Button
                    >
                </div>
            </form>
        </section>

        <section class="app-card overflow-hidden">
            <div class="app-card-header flex items-center justify-between gap-4">
                <div>
                    <h2 class="font-semibold">Daftar kategori</h2>
                    <p class="text-muted-foreground mt-1 text-sm">
                        {{ categories.total }} kategori aktif
                    </p>
                </div>
                <FolderTree class="text-primary size-5" />
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-225 text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 text-left">Kategori</th>
                            <th class="px-5 py-3 text-left">Kode</th>
                            <th class="px-5 py-3 text-left">Kategori induk</th>
                            <th class="px-5 py-3 text-left">Deskripsi</th>
                            <th class="px-5 py-3 text-left">Isi</th>
                            <th class="px-5 py-3 text-right">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="category in categories.data"
                            :key="category.id"
                            class="hover:bg-muted/30 border-t align-top"
                        >
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-3">
                                    <div
                                        class="bg-primary/10 text-primary flex size-9 shrink-0 items-center justify-center rounded-lg"
                                    >
                                        <FolderTree class="size-4" />
                                    </div>
                                    <p class="font-semibold">{{ category.name }}</p>
                                </div>
                            </td>
                            <td class="px-5 py-4">
                                <span
                                    class="border-primary/20 bg-primary/5 text-primary rounded-full border px-2.5 py-1 text-xs font-semibold tracking-wide"
                                    >{{ category.code }}</span
                                >
                            </td>
                            <td class="text-muted-foreground px-5 py-4">
                                {{ category.parent_name ?? "—" }}
                            </td>
                            <td class="text-muted-foreground max-w-80 px-5 py-4">
                                <p class="line-clamp-2 leading-5">
                                    {{ category.description || "—" }}
                                </p>
                            </td>
                            <td class="text-muted-foreground px-5 py-4">
                                <p>{{ category.products_count }} produk</p>
                                <p v-if="category.children_count" class="mt-1 text-xs">
                                    {{ category.children_count }} kategori turunan
                                </p>
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex justify-end gap-2">
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        :aria-label="`Ubah ${category.name}`"
                                        @click="openEdit(category)"
                                        ><Pencil
                                    /></Button>
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        class="border-destructive/30 text-destructive"
                                        :aria-label="`Hapus ${category.name}`"
                                        @click="deleteCategory(category)"
                                        ><Trash
                                    /></Button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!categories.data.length">
                            <td colspan="6" class="px-5 py-16 text-center">
                                <FolderTree class="text-muted-foreground mx-auto size-8" />
                                <p class="mt-3 font-semibold">Kategori tidak ditemukan</p>
                                <p class="text-muted-foreground mt-1 text-sm">
                                    Ubah pencarian atau tambahkan kategori baru.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="categories.links.length > 3"
                class="flex items-center justify-between border-t px-5 py-4"
            >
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ categories.from }}–{{ categories.to }} dari
                    {{ categories.total }}
                </p>
                <div class="flex gap-1">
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
                        <Label for="category-parent">Kategori induk</Label>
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
