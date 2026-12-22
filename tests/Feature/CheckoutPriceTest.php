<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariation;
use App\Services\CheckoutService;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Checkout must charge what the product page shows. */
class CheckoutPriceTest extends TestCase
{
    public $mockConsoleOutput = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'sqlite') {
            $this->fail('These tests must use sqlite, not '.config('database.default'));
        }
        // Some older migrations have MySQL-only SQL. The tables used here do not need them.
        foreach (glob(database_path('migrations/*.php')) as $file) {
            try {
                (require $file)->up();
            } catch (\Throwable) {
            }
        }
        $this->assertTrue(Schema::hasTable('product_price_tiers') && Schema::hasTable('product_variations'));
    }

    private function product(array $data = []): Product
    {
        static $n = 0;
        $n++;

        return Product::create($data + ['name' => 'Sign holder '.$n, 'slug' => 'sign-holder-'.$n, 'price' => 3625, 'status' => 'published']);
    }

    private function price(Product $product, int $qty, ?ProductVariation $variation = null): float
    {
        return app(CheckoutService::class)->unitPrice($product, $variation, $qty);
    }

    public function test_volume_pricing_is_charged(): void
    {
        $product = $this->product();
        foreach ([[2, 2, 3300], [3, 5, 3200], [201, null, 2495]] as [$min, $max, $price]) {
            $product->priceTiers()->create(['min_qty' => $min, 'max_qty' => $max, 'unit_price' => $price]);
        }

        $this->assertSame(3625.0, $this->price($product, 1));
        $this->assertSame(3300.0, $this->price($product, 2));
        $this->assertSame(3200.0, $this->price($product, 4));
        $this->assertSame(3200.0, $this->price($product, 150)); // a gap uses the tier below
        $this->assertSame(2495.0, $this->price($product, 500));
    }

    public function test_sale_price_is_charged(): void
    {
        $this->assertSame(3000.0, $this->price($this->product(['compare_price' => 3000]), 1));
        $this->assertSame(3625.0, $this->price($this->product(['compare_price' => 4000]), 1)); // higher: not a sale
    }

    public function test_variation_uses_its_own_tiers_or_else_those_of_the_product(): void
    {
        $product = $this->product();
        $product->priceTiers()->create(['min_qty' => 10, 'unit_price' => 3000]);
        $a4 = ProductVariation::create(['product_id' => $product->id, 'price' => 4000, 'sale_price' => 3800, 'attributes' => ['Size' => 'A4']]);
        $a5 = ProductVariation::create(['product_id' => $product->id, 'price' => 2500, 'attributes' => ['Size' => 'A5']]);
        $a4->priceTiers()->create(['product_id' => $product->id, 'min_qty' => 5, 'unit_price' => 3500]);

        $this->assertSame(3800.0, $this->price($product, 1, $a4));
        $this->assertSame(3500.0, $this->price($product, 20, $a4));
        $this->assertSame(2500.0, $this->price($product, 1, $a5));
        $this->assertSame(3000.0, $this->price($product, 10, $a5));
    }
}
