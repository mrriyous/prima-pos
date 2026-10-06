<?php

namespace Tests\Unit;

use App\Models\Business;
use App\Models\Location;
use App\Services\TimezoneService;
use App\Support\StoreTimezone;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Session;
use Tests\TestCase;

class TimezoneConversionTest extends TestCase
{
    public function test_utc_datetime_is_shifted_by_offset_minutes_without_changing_timezone(): void
    {
        $service = new TimezoneService;

        $this->assertSame(
            '2026-09-20 00:30:00',
            $service->convertToLocalTime('2026-09-19 17:30:00', 420),
        );
        $this->assertSame(
            '00:30',
            $service->convertToLocalTime('2026-09-19 17:30:00', 420, 'H:i'),
        );
    }

    public function test_local_calendar_day_maps_to_utc_range_for_utc_plus_seven(): void
    {
        $service = new TimezoneService;
        [$start, $end] = $service->localDayToUtcRange('2026-09-20');

        $this->assertSame('2026-09-19 17:00:00', $start->format('Y-m-d H:i:s'));
        $this->assertSame('2026-09-20 16:59:59', $end->format('Y-m-d H:i:s'));
    }

    public function test_session_offset_overrides_default_utc_plus_seven(): void
    {
        Session::put('business_timezone_offset', 0);
        $service = new TimezoneService;

        $this->assertSame(0, $service->getCurrentBusinessTimeoffset());
        $this->assertSame(
            '2026-09-19 17:30:00',
            $service->convertToLocalTime('2026-09-19 17:30:00', $service->getCurrentBusinessTimeoffset()),
        );
    }

    public function test_makassar_timezone_is_eight_hours_ahead_of_utc(): void
    {
        $this->assertSame(480, StoreTimezone::offsetMinutes(StoreTimezone::MAKASSAR));
        $this->assertSame(StoreTimezone::MAKASSAR, StoreTimezone::matchClient('Asia/Makassar'));
        $this->assertSame(StoreTimezone::JAKARTA, StoreTimezone::matchClient('Asia/Pontianak'));
        $this->assertSame(StoreTimezone::JAYAPURA, StoreTimezone::matchClient('Asia/Jayapura'));
        $this->assertNull(StoreTimezone::matchClient('UTC'));
        $this->assertNull(StoreTimezone::matchClient(null));
    }

    public function test_current_location_offset_is_used_for_display_conversion(): void
    {
        $location = new Location(['timezone_offset' => 540]);
        app(TenantContext::class)->set(new Business, $location, false);

        $this->assertSame(540, (new TimezoneService)->getCurrentBusinessTimeoffset());
    }

    public function test_location_offset_uses_explicit_location_then_tenant_context(): void
    {
        $currentLocation = new Location(['timezone_offset' => 420]);
        $explicitLocation = new Location(['timezone_offset' => 540]);
        app(TenantContext::class)->set(new Business, $currentLocation, false);

        $service = new TimezoneService;

        $this->assertSame(540, $service->getLocationTimeoffset($explicitLocation));
        $this->assertSame(420, $service->getLocationTimeoffset());
    }
}
