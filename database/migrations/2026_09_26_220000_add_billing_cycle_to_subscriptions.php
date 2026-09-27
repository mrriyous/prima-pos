<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->string('billing_cycle', 20)->default('monthly')->index();
        });

        Schema::table('subscription_purchases', function (Blueprint $table): void {
            $table->string('billing_cycle', 20)->default('monthly')->index();
        });
    }

    public function down(): void
    {
        Schema::table('subscription_purchases', function (Blueprint $table): void {
            $table->dropIndex(['billing_cycle']);
            $table->dropColumn('billing_cycle');
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropIndex(['billing_cycle']);
            $table->dropColumn('billing_cycle');
        });
    }
};
