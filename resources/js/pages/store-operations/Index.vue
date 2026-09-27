<script setup lang="ts">
import { Head, router } from "@inertiajs/vue3";
import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import { toast } from "vue-sonner";
import InputError from "@/components/form/InputError.vue";
import { Button } from "@/components/ui/button";
import { CurrencyInput } from "@/components/ui/currency-input";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { notifySuccess } from "@/lib/notify";
import { errorMessage, validationErrors } from "@/services/api";
import {
    addCashMovement,
    closeShift,
    openShift as openCashierShift,
    type CashMovementType,
} from "@/services/api/storeOperations";

type Movement = {
    id: number;
    type: CashMovementType;
    amount_formatted: string;
    reason: string;
    occurred_at_formatted: string;
};
type Shift = {
    cashier_name: string;
    pos_machine_name: string;
    opening_balance: number;
    opening_balance_formatted: string;
    cash_in_total: number;
    cash_in_total_formatted: string;
    cash_out_total: number;
    cash_out_total_formatted: string;
    cash_returns_total: number;
    cash_returns_total_formatted: string;
    net_sales_formatted: string;
    cash_sales_formatted: string;
    non_cash_sales_formatted: string;
    sale_count: number;
    expected_balance: number | null;
    expected_balance_formatted: string | null;
    opened_at_formatted: string;
    opened_at_iso: string;
    movements: Movement[];
};
type Context = {
    branch_name: string;
    pos_machine_name: string;
    pos_machine_code: string;
    cashier_name: string;
    machine_available: boolean;
    blocking_operator: string | null;
};

const props = defineProps<{
    openShift: Shift | null;
    shiftHistory: Shift[];
    context: Context;
}>();

const openingBalance = ref<number | null>(null);
const counted = ref<number | null>(null);
const notes = ref("");
const closing = ref(false);
const movementType = ref<CashMovementType>("cash_in");
const movementAmount = ref<number | null>(null);
const movementReason = ref("");
const errors = ref<Record<string, string>>({});
const processing = ref(false);
const now = ref(Date.now());
let timer: ReturnType<typeof setInterval> | undefined;

const duration = computed(() => {
    if (!props.openShift) {
        return null;
    }
    const opened = new Date(props.openShift.opened_at_iso).getTime();
    const minutes = Math.max(0, Math.floor((now.value - opened) / 60000));
    const hours = Math.floor(minutes / 60);
    return hours > 0 ? `${hours}j ${minutes % 60}m` : `${minutes} menit`;
});
const expected = computed(() => props.openShift?.expected_balance ?? 0);
const difference = computed(() => Number(counted.value ?? 0) - expected.value);
const hasDiscrepancy = computed(() => counted.value !== null && Math.round(difference.value) !== 0);
const differenceLabel = computed(() => {
    if (counted.value === null) return null;
    if (!hasDiscrepancy.value) return "Pas";
    const amount = formatRp(Math.abs(difference.value));

    return difference.value < 0 ? `Kurang ${amount}` : `Lebih ${amount}`;
});
const kasRows = computed(() => {
    const shift = props.openShift;
    if (!shift) return [];

    const rows: Array<{ label: string; value: string }> = [
        { label: "Saldo awal", value: shift.opening_balance_formatted },
        { label: "Penjualan tunai", value: `+ ${shift.cash_sales_formatted}` },
    ];
    if (shift.cash_in_total > 0) {
        rows.push({
            label: "Kas masuk",
            value: `+ ${shift.cash_in_total_formatted}`,
        });
    }
    if (shift.cash_out_total > 0) {
        rows.push({
            label: "Kas keluar",
            value: `− ${shift.cash_out_total_formatted}`,
        });
    }
    if (shift.cash_returns_total > 0) {
        rows.push({
            label: "Retur tunai",
            value: `− ${shift.cash_returns_total_formatted}`,
        });
    }

    return rows;
});
const canClose = computed(
    () => counted.value !== null && (!hasDiscrepancy.value || notes.value.trim().length > 0),
);

function formatRp(value: number): string {
    return `Rp ${Math.round(value).toLocaleString("id-ID")}`;
}

onMounted(() => {
    timer = setInterval(() => (now.value = Date.now()), 30000);
});
onBeforeUnmount(() => {
    if (timer) {
        clearInterval(timer);
    }
});

async function submitOpen(): Promise<void> {
    if (openingBalance.value === null || !props.context.machine_available) {
        return;
    }
    processing.value = true;
    errors.value = {};
    try {
        await openCashierShift(Number(openingBalance.value));
        notifySuccess("Shift dibuka.");
        router.reload();
    } catch (error) {
        errors.value = validationErrors(error);
        toast.error(errorMessage(error, "Shift belum dapat dibuka."));
    } finally {
        processing.value = false;
    }
}

async function submitMovement(): Promise<void> {
    processing.value = true;
    errors.value = {};
    try {
        await addCashMovement({
            type: movementType.value,
            amount: Number(movementAmount.value),
            reason: movementReason.value,
        });
        notifySuccess("Kas tercatat.");
        movementAmount.value = null;
        movementReason.value = "";
        router.reload();
    } catch (error) {
        errors.value = validationErrors(error);
        toast.error(errorMessage(error, "Kas belum tercatat."));
    } finally {
        processing.value = false;
    }
}

async function submitClose(): Promise<void> {
    if (!canClose.value) {
        return;
    }
    processing.value = true;
    errors.value = {};
    try {
        await closeShift({
            closing_counted_balance: Number(counted.value),
            closing_notes: notes.value,
        });
        notifySuccess("Shift ditutup.");
        closing.value = false;
        router.reload();
    } catch (error) {
        errors.value = validationErrors(error);
        toast.error(errorMessage(error, "Shift belum dapat ditutup."));
    } finally {
        processing.value = false;
    }
}

defineOptions({
    layout: { breadcrumbs: [{ title: "Shift", href: "/store-operations" }] },
});
</script>

<template>
    <Head :title="openShift ? 'Shift aktif' : 'Buka Shift'" />
    <main class="flex min-h-[calc(100svh-4rem)] flex-col items-center px-4 py-8 sm:px-6">
        <form
            v-if="!openShift"
            class="bg-card w-full max-w-md rounded-2xl border p-6 shadow-sm sm:p-8"
            @submit.prevent="submitOpen"
        >
            <p class="text-muted-foreground text-sm">
                {{ context.branch_name }} · {{ context.pos_machine_code }}
            </p>
            <h1 class="mt-2 text-3xl font-semibold tracking-tight">Buka Shift</h1>
            <p class="text-muted-foreground mt-2 text-sm">
                {{ context.cashier_name }}
            </p>

            <section class="mt-6 rounded-xl border p-4">
                <h2 class="text-sm font-semibold">Mesin ini</h2>
                <dl class="mt-3 space-y-2.5 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted-foreground">Toko</dt>
                        <dd class="text-right font-medium">
                            {{ context.branch_name }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted-foreground">Mesin</dt>
                        <dd class="text-right font-medium">
                            {{ context.pos_machine_code }} ·
                            {{ context.pos_machine_name }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted-foreground">Kasir</dt>
                        <dd class="text-right font-medium">
                            {{ context.cashier_name }}
                        </dd>
                    </div>
                </dl>
            </section>

            <p
                v-if="!context.machine_available"
                class="mt-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900"
            >
                {{ context.blocking_operator }} masih memakai mesin ini. Tutup Shift mereka dulu,
                atau pilih mesin lain saat masuk.
            </p>

            <div v-else class="app-form-field mt-6">
                <Label for="opening-balance" class="text-base" required>Saldo awal</Label>
                <p class="text-muted-foreground mb-2 text-xs">
                    Jumlah kas di mesin saat Shift dimulai. Jadi titik acuan Kas sistem.
                </p>
                <CurrencyInput
                    id="opening-balance"
                    v-model="openingBalance"
                    placeholder="0"
                    autofocus
                    class="h-14"
                    input-class="text-2xl font-semibold"
                />
                <InputError :message="errors.opening_balance" />
            </div>

            <Button
                type="submit"
                class="mt-8 h-12 w-full text-base"
                :disabled="processing || openingBalance === null || !context.machine_available"
            >
                {{ processing ? "Membuka…" : "Buka Shift" }}
            </Button>
        </form>

        <form
            v-else-if="closing && openShift"
            class="bg-card w-full max-w-md rounded-2xl border p-6 shadow-sm sm:p-8"
            @submit.prevent="submitClose"
        >
            <p class="text-muted-foreground text-sm">
                {{ openShift.pos_machine_name }} · {{ duration }}
            </p>
            <h1 class="mt-2 text-3xl font-semibold tracking-tight">Tutup Shift</h1>
            <p class="text-muted-foreground mt-2 text-sm">
                {{ openShift.cashier_name }}
            </p>

            <section class="mt-6 rounded-xl border p-4">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 class="text-sm font-semibold">Penjualan</h2>
                    <p class="text-muted-foreground text-xs">
                        {{ openShift.sale_count }} transaksi
                    </p>
                </div>
                <dl class="mt-3 space-y-2.5 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted-foreground">Total</dt>
                        <dd class="font-semibold">
                            {{ openShift.net_sales_formatted }}
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-4">
                        <dt>
                            <span>Tunai</span>
                            <span class="text-muted-foreground mt-0.5 block text-xs"
                                >Masuk kas</span
                            >
                        </dt>
                        <dd class="font-semibold">
                            {{ openShift.cash_sales_formatted }}
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-4">
                        <dt>
                            <span>Non-tunai</span>
                            <span class="text-muted-foreground mt-0.5 block text-xs"
                                >QRIS / transfer, tidak dihitung</span
                            >
                        </dt>
                        <dd class="font-semibold">
                            {{ openShift.non_cash_sales_formatted }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section class="mt-3 rounded-xl border p-4">
                <h2 class="text-sm font-semibold">Kas sistem</h2>
                <p class="text-muted-foreground mt-1 text-xs">
                    Cocokkan hitungan kas dengan angka ini.
                </p>
                <dl class="mt-3 space-y-2.5 text-sm">
                    <div v-for="row in kasRows" :key="row.label" class="flex justify-between gap-4">
                        <dt class="text-muted-foreground">{{ row.label }}</dt>
                        <dd>{{ row.value }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 border-t pt-2.5 font-semibold">
                        <dt>Kas sistem</dt>
                        <dd class="text-primary">
                            {{ openShift.expected_balance_formatted }}
                        </dd>
                    </div>
                </dl>
            </section>

            <div class="app-form-field mt-8">
                <Label for="counted-balance" class="text-base" required>Hitung tutup</Label>
                <p class="text-muted-foreground mb-2 text-xs">Jumlah kas yang dihitung sekarang.</p>
                <CurrencyInput
                    id="counted-balance"
                    v-model="counted"
                    placeholder="0"
                    autofocus
                    class="h-14"
                    input-class="text-2xl font-semibold"
                />
                <InputError :message="errors.closing_counted_balance" />
            </div>

            <div
                v-if="counted !== null"
                class="mt-6 rounded-xl p-4"
                :class="hasDiscrepancy ? 'bg-amber-50' : 'bg-emerald-50/80'"
            >
                <div class="flex items-baseline justify-between gap-4">
                    <p class="text-muted-foreground text-xs">Selisih</p>
                    <p
                        class="text-lg font-semibold"
                        :class="hasDiscrepancy ? 'text-amber-800' : 'text-primary'"
                    >
                        {{ differenceLabel }}
                    </p>
                </div>
                <p class="text-muted-foreground mt-2 text-xs">
                    Kas sistem {{ openShift.expected_balance_formatted }} · Hitung tutup
                    {{ formatRp(Number(counted)) }}
                </p>
            </div>

            <div v-if="hasDiscrepancy" class="app-form-field mt-5">
                <Label for="closing-notes" required>Keterangan selisih</Label>
                <Input id="closing-notes" v-model="notes" placeholder="Contoh: salah kembalian" />
                <InputError :message="errors.closing_notes" />
            </div>

            <div class="mt-8 flex gap-3">
                <Button
                    type="button"
                    variant="outline"
                    class="h-12 flex-1"
                    @click="closing = false"
                >
                    Batal
                </Button>
                <Button type="submit" class="h-12 flex-1" :disabled="processing || !canClose">
                    {{ processing ? "Menutup…" : "Tutup Shift" }}
                </Button>
            </div>
        </form>

        <div v-else-if="openShift" class="flex w-full max-w-2xl flex-col gap-6">
            <header class="flex items-end justify-between gap-4">
                <div>
                    <p class="text-primary text-sm font-semibold">Shift aktif · {{ duration }}</p>
                    <h1 class="mt-1 text-3xl font-semibold tracking-tight">
                        {{ openShift.cashier_name }}
                    </h1>
                    <p class="text-muted-foreground mt-1 text-sm">
                        {{ openShift.pos_machine_name }} · mulai
                        {{ openShift.opened_at_formatted }}
                    </p>
                </div>
                <Button class="h-11 shrink-0" @click="closing = true">Tutup Shift</Button>
            </header>

            <section class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <article class="bg-card rounded-xl border p-4">
                    <p class="text-muted-foreground text-xs">Saldo awal</p>
                    <p class="mt-2 text-lg font-semibold">
                        {{ openShift.opening_balance_formatted }}
                    </p>
                </article>
                <article class="bg-card rounded-xl border p-4">
                    <p class="text-muted-foreground text-xs">Penjualan</p>
                    <p class="mt-2 text-lg font-semibold">
                        {{ openShift.net_sales_formatted }}
                    </p>
                </article>
                <article class="bg-card rounded-xl border p-4">
                    <p class="text-muted-foreground text-xs">Tunai</p>
                    <p class="mt-2 text-lg font-semibold">
                        {{ openShift.cash_sales_formatted }}
                    </p>
                </article>
                <article class="bg-card rounded-xl border p-4">
                    <p class="text-muted-foreground text-xs">Kas sistem</p>
                    <p class="mt-2 text-lg font-semibold">
                        {{ openShift.expected_balance_formatted }}
                    </p>
                </article>
            </section>

            <form class="bg-card rounded-xl border p-5" @submit.prevent="submitMovement">
                <h2 class="font-semibold">Kas masuk / keluar</h2>
                <div class="mt-4 flex gap-2">
                    <Button
                        type="button"
                        size="sm"
                        :variant="movementType === 'cash_in' ? 'default' : 'outline'"
                        @click="movementType = 'cash_in'"
                    >
                        Masuk
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        :variant="movementType === 'cash_out' ? 'default' : 'outline'"
                        @click="movementType = 'cash_out'"
                    >
                        Keluar
                    </Button>
                </div>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <div class="app-form-field">
                        <Label for="movement-amount" required>Jumlah</Label>
                        <CurrencyInput
                            id="movement-amount"
                            v-model="movementAmount"
                            placeholder="0"
                        />
                        <InputError :message="errors.amount" />
                    </div>
                    <div class="app-form-field">
                        <Label for="movement-reason" required>Keterangan</Label>
                        <Input
                            id="movement-reason"
                            v-model="movementReason"
                            placeholder="Keterangan"
                        />
                        <InputError :message="errors.reason" />
                    </div>
                </div>
                <Button type="submit" variant="outline" class="mt-4" :disabled="processing"
                    >Simpan</Button
                >
                <ul v-if="openShift.movements.length" class="mt-5 divide-y border-t">
                    <li
                        v-for="movement in openShift.movements"
                        :key="movement.id"
                        class="flex justify-between gap-3 py-3 text-sm"
                    >
                        <span class="text-muted-foreground min-w-0 truncate">
                            {{ movement.reason }}
                        </span>
                        <span class="font-semibold">
                            {{ movement.type === "cash_in" ? "+" : "−" }}
                            {{ movement.amount_formatted }}
                        </span>
                    </li>
                </ul>
            </form>
        </div>
    </main>
</template>
