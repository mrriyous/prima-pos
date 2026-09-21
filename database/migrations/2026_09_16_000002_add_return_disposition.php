<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_return_items', function (Blueprint $table): void {
            $table->string('disposition', 20)->default('sellable')->after('base_quantity')->index();
        });
    }

    public function down(): void
    {
        Schema::table('sale_return_items', function (Blueprint $table): void {
            $table->dropColumn('disposition');
        });
    }
};
