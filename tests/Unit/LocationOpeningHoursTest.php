<?php

namespace Tests\Unit;

use App\Support\LocationOpeningHours;
use PHPUnit\Framework\TestCase;

class LocationOpeningHoursTest extends TestCase
{
    public function test_defaults_are_open_every_day_from_eight_to_nine(): void
    {
        $hours = LocationOpeningHours::defaults();

        $this->assertCount(7, $hours);
        $this->assertSame(1, $hours[0]['day']);
        $this->assertTrue($hours[0]['is_open']);
        $this->assertSame('08:00', $hours[0]['segments'][0]['start']);
        $this->assertSame('21:00', $hours[0]['segments'][0]['end']);
    }

    public function test_old_single_interval_rows_become_segments(): void
    {
        $legacy = [];
        for ($day = 1; $day <= 7; $day++) {
            $legacy[] = [
                'day' => $day,
                'is_open' => $day <= 5,
                'opens_at' => '09:00',
                'closes_at' => '17:00',
            ];
        }

        $hours = LocationOpeningHours::normalize($legacy);

        $this->assertSame([['start' => '09:00', 'end' => '17:00']], $hours[0]['segments']);
        $this->assertTrue($hours[0]['is_open']);
        $this->assertFalse($hours[5]['is_open']);
        $this->assertSame([], $hours[5]['segments']);
    }

    public function test_two_segments_are_kept_and_a_short_gap_is_rejected(): void
    {
        $hours = LocationOpeningHours::defaults();
        $hours[0]['segments'] = [
            ['start' => '08:00', 'end' => '12:00'],
            ['start' => '13:00', 'end' => '21:00'],
        ];

        $this->assertNull(LocationOpeningHours::message($hours));
        $this->assertCount(2, LocationOpeningHours::normalize($hours)[0]['segments']);

        $hours[0]['segments'][1]['start'] = '12:00';
        $this->assertNotNull(LocationOpeningHours::message($hours));
    }
}
