<?php

namespace App\Console\Commands\Payments\Webhook;

use App\Models\MayarWebhook;
use App\Services\Mayar\MayarWebhookProcessor;
use Illuminate\Console\Command;

class ProcessMayarWebhookPayment extends Command
{
    protected $signature = 'payments:process-mayar-webhook {--limit=50 : Max pending webhooks to process}';

    protected $description = 'Process pending Mayar webhook rows and activate matching subscriptions';

    public function handle(MayarWebhookProcessor $processor): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $webhooks = MayarWebhook::query()->pending()->orderBy('id')->limit($limit)->get();

        foreach ($webhooks as $webhook) {
            $processor->process($webhook);
        }

        $this->info('Processed '.$webhooks->count().' Mayar webhook(s).');

        return self::SUCCESS;
    }
}
