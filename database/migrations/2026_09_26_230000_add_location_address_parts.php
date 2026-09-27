<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table): void {
            $table->string('city', 100)->nullable()->after('address');
            $table->string('zip_code', 20)->nullable()->after('city');
            $table->string('country', 100)->nullable()->after('zip_code');
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table): void {
            $table->dropColumn(['city', 'zip_code', 'country']);
        });
    }
};
