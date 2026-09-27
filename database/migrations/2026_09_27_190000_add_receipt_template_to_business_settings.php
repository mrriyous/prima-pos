<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->json('receipt_template')->nullable()->after('location_code');
        });

        DB::table('business_settings')->orderBy('id')->each(function (object $setting): void {
            $footer = collect(preg_split('/\r?\n/', trim((string) $setting->receipt_footer)) ?: [])
                ->map(fn (string $line): string => trim($line))
                ->filter(fn (string $line): bool => $line !== '')
                ->map(fn (string $line): array => ['text' => $line, 'center' => true])
                ->values()
                ->all();

            DB::table('business_settings')->where('id', $setting->id)->update([
                'receipt_template' => json_encode([
                    'header' => [
                        ['text' => '{nama_bisnis}', 'center' => true],
                        ['text' => '{alamat}', 'center' => true],
                        ['text' => '{telepon}', 'center' => true],
                    ],
                    'footer' => $footer !== [] ? $footer : [
                        ['text' => 'Terima kasih sudah berbelanja.', 'center' => true],
                    ],
                ]),
            ]);
        });

        Schema::table('business_settings', function (Blueprint $table): void {
            $table->dropColumn('receipt_footer');
        });
        Schema::table('locations', function (Blueprint $table): void {
            $table->dropColumn('receipt_footer');
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table): void {
            $table->text('receipt_footer')->nullable()->after('email');
        });
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->text('receipt_footer')->nullable()->after('location_code');
        });
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->dropColumn('receipt_template');
        });
    }
};
