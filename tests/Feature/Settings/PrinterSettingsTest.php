<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PrinterSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_from_the_printer_settings_page(): void
    {
        $this->get(route('printer.edit'))->assertRedirect(route('login'));
    }

    public function test_cashier_can_open_the_printer_settings_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('printer.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('settings/Printer'));
    }

    public function test_admin_can_open_the_printer_settings_page(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('printer.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('settings/Printer'));
    }
}
