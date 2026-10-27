<?php

namespace App\Console\Commands;

use App\Models\SubscriptionPurchasePayment;
use App\Services\Subscription\ManualSubscriptionPaymentService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class ReviewSubscriptionPaymentCommand extends Command
{
    protected $signature = 'subscriptions:review {transaction?} {--approve} {--reject} {--operator=} {--note=}';

    protected $description = 'List pending bank transfers or approve/reject a subscription payment after checking the bank statement';

    public function handle(ManualSubscriptionPaymentService $payments): int
    {
        if (! $this->argument('transaction')) {
            $this->table(['Tagihan', 'Nama pengirim', 'Nominal', 'Bukti (private storage)'], SubscriptionPurchasePayment::query()
                ->with('purchase')->where('provider', SubscriptionPurchasePayment::PROVIDER_MANUAL)
                ->where('status', SubscriptionPurchasePayment::STATUS_REVIEW)->get()
                ->map(fn ($payment) => [$payment->purchase?->transaction_number, $payment->sender_name, $payment->amount, $payment->proof_path]));

            return self::SUCCESS;
        }
        if ((bool) $this->option('approve') === (bool) $this->option('reject') || ! filled($this->option('operator'))) {
            $this->error('Pilih --approve atau --reject dan isi --operator. Cocokkan transfer dengan mutasi BCA sebelum menyetujui.');

            return self::FAILURE;
        }
        try {
            $payments->review($this->argument('transaction'), $this->option('operator'), (bool) $this->option('approve'), $this->option('note'));
        } catch (ValidationException $exception) {
            $this->error(collect($exception->errors())->flatten()->implode(' '));

            return self::FAILURE;
        }
        $this->info('Verifikasi pembayaran tersimpan.');

        return self::SUCCESS;
    }
}
