<?php

namespace Tests\Feature\StockReceiving;

use App\Models\Business;
use App\Models\InventoryBalance;
use App\Models\InventoryTransaction;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\StockReceiving;
use App\Models\User;
use App\Services\Inventory\StockReceivingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StockReceivingTest extends TestCase
{
    use RefreshDatabase;

    public function test_saving_a_draft_does_not_change_stock(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 10, cost: 8000);
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();

        $this->actingAs($user)->post(route('stock-receivings.store'), [
            'received_at' => '2026-09-24',
            'reason' => StockReceiving::REASON_SUPPLIER_PURCHASE,
            'notes' => 'Draft uji',
            'items' => [[
                'product_id' => $product->id,
                'unit_id' => $unit->id,
                'quantity' => 5,
                'unit_cost' => 9000,
            ]],
        ])->assertRedirect();

        $this->assertDatabaseHas('stock_receivings', [
            'status' => StockReceiving::STATUS_DRAFT,
            'notes' => 'Draft uji',
        ]);
        $this->assertSame(10.0, (float) InventoryBalance::query()->where('product_id', $product->id)->value('quantity'));
        $this->assertSame(0, InventoryTransaction::query()->count());
    }

    public function test_completing_increases_all_product_stocks_correctly(): void
    {
        $user = User::factory()->manager()->create();
        $first = $this->createProduct(stock: 10, cost: 8000, name: 'Produk A');
        $second = $this->createProduct(stock: 3, cost: 5000, name: 'Produk B');
        $firstUnit = $first->units()->where('is_base_unit', true)->firstOrFail();
        $secondUnit = $second->units()->where('is_base_unit', true)->firstOrFail();

        $store = $this->actingAs($user)->post(route('stock-receivings.store'), [
            'received_at' => '2026-09-24',
            'reason' => StockReceiving::REASON_SUPPLIER_PURCHASE,
            'items' => [
                [
                    'product_id' => $first->id,
                    'unit_id' => $firstUnit->id,
                    'quantity' => 5,
                    'unit_cost' => 10000,
                ],
                [
                    'product_id' => $second->id,
                    'unit_id' => $secondUnit->id,
                    'quantity' => 2,
                    'unit_cost' => 6000,
                ],
            ],
            'complete' => true,
        ]);

        $receiving = StockReceiving::query()->firstOrFail();
        $store->assertRedirect(route('stock-receivings.show', $receiving));

        $this->assertSame(StockReceiving::STATUS_COMPLETED, $receiving->status);
        $this->assertSame(15.0, (float) InventoryBalance::query()->where('product_id', $first->id)->value('quantity'));
        $this->assertSame(5.0, (float) InventoryBalance::query()->where('product_id', $second->id)->value('quantity'));
        $first->refresh();
        $second->refresh();
        $this->assertSame(8000.0, (float) $first->cost_price);
        $this->assertSame(5000.0, (float) $second->cost_price);
        $this->assertSame(
            (float) InventoryBalance::query()->where('product_id', $first->id)->value('average_cost'),
            (float) $first->average_cost_price,
        );
        $this->assertNotSame(8000.0, (float) $first->average_cost_price);
        $this->assertSame(2, InventoryTransaction::query()->where('reference_type', $receiving->getMorphClass())->count());

        $this->actingAs($user)->get(route('stock-receivings.show', $receiving))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('receiving.items.0.old_stock_label', '10')
                ->where('receiving.items.0.new_stock_label', '15')
                ->where('receiving.items.0.unit_cost_label', 'Rp 10.000')
                ->where('receiving.items.0.subtotal_label', 'Rp 50.000')
                ->where('receiving.total_cost_label', 'Rp 62.000'));
    }

    public function test_blank_line_cost_uses_the_product_default_and_keeps_it(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 0, cost: 8000);
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();

        $this->actingAs($user)->post(route('stock-receivings.store'), [
            'received_at' => '2026-09-24',
            'reason' => StockReceiving::REASON_SUPPLIER_PURCHASE,
            'items' => [[
                'product_id' => $product->id,
                'unit_id' => $unit->id,
                'quantity' => 4,
            ]],
            'complete' => true,
        ])->assertRedirect();

        $product->refresh();
        $this->assertSame(8000.0, (float) $product->cost_price);
        $this->assertSame(8000.0, (float) $product->average_cost_price);
        $this->assertSame(8000.0, (float) InventoryBalance::query()->where('product_id', $product->id)->value('average_cost'));
    }

    public function test_product_search_exposes_the_default_cost_for_receiving(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 10, cost: 8000);

        $this->actingAs($user)->getJson(route('stock-receivings.products.search', ['q' => $product->sku]))
            ->assertOk()
            ->assertJsonPath('data.0.cost_price', 8000);
    }

    public function test_unit_conversion_is_applied_on_complete(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 0, cost: 0);
        $carton = ProductUnit::create([
            'product_id' => $product->id,
            'name' => 'Karton',
            'abbreviation' => 'ctn',
            'conversion_quantity' => 10,
            'is_base_unit' => false,
            'is_default_sale_unit' => false,
            'is_default_purchase_unit' => true,
            'is_active' => true,
        ]);

        $this->actingAs($user)->post(route('stock-receivings.store'), [
            'received_at' => '2026-09-24',
            'reason' => StockReceiving::REASON_SUPPLIER_PURCHASE,
            'items' => [[
                'product_id' => $product->id,
                'unit_id' => $carton->id,
                'quantity' => 2,
                'unit_cost' => 90000,
            ]],
            'complete' => true,
        ])->assertRedirect();

        $balance = InventoryBalance::query()->where('product_id', $product->id)->firstOrFail();
        $this->assertSame(20.0, (float) $balance->quantity);
        $this->assertSame(9000.0, (float) $balance->average_cost);
        $this->assertDatabaseHas('stock_receiving_items', [
            'product_id' => $product->id,
            'unit_id' => $carton->id,
            'quantity' => 2,
            'base_quantity' => 20,
            'old_stock' => 0,
            'new_stock' => 20,
        ]);
    }

    public function test_stock_movements_are_created_for_each_line(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 1, cost: 1000);
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();

        $this->actingAs($user)->post(route('stock-receivings.store'), [
            'received_at' => '2026-09-24',
            'reason' => StockReceiving::REASON_OPENING_STOCK,
            'items' => [[
                'product_id' => $product->id,
                'unit_id' => $unit->id,
                'quantity' => 4,
                'unit_cost' => 1000,
            ]],
            'complete' => true,
        ])->assertRedirect();

        $receiving = StockReceiving::query()->firstOrFail();
        $this->assertDatabaseHas('inventory_transactions', [
            'type' => 'opening_balance',
            'reference_type' => $receiving->getMorphClass(),
            'reference_id' => $receiving->id,
        ]);
        $this->assertDatabaseHas('inventory_transaction_lines', [
            'product_id' => $product->id,
            'quantity' => 4,
            'base_quantity' => 4,
            'balance_quantity_after' => 5,
        ]);
    }

    public function test_repeating_completion_returns_the_document_without_posting_stock_twice(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 5, cost: 2000);
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();

        $this->actingAs($user)->post(route('stock-receivings.store'), [
            'received_at' => '2026-09-24',
            'reason' => StockReceiving::REASON_BONUS,
            'items' => [[
                'product_id' => $product->id,
                'unit_id' => $unit->id,
                'quantity' => 3,
                'unit_cost' => 0,
            ]],
            'complete' => true,
        ])->assertRedirect();

        $receiving = StockReceiving::query()->firstOrFail();
        $this->actingAs($user)->from(route('stock-receivings.show', $receiving))
            ->post(route('stock-receivings.complete', $receiving))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(8.0, (float) InventoryBalance::query()->where('product_id', $product->id)->value('quantity'));
        $this->assertSame(1, InventoryTransaction::query()->count());
    }

    public function test_a_draft_with_a_deleted_product_cannot_be_completed_but_still_shows_it(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 5, cost: 2000, name: 'Teh Lama');
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();
        $this->actingAs($user)->post(route('stock-receivings.store'), [
            'received_at' => '2026-09-24',
            'reason' => StockReceiving::REASON_BONUS,
            'items' => [['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 3, 'unit_cost' => 0]],
        ])->assertRedirect();
        $receiving = StockReceiving::query()->firstOrFail();
        $product->delete();

        $this->actingAs($user)->get(route('stock-receivings.show', $receiving))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('receiving.items.0.product_name', 'Teh Lama')
                ->where('receiving.branch', 'Toko Utama'));
        $this->actingAs($user)->from(route('stock-receivings.show', $receiving))
            ->post(route('stock-receivings.complete', $receiving))
            ->assertSessionHasErrors('items');

        $this->assertSame(StockReceiving::STATUS_DRAFT, $receiving->refresh()->status);
        $this->assertSame(0, InventoryTransaction::query()->where('type', 'stock_receipt')->count());
    }

    public function test_invalid_or_zero_quantities_are_rejected(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 5, cost: 2000);
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();

        $this->actingAs($user)->from(route('stock-receivings.create'))
            ->post(route('stock-receivings.store'), [
                'received_at' => '2026-09-24',
                'reason' => StockReceiving::REASON_OTHER,
                'items' => [[
                    'product_id' => $product->id,
                    'unit_id' => $unit->id,
                    'quantity' => 0,
                    'unit_cost' => 1000,
                ]],
            ])
            ->assertRedirect(route('stock-receivings.create'))
            ->assertSessionHasErrors('items.0.quantity');

        $this->assertSame(0, StockReceiving::query()->count());
        $this->assertSame(5.0, (float) InventoryBalance::query()->where('product_id', $product->id)->value('quantity'));
    }

    public function test_duplicate_product_and_unit_lines_are_rejected(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 5, cost: 2000);
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();

        $this->actingAs($user)->from(route('stock-receivings.create'))
            ->post(route('stock-receivings.store'), [
                'received_at' => '2026-09-24',
                'reason' => StockReceiving::REASON_OTHER,
                'items' => [
                    [
                        'product_id' => $product->id,
                        'unit_id' => $unit->id,
                        'quantity' => 1,
                        'unit_cost' => 1000,
                    ],
                    [
                        'product_id' => $product->id,
                        'unit_id' => $unit->id,
                        'quantity' => 2,
                        'unit_cost' => 1000,
                    ],
                ],
            ])
            ->assertRedirect(route('stock-receivings.create'))
            ->assertSessionHasErrors('items.1.unit_id');
    }

    public function test_unauthorized_users_cannot_complete_a_receiving(): void
    {
        $cashier = User::factory()->create();
        $manager = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 5, cost: 2000);
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();

        $receiving = app(StockReceivingService::class)->createDraft($manager, [
            'received_at' => now()->toDateTimeString(),
            'reason' => StockReceiving::REASON_OTHER,
            'items' => [[
                'product_id' => $product->id,
                'unit_id' => $unit->id,
                'quantity' => 2,
                'unit_cost' => 1000,
            ]],
        ]);

        $this->actingAs($cashier)
            ->post(route('stock-receivings.complete', $receiving))
            ->assertForbidden();

        $this->assertSame(StockReceiving::STATUS_DRAFT, $receiving->fresh()->status);
        $this->assertSame(5.0, (float) InventoryBalance::query()->where('product_id', $product->id)->value('quantity'));
    }

    public function test_failure_on_one_item_rolls_back_the_entire_submission(): void
    {
        $user = User::factory()->manager()->create();
        $first = $this->createProduct(stock: 10, cost: 1000, name: 'Produk OK');
        $second = $this->createProduct(stock: 4, cost: 2000, name: 'Produk Gagal');
        $firstUnit = $first->units()->where('is_base_unit', true)->firstOrFail();
        $secondUnit = $second->units()->where('is_base_unit', true)->firstOrFail();

        $receiving = app(StockReceivingService::class)->createDraft($user, [
            'received_at' => now()->toDateTimeString(),
            'reason' => StockReceiving::REASON_SUPPLIER_PURCHASE,
            'items' => [
                [
                    'product_id' => $first->id,
                    'unit_id' => $firstUnit->id,
                    'quantity' => 5,
                    'unit_cost' => 1000,
                ],
                [
                    'product_id' => $second->id,
                    'unit_id' => $secondUnit->id,
                    'quantity' => 3,
                    'unit_cost' => 2000,
                ],
            ],
        ]);

        $secondUnit->update(['is_active' => false]);

        $this->actingAs($user)->from(route('stock-receivings.edit', $receiving))
            ->post(route('stock-receivings.complete', $receiving))
            ->assertRedirect()
            ->assertSessionHasErrors('items');

        $this->assertSame(StockReceiving::STATUS_DRAFT, $receiving->fresh()->status);
        $this->assertSame(10.0, (float) InventoryBalance::query()->where('product_id', $first->id)->value('quantity'));
        $this->assertSame(4.0, (float) InventoryBalance::query()->where('product_id', $second->id)->value('quantity'));
        $this->assertSame(0, InventoryTransaction::query()->count());
    }

    public function test_completed_document_cannot_be_edited_or_deleted(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 2, cost: 1000);
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();

        $this->actingAs($user)->post(route('stock-receivings.store'), [
            'received_at' => '2026-09-24',
            'reason' => StockReceiving::REASON_OTHER,
            'items' => [[
                'product_id' => $product->id,
                'unit_id' => $unit->id,
                'quantity' => 1,
                'unit_cost' => 1000,
            ]],
            'complete' => true,
        ])->assertRedirect();

        $receiving = StockReceiving::query()->firstOrFail();

        $this->actingAs($user)->put(route('stock-receivings.update', $receiving), [
            'received_at' => '2026-09-24',
            'reason' => StockReceiving::REASON_OTHER,
            'items' => [[
                'product_id' => $product->id,
                'unit_id' => $unit->id,
                'quantity' => 9,
                'unit_cost' => 1000,
            ]],
        ])->assertSessionHasErrors('receiving');

        $this->actingAs($user)->delete(route('stock-receivings.destroy', $receiving))
            ->assertSessionHasErrors('receiving');

        $this->assertNull($receiving->fresh()->deleted_at);
        $this->assertSame(3.0, (float) InventoryBalance::query()->where('product_id', $product->id)->value('quantity'));
    }

    public function test_detail_page_is_addressed_by_number_within_the_current_business(): void
    {
        $user = User::factory()->admin()->create();
        $own = $this->createReceiving($user, 'SR-20261010-0001');

        $otherBusiness = Business::query()->create(['name' => 'Toko Lain', 'slug' => 'toko-lain-receiving', 'status' => Business::STATUS_ACTIVE]);
        $otherLocation = Location::withoutGlobalScopes()->create([
            'business_id' => $otherBusiness->id, 'name' => 'Toko Lain', 'code' => 'LAIN',
            'timezone' => 'Asia/Jakarta', 'timezone_offset' => 420, 'is_active' => true,
        ]);
        $otherUser = User::factory()->admin()->create(['business_id' => $otherBusiness->id, 'location_id' => $otherLocation->id]);
        $this->createReceiving($otherUser, 'SR-20261010-0001');

        $this->assertSame('/stock-receivings/SR-20261010-0001', route('stock-receivings.show', $own, false));
        $this->actingAs($user)->get('/stock-receivings/SR-20261010-0001')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('receiving.id', $own->id));
        $this->actingAs($user)->get('/stock-receivings/'.$own->id)->assertNotFound();
    }

    private function createReceiving(User $user, string $number): StockReceiving
    {
        return StockReceiving::withoutGlobalScopes()->create([
            'business_id' => $user->business_id,
            'location_id' => $user->location_id,
            'number' => $number,
            'received_at' => now(),
            'reason' => StockReceiving::REASON_OTHER,
            'status' => StockReceiving::STATUS_COMPLETED,
            'completed_at' => now(),
            'created_by' => $user->id,
        ]);
    }

    private function createProduct(int $stock, float $cost, string $name = 'Biskuit Kelapa'): Product
    {
        $category = ProductCategory::query()->first() ?? ProductCategory::create([
            'name' => 'Makanan',
            'slug' => 'makanan-'.str()->lower(str()->random(6)),
            'is_active' => true,
        ]);

        return $this->seedProduct([
            'product_category_id' => $category->id,
            'name' => $name,
            'sku' => 'SKU-'.str()->upper(str()->random(6)),
            'barcode' => (string) fake()->unique()->numberBetween(1000000000, 9999999999),
            'unit' => 'pcs',
            'cost_price' => $cost,
            'selling_price' => 12500,
            'stock_quantity' => $stock,
            'minimum_stock' => 2,
            'is_active' => true,
        ]);
    }
}
