<?php

namespace App\Services\Subscription;

use App\Models\Business;
use App\Models\Subscription;
use App\Models\SubscriptionPurchase;
use App\Models\SubscriptionPurchasePayment as Payment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ManualSubscriptionPaymentService
{
    public const BANK = ['name' => 'BCA', 'account_number' => '5325068083', 'account_holder' => 'Alfi Syahri'];

    public function submit(SubscriptionPurchase $purchase, string $sender, UploadedFile $proof): void
    {
        $path = $proof->store('subscription-proofs', 'local');
        if (! $path) {
            throw new RuntimeException('Bukti transfer gagal disimpan.');
        }
        try {
            DB::transaction(function () use ($purchase, $sender, $path): void {
                $locked = SubscriptionPurchase::query()->lockForUpdate()->findOrFail($purchase->id);
                if (! $locked->isPending() || $locked->manualPayment?->status === Payment::STATUS_REVIEW) {
                    throw ValidationException::withMessages(['payment' => 'Tagihan sudah dibayar atau sedang diverifikasi.']);
                }
                $locked->payments()->create([
                    'provider' => Payment::PROVIDER_MANUAL, 'status' => Payment::STATUS_REVIEW,
                    'amount' => $locked->price, 'currency' => $locked->currency,
                    'proof_path' => $path, 'sender_name' => $sender, 'submitted_at' => now(),
                ]);
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
    }

    public function review(string $number, string $operator, bool $approve, ?string $note): void
    {
        DB::transaction(function () use ($number, $operator, $approve, $note): void {
            $purchase = SubscriptionPurchase::query()->numbered($number)->lockForUpdate()->firstOrFail();
            Business::query()->whereKey($purchase->business_id)->lockForUpdate()->firstOrFail();
            $payment = $purchase->manualPayment()->lockForUpdate()->first();
            if ($approve && $purchase->isPaid() && $payment?->isPaid()) {
                return;
            }
            if (! $purchase->isPending() || $payment?->status !== Payment::STATUS_REVIEW) {
                throw ValidationException::withMessages(['payment' => 'Tidak ada bukti transfer yang menunggu verifikasi.']);
            }
            if (! $approve && ! filled($note)) {
                throw ValidationException::withMessages(['payment' => 'Alasan penolakan wajib diisi.']);
            }
            if ($approve) {
                $service = app(SubscriptionService::class);
                $business = Business::query()->findOrFail($purchase->business_id);
                if ($purchase->seat_quantity < $service->activeSeatCount($business)) {
                    throw ValidationException::withMessages(['payment' => 'Jumlah Mesin POS aktif melebihi kapasitas tagihan. Periksa penyesuaian paket sebelum menyetujui.']);
                }
                if ($purchase->purchase_type === SubscriptionPurchase::TYPE_SEAT_ADDITION) {
                    $subscription = Subscription::withoutGlobalScopes()->where('business_id', $purchase->business_id)->latest('id')->lockForUpdate()->first();
                    if (! $subscription || ! $subscription->current_period_ends_at?->equalTo($purchase->billing_period_ends_at)
                        || ! $subscription->current_period_ends_at?->isFuture()
                        || $subscription->seat_quantity !== $purchase->previous_seat_quantity) {
                        throw ValidationException::withMessages(['payment' => 'Paket telah berubah atau periode berakhir. Tolak bukti dan selesaikan penyesuaian atau pengembalian dana sebelum membuat tagihan baru.']);
                    }
                    $subscription = $service->activateSeatAddition($purchase->business_id, $purchase->seat_quantity, $number);
                } else {
                    $current = Subscription::withoutGlobalScopes()->where('business_id', $purchase->business_id)->latest('id')->first();
                    if ($current?->status === Subscription::STATUS_ACTIVE && $current->current_period_ends_at?->isFuture()) {
                        throw ValidationException::withMessages(['payment' => 'Paket sudah aktif. Periksa tagihan ganda sebelum memverifikasi pembayaran.']);
                    }
                    $subscription = $service->activatePaidPeriod($purchase->business_id, $purchase->seat_quantity, $purchase->billing_cycle, $number);
                }
                $subscription->forceFill(['provider' => Payment::PROVIDER_MANUAL])->save();
                $purchase->update(['status' => SubscriptionPurchase::STATUS_PAID]);
            }
            $payment->update([
                'status' => $approve ? Payment::STATUS_PAID : Payment::STATUS_REJECTED,
                'paid_at' => $approve ? now() : null,
                'reviewed_at' => now(), 'reviewed_by' => $operator, 'review_note' => $note,
            ]);
        });
    }
}
