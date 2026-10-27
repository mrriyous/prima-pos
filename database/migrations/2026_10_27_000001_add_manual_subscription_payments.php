<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_purchase_payments', function (Blueprint $table): void {
            $table->string('proof_path')->nullable();
            $table->string('sender_name')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('reviewed_by')->nullable();
            $table->text('review_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('subscription_purchase_payments', fn (Blueprint $table) => $table->dropColumn([
            'proof_path', 'sender_name', 'submitted_at', 'reviewed_at', 'reviewed_by', 'review_note',
        ]));
    }
};
