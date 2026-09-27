<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_verifications', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->index();
            $table->string('verification_code', 6);
            $table->boolean('verified')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->unsignedBigInteger('verified_user_id')->nullable()->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('expires_at');
            $table->string('email_type', 50)->default('verification_code');
            $table->timestamps();
            $table->softDeletes()->index();
            $table->index(['email', 'verified']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_verifications');
    }
};
