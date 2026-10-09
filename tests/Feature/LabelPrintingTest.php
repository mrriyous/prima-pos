<?php

namespace Tests\Feature;

use App\Models\LabelPrintBatch;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LabelPrintingTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_open_label_printing_workspace_and_cashier_cannot(): void
    {
        $manager = User::factory()->manager()->create();
        $cashier = User::factory()->create();
        $unitId = $this->createProduct($manager)->units()->firstOrFail()->id;

        $this->actingAs($manager)->get(route('label-printing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('label-printing/Index')
                ->where('units.total', 2)
                ->where('units.data.0.product_name', 'Kopi Susu')
                ->has('labelTypes', 3)
                ->has('templates', 3));

        $this->actingAs($manager)->get(route('label-printing.index', ['unit' => $unitId]))
            ->assertInertia(fn (Assert $page) => $page->where('units.total', 1));

        $this->actingAs($cashier)->get(route('label-printing.index'))->assertForbidden();
    }

    public function test_products_from_the_product_list_are_scoped_and_their_sale_unit_preselected(): void
    {
        $manager = User::factory()->manager()->create();
        $product = $this->createProduct($manager);
        $this->actingAs($manager)->post(route('products.store'), [
            'name' => 'Teh Manis',
            'sku' => 'TEH-001',
            'cost_price' => 2000,
            'minimum_stock' => 0,
            'is_active' => true,
            'unit_name' => 'Pcs', 'unit_abbreviation' => 'pcs', 'price' => 3000, 'price_wholesale' => 3000, 'barcode' => '8990000000029',
        ])->assertSessionHasNoErrors();

        $this->actingAs($manager)->get(route('label-printing.index', ['products' => [$product->id]]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('units.total', 2)
                ->has('preselectedUnits', 1)
                ->where('preselectedUnits.0.product_id', $product->id)
                ->where('preselectedUnits.0.unit_name', 'Pcs'));

        $this->actingAs($manager)->get(route('label-printing.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('units.total', 3)
                ->has('preselectedUnits', 0));
    }

    public function test_batch_stores_product_unit_snapshots_and_prints_real_code_128_svg(): void
    {
        $manager = User::factory()->manager()->create();
        $product = $this->createProduct($manager);
        $unit = $product->units()->with('barcodes')->orderBy('id')->firstOrFail();

        $response = $this->actingAs($manager)->postJson(route('label-printing.store'), $this->batchPayload($unit->id));

        $response->assertCreated()
            ->assertJsonPath('data.label_type', 'product_barcode')
            ->assertJsonPath('data.total_labels', 3)
            ->assertJsonPath('data.items.0.product_name', 'Kopi Susu');

        $printUrl = $response->json('data.print_url');
        $this->assertIsString($printUrl);

        $batch = LabelPrintBatch::query()->with('items')->firstOrFail();
        $this->assertSame('LBL-'.now()->format('Ymd').'-000001', $batch->batch_number);
        $this->assertSame('KOPI-001', $batch->items->first()->sku);
        $this->assertSame('8990000000005', $batch->items->first()->barcode);
        $this->assertSame(3, $batch->items->first()->quantity);

        $this->actingAs($manager)->get($printUrl)
            ->assertOk()
            ->assertSee($batch->batch_number)
            ->assertSee('<svg', false)
            ->assertSee('8990000000005')
            ->assertSee('KOPI-001')
            ->assertSee('>pcs<', false)
            ->assertSee('SKU')
            ->assertDontSee('Kategori')
            ->assertDontSee('Satuan');

        $this->actingAs($manager)->get(route('label-printing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('history.total', 1)
                ->where('history.data.0.print_url', $printUrl));
    }

    public function test_hiding_barcode_also_hides_the_number_and_emphasizes_price(): void
    {
        $manager = User::factory()->manager()->create();
        $unit = $this->createProduct($manager)->units()->orderBy('id')->firstOrFail();
        $payload = $this->batchPayload($unit->id);
        $payload['options']['show_barcode'] = false;
        $payload['options']['show_barcode_number'] = true;

        $printUrl = $this->actingAs($manager)->postJson(route('label-printing.store'), $payload)
            ->assertCreated()
            ->assertJsonPath('data.options.show_barcode', false)
            ->assertJsonPath('data.options.show_barcode_number', false)
            ->json('data.print_url');

        $this->actingAs($manager)->get($printUrl)
            ->assertOk()
            ->assertDontSee('<svg', false)
            ->assertDontSee('8990000000005')
            ->assertSee('Harga')
            ->assertSee('Kopi Susu');
    }

    public function test_a4_sheet_print_uses_roomier_type_and_keeps_sku_below_price(): void
    {
        $manager = User::factory()->manager()->create();
        $unit = $this->createProduct($manager)->units()->orderBy('id')->firstOrFail();
        $payload = $this->batchPayload($unit->id);
        $payload['template'] = 'a4_3x8';
        $payload['options']['show_barcode'] = false;

        $printUrl = $this->actingAs($manager)->postJson(route('label-printing.store'), $payload)
            ->assertCreated()
            ->assertJsonPath('data.template', 'a4_3x8')
            ->json('data.print_url');

        $this->actingAs($manager)->get($printUrl)
            ->assertOk()
            ->assertSee('size: A4', false)
            ->assertSee('font-size: 15pt', false)
            ->assertSee('flex-shrink: 0', false)
            ->assertSee('Harga')
            ->assertSee('Kopi Susu')
            ->assertSee('KOPI-001')
            ->assertSee('SKU');
    }

    public function test_barcode_label_rejects_units_without_barcode_but_other_label_types_allow_them(): void
    {
        $manager = User::factory()->manager()->create();
        $product = $this->createProduct($manager);
        $unit = $product->units()->orderByDesc('id')->firstOrFail();
        $unit->barcodes()->update(['is_active' => false]);
        $this->actingAs($manager)->postJson(route('label-printing.store'), $this->batchPayload($unit->id))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');

        $unit->barcodes()->forceDelete();

        $this->actingAs($manager)->postJson(route('label-printing.store'), $this->batchPayload($unit->id))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');

        $payload = $this->batchPayload($unit->id);
        $payload['label_type'] = 'shelf_price';
        $this->actingAs($manager)->postJson(route('label-printing.store'), $payload)
            ->assertCreated()
            ->assertJsonPath('data.label_type', 'shelf_price');
    }

    public function test_reprint_creates_a_new_batch_from_original_snapshots(): void
    {
        $manager = User::factory()->manager()->create();
        $product = $this->createProduct($manager);
        $unit = $product->units()->orderBy('id')->firstOrFail();
        $this->actingAs($manager)->postJson(route('label-printing.store'), $this->batchPayload($unit->id))->assertCreated();
        $original = LabelPrintBatch::query()->firstOrFail();

        $product->update(['name' => 'Nama Produk Baru', 'sku' => 'BARU-001']);
        $unit->barcodes()->update(['barcode' => 'NEW-BARCODE']);
        $unit->prices()->update(['amount' => 99999]);

        $response = $this->actingAs($manager)->postJson(route('label-printing.reprint', $original));
        $response->assertCreated()
            ->assertJsonPath('data.reprint_of.batch_number', $original->batch_number)
            ->assertJsonPath('data.items.0.product_name', 'Kopi Susu')
            ->assertJsonPath('data.items.0.barcode', '8990000000005')
            ->assertJsonPath('data.items.0.sale_price', 5000);

        $this->assertDatabaseHas('label_print_batches', ['reprint_of_id' => $original->id]);
        $this->assertSame(2, LabelPrintBatch::query()->count());
    }

    /** @return array<string, mixed> */
    private function batchPayload(int $unitId): array
    {
        return [
            'label_type' => 'product_barcode',
            'template' => 'thermal_40x30',
            'options' => [
                'show_name' => true,
                'show_price' => true,
                'show_unit' => true,
                'show_sku' => true,
                'show_barcode' => true,
                'show_barcode_number' => true,
            ],
            'items' => [['product_unit_id' => $unitId, 'quantity' => 3]],
        ];
    }

    private function createProduct(User $manager): Product
    {
        $this->actingAs($manager)->post(route('products.store'), [
            'name' => 'Kopi Susu',
            'sku' => 'KOPI-001',
            'cost_price' => 3500,
            'minimum_stock' => 5,
            'is_active' => true,
            'unit_name' => 'Pcs', 'unit_abbreviation' => 'pcs', 'price' => 5000, 'price_wholesale' => 5000, 'barcode' => '8990000000005',
        ])->assertSessionHasNoErrors();
        $product = Product::query()->where('sku', 'KOPI-001')->firstOrFail();

        $this->actingAs($manager)->post(route('products.units.store', $product), [
            'name' => 'Dus', 'abbreviation' => 'dus', 'conversion_quantity' => 12, 'price' => 54000, 'price_wholesale' => 54000, 'is_default_purchase_unit' => true,
        ])->assertSessionHasNoErrors();
        $this->actingAs($manager)->post(route('products.barcodes.store', $product), [
            'barcode' => '8990000000012', 'product_unit_id' => $product->units()->where('abbreviation', 'dus')->value('id'),
        ])->assertSessionHasNoErrors();

        return $product;
    }
}
