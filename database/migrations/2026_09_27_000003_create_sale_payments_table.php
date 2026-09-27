<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('payment_method_id')->nullable()->index();
            $table->string('method_code', 40)->index();
            $table->string('method_name');
            $table->boolean('affects_cash_drawer')->default(false);
            $table->decimal('amount', 15, 2);
            $table->decimal('amount_received', 15, 2);
            $table->decimal('change_amount', 15, 2)->default(0);
            $table->string('reference', 150)->nullable();
            $table->json('fields')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $drawerMethods = DB::table('payment_methods')->pluck('affects_cash_drawer', 'id');
        DB::table('sales')->orderBy('id')->chunkById(500, function ($sales) use ($drawerMethods): void {
            $rows = [];
            foreach ($sales as $sale) {
                $code = (string) $sale->payment_method;
                $affectsDrawer = $code === 'cash';
                if ($sale->payment_method_id !== null && $drawerMethods->has($sale->payment_method_id)) {
                    $affectsDrawer = $affectsDrawer || (bool) $drawerMethods->get($sale->payment_method_id);
                }
                $name = $sale->payment_method_name;
                if ($name === null || $name === '') {
                    $name = match ($code) {
                        'cash' => 'Tunai',
                        'qris' => 'QRIS',
                        'transfer' => 'Transfer',
                        default => $code,
                    };
                }
                $rows[] = [
                    'sale_id' => $sale->id,
                    'payment_method_id' => $sale->payment_method_id,
                    'method_code' => $code,
                    'method_name' => $name,
                    'affects_cash_drawer' => $affectsDrawer,
                    'amount' => $sale->total,
                    'amount_received' => $sale->amount_paid,
                    'change_amount' => $sale->change_amount,
                    'reference' => $sale->payment_reference,
                    'fields' => $sale->payment_fields,
                    'created_at' => $sale->created_at,
                    'updated_at' => $sale->updated_at,
                ];
            }
            if ($rows !== []) {
                DB::table('sale_payments')->insert($rows);
            }
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->dropIndex(['payment_method_id']);
        });
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropColumn([
                'payment_method',
                'payment_method_id',
                'payment_method_name',
                'payment_reference',
                'payment_fields',
                'amount_paid',
                'change_amount',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->string('payment_method', 30)->default('cash');
            $table->unsignedBigInteger('payment_method_id')->nullable()->index();
            $table->string('payment_method_name')->nullable();
            $table->string('payment_reference', 100)->nullable();
            $table->json('payment_fields')->nullable();
            $table->decimal('amount_paid', 15, 2)->default(0);
            $table->decimal('change_amount', 15, 2)->default(0);
        });

        $firstPayments = DB::table('sale_payments')
            ->whereIn('id', DB::table('sale_payments')->selectRaw('MIN(id)')->groupBy('sale_id'))
            ->get();
        foreach ($firstPayments as $payment) {
            DB::table('sales')->where('id', $payment->sale_id)->update([
                'payment_method' => $payment->method_code,
                'payment_method_id' => $payment->payment_method_id,
                'payment_method_name' => $payment->method_name,
                'payment_reference' => $payment->reference,
                'payment_fields' => $payment->fields,
                'amount_paid' => $payment->amount_received,
                'change_amount' => $payment->change_amount,
            ]);
        }

        Schema::dropIfExists('sale_payments');
    }
};
