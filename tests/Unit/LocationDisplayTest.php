<?php

namespace Tests\Unit;

use App\Models\Location;
use Tests\TestCase;

class LocationDisplayTest extends TestCase
{
    public function test_address_line_joins_trimmed_parts_and_initial_uses_the_first_letter(): void
    {
        $location = new Location([
            'name' => ' prima mart ',
            'address' => ' Jl. Melati 1 ',
            'city' => 'Jakarta',
            'zip_code' => ' ',
            'country' => 'Indonesia',
        ]);

        $this->assertSame('Jl. Melati 1, Jakarta, Indonesia', $location->formattedAddress());
        $this->assertSame('Jl. Melati 1, Jakarta, Indonesia', $location->address_line);
        $this->assertSame('P', $location->initial);
    }

    public function test_missing_address_and_name_use_display_fallbacks(): void
    {
        $location = new Location([
            'name' => '   ',
            'address' => null,
            'city' => '',
            'zip_code' => null,
            'country' => null,
        ]);

        $this->assertSame('', $location->formattedAddress());
        $this->assertSame('—', $location->address_line);
        $this->assertSame('?', $location->initial);
    }
}
