<?php

namespace App\Console\Commands;

use App\Services\Sales\SaleStockProcessor;
use Illuminate\Console\Command;

class ProcessSaleStockCommand extends Command
{
    protected $signature = 'sales:process-stock {--batch=100 : Sales per batch}';

    protected $description = 'Deduct stock for synced sale items that have not been processed yet';

    public function handle(SaleStockProcessor $processor): int
    {
        $result = $processor->processPending(max(1, (int) $this->option('batch')));

        $this->components->info("Processed {$result['items']} items from {$result['sales']} sales.");
        if ($result['failed'] > 0) {
            $this->components->warn("{$result['failed']} sales failed and will be retried next run.");
        }

        return self::SUCCESS;
    }
}
