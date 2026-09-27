<?php

namespace App\Console\Commands;

use App\Models\Business;
use Database\Seeders\ProductSeeder;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use RuntimeException;

class SeedProductsCommand extends Command
{
    protected $signature = 'products:seed {business_id : ID bisnis tujuan}';

    protected $description = 'Buat produk contoh untuk bisnis tertentu';

    public function handle(ProductSeeder $seeder): int
    {
        $businessId = filter_var($this->argument('business_id'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if ($businessId === false) {
            $this->components->error('Business ID harus berupa bilangan bulat positif.');

            return self::FAILURE;
        }

        try {
            $seeder->run($businessId);
        } catch (ModelNotFoundException) {
            $this->components->error("Bisnis dengan ID {$businessId} tidak ditemukan.");

            return self::FAILURE;
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $business = Business::query()->findOrFail($businessId);
        $this->components->info("Produk contoh untuk {$business->name} berhasil dibuat.");

        return self::SUCCESS;
    }
}
