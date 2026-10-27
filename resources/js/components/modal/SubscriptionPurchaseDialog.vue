<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { ArrowRight, Check, MonitorSmartphone } from "@lucide/vue";
import { computed, ref, watch } from "vue";
import InputError from "@/components/form/InputError.vue";
import { Button } from "@/components/ui/button";
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { formatRupiah } from "@/lib/money";

type BillingCycle = "monthly" | "yearly";
type SeatChoice = 1 | 2 | "custom";
type Subscription = {
    seat_quantity: number;
    price_per_seat: number;
    annual_price_per_seat: number;
    annual_discount_percent: number;
    billing_cycle: BillingCycle;
    can_prorate_seat_addition: boolean;
};

const props = defineProps<{ subscription: Subscription; minimumSeats: number }>();
const features = [
    "Penjualan dan Shift",
    "Stok, penerimaan, dan mutasi",
    "Admin, Manager, dan Kasir tanpa biaya tambahan",
    "Laporan penjualan dan laba",
    "Barcode, label, dan struk thermal",
];
const fixedSeatChoices = [1, 2] as const;

const open = defineModel<boolean>("open", { default: false });
const billingCycle = ref<BillingCycle>("monthly");
const seatChoice = ref<SeatChoice>(1);
const customSeatCount = ref(3);
const isSeatAddition = computed(() => props.subscription.can_prorate_seat_addition);
const cycleLocked = computed(() => isSeatAddition.value);
const maximumPurchaseCount = computed(() =>
    isSeatAddition.value ? Math.max(1, 100 - props.subscription.seat_quantity) : 100,
);
const minimumPurchaseCount = computed(() => (isSeatAddition.value ? 1 : props.minimumSeats));
const selectedPurchaseCount = computed(() =>
    seatChoice.value === "custom" ? customSeatCount.value : seatChoice.value,
);
const targetSeats = computed(() =>
    isSeatAddition.value
        ? props.subscription.seat_quantity + selectedPurchaseCount.value
        : selectedPurchaseCount.value,
);
const effectiveMonthlyPerSeat = computed(() =>
    billingCycle.value === "yearly"
        ? Math.round(props.subscription.annual_price_per_seat / 12)
        : props.subscription.price_per_seat,
);
const nextRenewalTotal = computed(
    () =>
        targetSeats.value *
        (billingCycle.value === "yearly"
            ? props.subscription.annual_price_per_seat
            : props.subscription.price_per_seat),
);
const form = useForm({ seat_quantity: targetSeats.value, billing_cycle: billingCycle.value });

function choiceAvailable(count: number): boolean {
    return count >= minimumPurchaseCount.value && count <= maximumPurchaseCount.value;
}

function chooseCycle(cycle: BillingCycle): void {
    if (cycleLocked.value && cycle !== props.subscription.billing_cycle) return;
    billingCycle.value = cycle;
}

function chooseSeats(choice: SeatChoice): void {
    if (typeof choice === "number" && !choiceAvailable(choice)) return;
    seatChoice.value = choice;
}

function setCustomSeatCount(value: string | number): void {
    const parsed = Number(value);
    if (!Number.isFinite(parsed)) return;
    customSeatCount.value = Math.min(
        maximumPurchaseCount.value,
        Math.max(minimumPurchaseCount.value, Math.round(parsed)),
    );
}

function submit(): void {
    form.seat_quantity = targetSeats.value;
    form.billing_cycle = billingCycle.value;
    form.post("/settings/subscription");
}

watch(open, (isOpen) => {
    if (!isOpen) return;
    billingCycle.value = isSeatAddition.value ? props.subscription.billing_cycle : "monthly";
    customSeatCount.value = Math.min(
        maximumPurchaseCount.value,
        Math.max(3, minimumPurchaseCount.value),
    );
    seatChoice.value = choiceAvailable(1) ? 1 : choiceAvailable(2) ? 2 : "custom";
    form.clearErrors();
});
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[95vh] overflow-y-auto p-5 sm:max-w-5xl sm:p-7">
            <DialogHeader class="mb-3 text-left">
                <DialogTitle class="text-2xl">Sesuaikan paket Anda</DialogTitle>
                <DialogDescription
                    >Semua fitur PrimaPOS termasuk. Pilih jumlah Mesin POS yang dapat digunakan
                    bersamaan.</DialogDescription
                >
            </DialogHeader>

            <div class="grid gap-6 py-2 md:grid-cols-[1fr_1.05fr]">
                <section class="app-card bg-muted/25 p-5 sm:p-6">
                    <div class="flex items-start gap-3">
                        <div
                            class="bg-primary text-primary-foreground flex size-11 shrink-0 items-center justify-center rounded-lg"
                        >
                            <MonitorSmartphone class="size-5" />
                        </div>
                        <div>
                            <h3 class="text-lg font-semibold">Yang Anda dapatkan</h3>
                            <p class="text-muted-foreground mt-1 text-sm leading-6">
                                Satu paket lengkap untuk operasional toko. Akun staf tidak menambah
                                biaya.
                            </p>
                        </div>
                    </div>
                    <ul class="mt-6 space-y-4 border-t pt-5">
                        <li
                            v-for="feature in features"
                            :key="feature"
                            class="flex items-start gap-3 text-sm"
                        >
                            <span
                                class="bg-primary/10 text-primary mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full"
                                ><Check class="size-3.5"
                            /></span>
                            <span class="leading-6">{{ feature }}</span>
                        </li>
                    </ul>
                    <div class="mt-6 border-t pt-5">
                        <p class="text-muted-foreground text-xs">Harga per Mesin POS</p>
                        <p class="mt-1 text-xl font-bold">
                            {{ formatRupiah(effectiveMonthlyPerSeat) }}
                            <span class="text-muted-foreground text-sm font-normal">/ bulan</span>
                        </p>
                    </div>
                </section>

                <section class="flex flex-col">
                    <div class="flex flex-wrap items-center gap-3">
                        <div class="bg-muted inline-flex rounded-xl border p-1">
                            <Button
                                size="sm"
                                :variant="billingCycle === 'monthly' ? 'default' : 'ghost'"
                                :disabled="cycleLocked && subscription.billing_cycle !== 'monthly'"
                                @click="chooseCycle('monthly')"
                                >Bulanan</Button
                            >
                            <Button
                                size="sm"
                                :variant="billingCycle === 'yearly' ? 'default' : 'ghost'"
                                :disabled="cycleLocked && subscription.billing_cycle !== 'yearly'"
                                @click="chooseCycle('yearly')"
                                >Tahunan</Button
                            >
                        </div>
                        <span
                            v-if="!cycleLocked"
                            class="rounded-full bg-emerald-100 px-3 py-1.5 text-xs font-semibold text-emerald-800"
                            >Hemat {{ subscription.annual_discount_percent }}%</span
                        >
                        <span v-else class="text-muted-foreground text-xs"
                            >Mengikuti siklus paket aktif</span
                        >
                    </div>

                    <div class="mt-5">
                        <h3 class="font-semibold">
                            {{ isSeatAddition ? "Tambah Mesin POS" : "Jumlah Mesin POS" }}
                        </h3>
                        <p class="text-muted-foreground mt-1 text-sm">
                            Pilih jumlah terminal yang akan digunakan bersamaan.
                        </p>
                    </div>

                    <div class="mt-4 flex flex-col gap-3">
                        <Button
                            v-for="count in fixedSeatChoices"
                            :key="count"
                            variant="outline"
                            class="h-auto w-full justify-between rounded-xl p-4 text-left whitespace-normal disabled:border-border disabled:bg-muted/30 disabled:text-muted-foreground disabled:opacity-100"
                            :class="
                                seatChoice === count
                                    ? 'border-primary bg-primary/5 ring-primary/15 ring-2'
                                    : ''
                            "
                            :disabled="!choiceAvailable(count)"
                            @click="chooseSeats(count)"
                        >
                            <span class="flex items-center gap-3">
                                <span
                                    class="flex size-9 items-center justify-center rounded-lg border text-base font-bold"
                                    :class="
                                        seatChoice === count
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'bg-background'
                                    "
                                    >{{ count }}</span
                                >
                                <span
                                    ><span class="block font-semibold">{{ count }} Mesin POS</span
                                    ><span class="text-muted-foreground mt-0.5 block text-xs">{{
                                        isSeatAddition
                                            ? "Ditambahkan ke kapasitas saat ini"
                                            : "Dapat digunakan bersamaan"
                                    }}</span></span
                                >
                            </span>
                            <span class="font-semibold tabular-nums"
                                >{{ formatRupiah(count * effectiveMonthlyPerSeat) }}
                                <span class="text-muted-foreground text-xs font-normal"
                                    >/ bln</span
                                ></span
                            >
                        </Button>

                        <Button
                            variant="outline"
                            class="h-auto w-full justify-between rounded-xl p-4 text-left whitespace-normal"
                            :class="
                                seatChoice === 'custom'
                                    ? 'border-primary bg-primary/5 ring-primary/15 ring-2'
                                    : ''
                            "
                            @click="chooseSeats('custom')"
                        >
                            <span class="flex items-center gap-3"
                                ><span
                                    class="flex size-9 items-center justify-center rounded-lg border text-lg font-bold"
                                    :class="
                                        seatChoice === 'custom'
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'bg-background'
                                    "
                                    >+</span
                                ><span
                                    ><span class="block font-semibold">Custom</span
                                    ><span class="text-muted-foreground mt-0.5 block text-xs"
                                        >Tentukan jumlah sesuai kebutuhan</span
                                    ></span
                                ></span
                            >
                            <Check v-if="seatChoice === 'custom'" class="text-primary size-5" />
                        </Button>
                    </div>

                    <div
                        v-if="seatChoice === 'custom'"
                        class="mt-3 rounded-xl border border-emerald-200 bg-emerald-50/60 p-4"
                    >
                        <Label for="custom-seat-count" required>{{
                            isSeatAddition ? "Mesin POS tambahan" : "Jumlah Mesin POS"
                        }}</Label>
                        <div class="mt-2 flex items-center gap-3">
                            <Input
                                id="custom-seat-count"
                                type="number"
                                inputmode="numeric"
                                :min="minimumPurchaseCount"
                                :max="maximumPurchaseCount"
                                :model-value="customSeatCount"
                                class="max-w-32 bg-white text-base font-semibold"
                                @update:model-value="setCustomSeatCount"
                            /><span class="text-muted-foreground text-sm"
                                >Maksimal {{ maximumPurchaseCount }} mesin</span
                            >
                        </div>
                    </div>

                    <div class="mt-auto flex items-end justify-between gap-4 border-t pt-5">
                        <div>
                            <p class="text-muted-foreground text-xs">Estimasi tagihan rutin</p>
                            <p class="mt-1 text-xl font-bold tabular-nums">
                                {{ formatRupiah(nextRenewalTotal) }}
                                <span class="text-muted-foreground text-xs font-normal"
                                    >/ {{ billingCycle === "yearly" ? "tahun" : "bulan" }}</span
                                >
                            </p>
                        </div>
                    </div>
                    <InputError :message="form.errors.seat_quantity ?? form.errors.billing_cycle" />
                </section>
            </div>

            <DialogFooter class="mt-3 border-t pt-5">
                <DialogClose as-child
                    ><Button variant="outline" :disabled="form.processing"
                        >Batal</Button
                    ></DialogClose
                >
                <Button :disabled="form.processing" @click="submit"
                    >{{ form.processing ? "Menyiapkan…" : "Lanjutkan"
                    }}<ArrowRight v-if="!form.processing"
                /></Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
