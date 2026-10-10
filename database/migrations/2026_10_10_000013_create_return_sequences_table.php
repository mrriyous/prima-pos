<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('return_sequences', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->unsignedBigInteger('location_id')->index();
            $table->unsignedBigInteger('pos_machine_id')->index();
            $table->date('sequence_date');
            $table->unsignedInteger('current_value')->default(0);
            $table->timestamps();
            $table->unique(
                ['business_id', 'location_id', 'pos_machine_id', 'sequence_date'],
                'return_sequences_scope_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_sequences');
    }
};
