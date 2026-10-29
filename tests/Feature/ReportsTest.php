<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\User;
use App\Services\Sales\SaleReturnService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\OperatesCashierShifts;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use OperatesCashierShifts;
    use RefreshDatabase;

    public function test_report_catalog_exposes_six_reports_to_management_users(): void
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager)->get(route('reports.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('reports/Index')
                ->has('reports', 6)
                ->where('reports.0.slug', 'sales-summary')
                ->where('reports.5.slug', 'shift-cash'));

        $this->actingAs(User::factory()->create())->get(route('reports.index'))->assertForbidden();
    }

    public function test_all_six_reports_use_event_based_sales_return_and_void_totals(): void
    {
        $manager = User::factory()->manager()->create();
        $cashier = User::factory()->create();
        $product = $this->seedProduct([
            'name' => 'Kopi Prima',
            'sku' => 'KOPI-01',
            'unit' => 'pcs',
            'cost_price' => 4000,
            'average_cost_price' => 4000,
            'selling_price' => 10000,
            'stock_quantity' => 20,
            'minimum_stock' => 2,
            'is_active' => true,
        ]);
        $shift = $this->openShift($cashier);
        $sale = $this->checkout($shift, $product, 2, 20000);
        $voidedSale = $this->checkout($shift, $product, 1, 10000);

        app(SaleReturnService::class)->refund(
            $cashier,
            $sale,
            [[
                'sale_item_id' => $sale->items()->value('id'),
                'quantity' => 1,
                'disposition' => SaleReturnItem::DISPOSITION_SELLABLE,
                'reason' => 'customer_request',
            ]],
            'Permintaan pelanggan',
            processingShiftId: $shift->id,
            approver: $manager,
            refundMethod: Sale::PAYMENT_CASH,
            approvalMethod: SaleReturn::APPROVAL_MANAGER_ACCOUNT,
        );
        app(SaleReturnService::class)->void($manager, $voidedSale, 'Kesalahan input barang');

        $this->assertSame(Sale::STATUS_PARTIALLY_REFUNDED, $sale->fresh()->status);

        $shift->update([
            'status' => CashierShift::STATUS_CLOSED,
            'expected_closing_balance' => 110000,
            'closing_counted_balance' => 109000,
            'difference' => -1000,
            'closed_at' => now(),
        ]);
        $today = $sale->fresh()->local_date->format('Y-m-d');
        $query = ['from' => $today, 'to' => $today];

        $expected = [
            'sales-summary' => ['net_sales', 10000.0],
            'sales-by-product' => ['net_sales', 10000.0],
            'sales-by-payment-method' => ['net', 10000.0],
            'gross-profit' => ['gross_profit', 6000.0],
            'returns-and-voids' => ['return_amount', 10000.0],
            'shift-cash' => ['difference', -1000.0],
        ];

        foreach ($expected as $slug => [$key, $value]) {
            $response = $this->actingAs($manager)->get(route('reports.show', ['reportSlug' => $slug, ...$query]));
            $response->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('reports/Show')
                ->where('report.slug', $slug));
            $kpis = collect($response->viewData('page')['props']['payload']['kpis']);
            $this->assertTrue(
                $kpis->contains(fn (array $kpi): bool => $kpi['key'] === $key && (float) $kpi['value_raw'] === $value),
                "$slug did not report $key as $value. Actual KPIs: ".$kpis->toJson(),
            );

            if ($slug === 'sales-summary') {
                $payload = $response->viewData('page')['props']['payload'];

                $this->assertSame([10000.0], $payload['chart']['datasets'][0]['data']);
                $this->assertSame(1, $payload['table']['rows'][0]['transactions']);
                $this->assertSame('Rp 20.000', $payload['table']['rows'][0]['gross_sales']);
                $this->assertSame('Rp 10.000', $payload['table']['rows'][0]['returns']);
                $this->assertSame('Rp 10.000', $payload['table']['rows'][0]['net_sales']);
            }
        }

        $this->actingAs($manager)->get(route('reports.show', ['reportSlug' => 'returns-and-voids', ...$query]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('payload.kpis', fn ($kpis): bool => collect($kpis)->contains(
                    fn (array $kpi): bool => $kpi['key'] === 'void_amount' && (float) $kpi['value_raw'] === 10000.0
                ))
                ->where('payload.chart.datasets.0.data.0', 10000)
                ->where('payload.chart.datasets.1.data.0', 10000));
    }

    public function test_report_csv_export_uses_the_active_filters(): void
    {
        $manager = User::factory()->manager()->create();
        $today = now()->format('Y-m-d');

        $this->actingAs($manager)->get(route('reports.export', [
            'reportSlug' => 'sales-summary',
            'from' => $today,
            'to' => $today,
        ]))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertDownload("sales-summary-$today-$today.csv");
    }
}
