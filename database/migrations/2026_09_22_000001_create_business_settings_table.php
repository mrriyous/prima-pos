<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_settings', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('location_code');
            $table->text('receipt_footer')->nullable();
            $table->timestamps();
            $table->softDeletes()->index();
        });

        $now = now();
        DB::table('business_settings')->insert([
            'name' => 'Toko Utama',
            'address' => null,
            'phone' => null,
            'location_code' => 'UTAMA',
            'receipt_footer' => null,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('business_settings');
    }
};
