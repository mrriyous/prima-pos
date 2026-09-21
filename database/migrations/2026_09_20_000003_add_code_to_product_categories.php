<?php

use App\Models\ProductCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_categories', function (Blueprint $table): void {
            $table->string('code', 20)->nullable()->after('name')->index();
        });

        $used = [];
        ProductCategory::query()->withTrashed()->orderBy('id')->each(function (ProductCategory $category) use (&$used): void {
            $base = strtoupper((string) preg_replace('/[^A-Z0-9]+/i', '', (string) $category->slug));
            $base = $base !== '' ? substr($base, 0, 16) : 'CAT';
            $code = $base;
            $suffix = 0;
            while (isset($used[$code])) {
                $suffix++;
                $code = substr($base, 0, 16).$suffix;
            }
            $used[$code] = true;
            $category->forceFill(['code' => $code])->saveQuietly();
        });
    }

    public function down(): void
    {
        Schema::table('product_categories', function (Blueprint $table): void {
            $table->dropIndex(['code']);
            $table->dropColumn('code');
        });
    }
};
