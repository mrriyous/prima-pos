<?php

use App\Support\StoreTimezone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table): void {
            $table->string('timezone', 64)->default(StoreTimezone::JAKARTA)->after('receipt_footer');
        });

        $zones = [
            480 => StoreTimezone::MAKASSAR,
            540 => StoreTimezone::JAYAPURA,
        ];
        foreach ($zones as $offset => $timezone) {
            DB::table('locations')->where('timezone_offset', $offset)->update(['timezone' => $timezone]);
        }

        Schema::table('sales', function (Blueprint $table): void {
            $table->date('local_date')->nullable()->after('completed_at');
            $table->string('local_time', 8)->nullable()->after('local_date');
        });

        $offsets = DB::table('locations')->pluck('timezone_offset', 'id');
        foreach (DB::table('sales')->select('id', 'location_id', 'completed_at')->orderBy('id')->lazyById() as $sale) {
            if ($sale->completed_at === null) {
                continue;
            }
            $offset = (int) ($offsets[$sale->location_id] ?? config('pos.display_timezone_offset', 420));
            $local = Carbon::parse($sale->completed_at, 'UTC')->addMinutes($offset);
            DB::table('sales')->where('id', $sale->id)->update([
                'local_date' => $local->toDateString(),
                'local_time' => $local->format('H:i:s'),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropColumn(['local_date', 'local_time']);
        });
        Schema::table('locations', function (Blueprint $table): void {
            $table->dropColumn('timezone');
        });
    }
};
