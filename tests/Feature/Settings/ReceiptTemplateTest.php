<?php

namespace Tests\Feature\Settings;

use App\Models\BusinessSetting;
use App\Models\Location;
use App\Models\User;
use App\Services\Business\ReceiptTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReceiptTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_receipt_builder_starts_with_the_default_template_and_location_variables(): void
    {
        $admin = User::factory()->admin()->create();
        BusinessSetting::current()->update(['name' => 'Grosir ABC']);
        Location::query()->firstOrFail()->update(['name' => 'Cabang Kemang', 'phone' => '0217890']);

        $this->actingAs($admin)
            ->get(route('receipt.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Receipt')
                ->where('template', ReceiptTemplateService::defaultTemplate())
                ->where('defaultTemplate', ReceiptTemplateService::defaultTemplate())
                ->where('previewLocation', 'Cabang Kemang')
                ->where('variables.0.token', '{nama_bisnis}')
                ->where('variables.0.value', 'Grosir ABC')
                ->where('variables.1.value', 'Cabang Kemang')
                ->where('variables.4.value', '0217890'));
    }

    public function test_admin_can_save_header_and_footer_lines(): void
    {
        $admin = User::factory()->admin()->create();
        $template = [
            'header' => [
                ['text' => '{nama_bisnis}', 'center' => true],
                ['text' => 'Cabang {nama_lokasi}', 'center' => false],
                ['text' => '', 'center' => true],
            ],
            'footer' => [
                ['text' => 'Barang yang sudah dibeli tidak dapat ditukar.', 'center' => true],
            ],
        ];

        $this->actingAs($admin)->from(route('receipt.edit'))
            ->patch(route('receipt.update'), $template)
            ->assertRedirect(route('receipt.edit'))
            ->assertSessionHasNoErrors();

        $this->assertSame($template, BusinessSetting::current()->receipt_template);
        $this->assertDatabaseHas('activity_log', ['subject_type' => BusinessSetting::class, 'event' => 'updated', 'causer_id' => $admin->id]);
    }

    public function test_unknown_variables_and_too_many_lines_are_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $tooMany = array_fill(0, ReceiptTemplateService::MAX_LINES + 1, ['text' => 'Baris', 'center' => true]);

        $this->actingAs($admin)->from(route('receipt.edit'))
            ->patch(route('receipt.update'), [
                'header' => [['text' => 'Telp {telpon}', 'center' => true]],
                'footer' => $tooMany,
            ])
            ->assertRedirect(route('receipt.edit'))
            ->assertSessionHasErrors([
                'header.0.text' => 'Variabel {telpon} tidak dikenal. Pilih variabel dari daftar.',
                'footer' => 'Footer struk maksimal '.ReceiptTemplateService::MAX_LINES.' baris.',
            ]);

        $this->assertSame(
            ReceiptTemplateService::defaultTemplate(),
            app(ReceiptTemplateService::class)->template(),
        );
    }

    public function test_lines_with_empty_variables_are_skipped_when_resolving(): void
    {
        User::factory()->admin()->create();
        BusinessSetting::current()->update([
            'name' => 'Grosir ABC',
            'receipt_template' => [
                'header' => [
                    ['text' => '{nama_bisnis}', 'center' => true],
                    ['text' => '{nama_lokasi} ({kode_lokasi})', 'center' => false],
                    ['text' => 'Telp: {telepon}', 'center' => true],
                    ['text' => '', 'center' => true],
                ],
                'footer' => [['text' => 'Email: {email}', 'center' => true]],
            ],
        ]);
        $location = Location::query()->firstOrFail();
        $location->update(['name' => 'Kemang', 'code' => 'KMG', 'phone' => null, 'email' => null]);

        $this->assertSame([
            'header' => [
                ['text' => 'Grosir ABC', 'center' => true],
                ['text' => 'Kemang (KMG)', 'center' => false],
                ['text' => '', 'center' => true],
            ],
            'footer' => [],
        ], app(ReceiptTemplateService::class)->resolve($location->fresh()));
    }

    public function test_cashier_cannot_update_receipt_settings(): void
    {
        $this->actingAs(User::factory()->create())
            ->patch(route('receipt.update'), ['header' => [], 'footer' => []])
            ->assertForbidden();
    }
}
