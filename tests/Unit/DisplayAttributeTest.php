<?php

namespace Tests\Unit;

use App\Models\BusinessSetting;
use App\Models\PaymentMethod;
use App\Models\ProductCategory;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Subscription;
use App\Models\SubscriptionPurchase;
use App\Models\User;
use Tests\TestCase;

class DisplayAttributeTest extends TestCase
{
    public function test_user_initials_and_labels_come_from_accessors(): void
    {
        $user = new User([
            'name' => 'prima mart',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->assertSame('PM', $user->initials);
        $this->assertSame('Admin', $user->role_label);
        $this->assertSame('Aktif', $user->status_label);
        $this->assertSame('', (new User(['name' => '   ']))->initials);
    }

    public function test_sale_discount_percentage_labels_come_from_accessors(): void
    {
        $this->assertSame('10%', Sale::formatPercentage(10));
        $this->assertSame('12,5%', Sale::formatPercentage('12.5000'));
        $this->assertSame('3,33%', Sale::formatPercentage(3.3333));

        $this->assertSame('10%', (new Sale(['receipt_discount_percentage' => 10]))->receipt_discount_percentage_label);
        $this->assertNull((new Sale(['receipt_discount_percentage' => null]))->receipt_discount_percentage_label);

        $entered = new SaleItem(['subtotal' => 20000, 'discount_amount' => 1000, 'discount_percentage' => 5]);
        $this->assertSame('5%', $entered->discount_percentage_label);
        $this->assertSame('5%', $entered->effective_discount_percentage_label);

        $nominal = new SaleItem(['subtotal' => 30000, 'discount_amount' => 1000, 'discount_percentage' => null]);
        $this->assertNull($nominal->discount_percentage_label);
        $this->assertSame('3,33%', $nominal->effective_discount_percentage_label);

        $this->assertNull((new SaleItem(['subtotal' => 10000, 'discount_amount' => 0]))->effective_discount_percentage_label);
    }

    public function test_business_payment_category_and_subscription_display_fields(): void
    {
        $business = new BusinessSetting([
            'name' => ' Toko Prima ',
            'address' => null,
            'phone' => '',
            'location_code' => 'UTAMA',
        ]);
        $method = new PaymentMethod([
            'affects_cash_drawer' => false,
            'is_active' => false,
            'fields' => [
                ['key' => 'referensi', 'label' => 'Referensi', 'required' => true],
            ],
        ]);
        $category = new ProductCategory(['code' => 'MKN', 'name' => 'Makanan']);
        $subscription = new Subscription(['status' => Subscription::STATUS_TRIALING, 'billing_cycle' => 'yearly']);
        $purchase = new SubscriptionPurchase([
            'purchase_type' => SubscriptionPurchase::TYPE_SEAT_ADDITION,
            'seat_delta' => 2,
            'seat_quantity' => 3,
            'billing_cycle' => 'monthly',
            'status' => SubscriptionPurchase::STATUS_PENDING,
            'price' => 99000,
        ]);

        $this->assertSame('Toko Prima', $business->name_display);
        $this->assertSame('—', $business->address_display);
        $this->assertSame('—', $business->phone_display);
        $this->assertSame('Referensi (wajib)', $method->field_summary);
        $this->assertSame('Nonaktif', $method->status_label);
        $this->assertSame('MKN · Makanan', $category->option_label);
        $this->assertSame('Trial', $subscription->status_label);
        $this->assertSame('tahun', $subscription->billing_cycle_period);
        $this->assertSame('Tambah 2 Mesin POS · Bulanan', $purchase->description);
        $this->assertSame('Menunggu', $purchase->status_label);
        $this->assertSame('Rp 99.000', $purchase->price_formatted);
    }
}
