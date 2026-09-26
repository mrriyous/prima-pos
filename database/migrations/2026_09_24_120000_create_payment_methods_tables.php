<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('name');
            $table->boolean('is_system')->default(false);
            $table->boolean('affects_cash_drawer')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->json('fields')->nullable();
            $table->timestamps();
            $table->softDeletes()->index();
            $table->index('code');
            $table->index('is_active');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->unsignedBigInteger('payment_method_id')->nullable()->after('payment_method');
            $table->string('payment_method_name')->nullable()->after('payment_method_id');
            $table->json('payment_fields')->nullable()->after('payment_reference');
            $table->index('payment_method_id');
        });

        $now = now();
        $referensiField = json_encode([
            [
                'key' => 'referensi',
                'label' => 'Referensi',
                'required' => true,
            ],
        ], JSON_THROW_ON_ERROR);

        DB::table('payment_methods')->insert([
            [
                'code' => 'cash',
                'name' => 'Tunai',
                'is_system' => true,
                'affects_cash_drawer' => true,
                'is_active' => true,
                'sort_order' => 1,
                'fields' => json_encode([], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'code' => 'qris',
                'name' => 'QRIS',
                'is_system' => true,
                'affects_cash_drawer' => false,
                'is_active' => true,
                'sort_order' => 2,
                'fields' => $referensiField,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'code' => 'transfer',
                'name' => 'Transfer',
                'is_system' => true,
                'affects_cash_drawer' => false,
                'is_active' => true,
                'sort_order' => 3,
                'fields' => $referensiField,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
        ]);

        $methods = DB::table('payment_methods')->whereNull('deleted_at')->get()->keyBy('code');
        foreach (DB::table('sales')->select(['id', 'payment_method', 'payment_reference'])->orderBy('id')->cursor() as $sale) {
            $method = $methods->get($sale->payment_method);
            $fields = [];
            if ($sale->payment_reference && $method && $sale->payment_method !== 'cash') {
                $fields[] = [
                    'key' => 'referensi',
                    'label' => 'Referensi',
                    'value' => $sale->payment_reference,
                ];
            }

            DB::table('sales')->where('id', $sale->id)->update([
                'payment_method_id' => $method?->id,
                'payment_method_name' => match ($sale->payment_method) {
                    'cash' => 'Tunai',
                    'qris' => 'QRIS',
                    'transfer' => 'Transfer',
                    default => $method?->name ?? $sale->payment_method,
                },
                'payment_fields' => $fields === [] ? null : json_encode($fields, JSON_THROW_ON_ERROR),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['payment_method_id']);
            $table->dropColumn(['payment_method_id', 'payment_method_name', 'payment_fields']);
        });
        Schema::dropIfExists('payment_methods');
    }
};
