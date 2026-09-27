<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** @var list<string> */
    private array $businessTables = [
        'business_settings',
        'users',
        'pos_machines',
        'product_categories',
        'products',
        'payment_methods',
        'inventory_locations',
        'inventory_balances',
        'inventory_transactions',
        'cashier_shifts',
        'sales',
        'sale_returns',
        'held_transactions',
        'cashier_api_sessions',
        'cashier_terminal_sessions',
        'stock_receivings',
        'label_print_batches',
        'invoice_sequences',
    ];

    /** @var list<string> */
    private array $locationTables = [
        'users',
        'pos_machines',
        'inventory_locations',
        'inventory_balances',
        'cashier_shifts',
        'sales',
        'sale_returns',
        'held_transactions',
        'cashier_api_sessions',
        'cashier_terminal_sessions',
        'stock_receivings',
        'label_print_batches',
    ];

    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->index();
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();
            $table->softDeletes()->index();
        });

        Schema::create('locations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->string('name');
            $table->string('code', 30)->index();
            $table->text('address')->nullable();
            $table->string('phone', 50)->nullable();
            $table->text('receipt_footer')->nullable();
            $table->smallInteger('timezone_offset')->default(420);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes()->index();
        });

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->string('status', 20)->index();
            $table->unsignedInteger('seat_quantity')->default(1);
            $table->unsignedBigInteger('price_per_seat')->default(99000);
            $table->string('currency', 3)->default('IDR');
            $table->timestamp('trial_ends_at')->nullable()->index();
            $table->timestamp('current_period_starts_at')->nullable();
            $table->timestamp('current_period_ends_at')->nullable()->index();
            $table->timestamp('grace_ends_at')->nullable();
            $table->string('provider')->nullable();
            $table->string('provider_reference')->nullable()->index();
            $table->timestamps();
            $table->softDeletes()->index();
        });

        foreach ($this->businessTables as $tableName) {
            if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'business_id')) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table): void {
                $table->unsignedBigInteger('business_id')->nullable()->index();
            });
        }

        foreach ($this->locationTables as $tableName) {
            if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'location_id')) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table): void {
                $table->unsignedBigInteger('location_id')->nullable()->index();
            });
        }

        $settings = Schema::hasTable('business_settings')
            ? DB::table('business_settings')->whereNull('deleted_at')->orderBy('id')->first()
            : null;
        $now = now();
        $businessName = trim((string) ($settings?->name ?? 'Bisnis Utama')) ?: 'Bisnis Utama';
        $businessId = DB::table('businesses')->insertGetId([
            'name' => $businessName,
            'slug' => Str::slug($businessName) ?: 'main-business',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $locationId = DB::table('locations')->insertGetId([
            'business_id' => $businessId,
            'name' => $businessName,
            'code' => trim((string) ($settings?->location_code ?? 'UTAMA')) ?: 'UTAMA',
            'address' => $settings?->address,
            'phone' => $settings?->phone,
            'receipt_footer' => $settings?->receipt_footer,
            'timezone_offset' => (int) config('pos.display_timezone_offset', 420),
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $legacySeats = Schema::hasTable('pos_machines')
            ? max(1, DB::table('pos_machines')->whereNull('deleted_at')->count())
            : 1;
        DB::table('subscriptions')->insert([
            'business_id' => $businessId,
            'status' => 'active',
            'seat_quantity' => $legacySeats,
            'price_per_seat' => 99000,
            'currency' => 'IDR',
            'current_period_starts_at' => $now,
            'current_period_ends_at' => $now->copy()->addYear(),
            'provider' => 'legacy',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ($this->businessTables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'business_id')) {
                DB::table($tableName)->whereNull('business_id')->update(['business_id' => $businessId]);
            }
        }
        foreach ($this->locationTables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'location_id')) {
                DB::table($tableName)->whereNull('location_id')->update(['location_id' => $locationId]);
            }
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->locationTables) as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'location_id')) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn('location_id'));
            }
        }
        foreach (array_reverse($this->businessTables) as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'business_id')) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn('business_id'));
            }
        }
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('businesses');
    }
};
