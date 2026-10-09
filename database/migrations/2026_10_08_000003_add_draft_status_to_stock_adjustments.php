<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_adjustments', function (Blueprint $table): void {
            $table->string('status', 30)->default('completed')->after('reason')->index();
            $table->timestamp('completed_at')->nullable()->change();
        });

        Schema::table('stock_adjustment_items', function (Blueprint $table): void {
            $table->decimal('old_stock', 15, 4)->nullable()->change();
            $table->decimal('new_stock', 15, 4)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('stock_adjustment_items', function (Blueprint $table): void {
            $table->decimal('old_stock', 15, 4)->nullable(false)->change();
            $table->decimal('new_stock', 15, 4)->nullable(false)->change();
        });

        Schema::table('stock_adjustments', function (Blueprint $table): void {
            $table->dropIndex(['status']);
            $table->dropColumn('status');
            $table->timestamp('completed_at')->nullable(false)->change();
        });
    }
};
