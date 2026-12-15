<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\Color;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $slug, array $over = []): Product
    {
        return Product::create($over + [
            'name' => $slug, 'slugs' => $slug, 'price' => 1000, 'image' => 'x.png',
            'category' => 'Shirt', 'description' => '', 'weight' => 100, 'order' => 1, 'status' => 80,
        ]);
    }

    private function attribute(Product $p, Color $c, string $size, int $status = 80, int $order = 1): Attribute
    {
        return Attribute::create(['product_id' => $p->id, 'color_id' => $c->id, 'size' => $size, 'order' => $order, 'status' => $status]);
    }

    public function test_health_endpoint_is_ok(): void
    {
        $this->get('/up')->assertOk()->assertSee('ok');
    }

    public function test_layout_loads_versioned_assets(): void
    {
        $this->get('/')->assertOk()
            ->assertSeeInOrder(['assets/website/css/hamburger.css?v=', 'assets/website/css/style.css?v=', 'assets/website/js/motion.js?v='], false);
    }

    public function test_size_variants_returns_one_active_attribute_per_size(): void
    {
        $black = Color::create(['name' => 'Black', 'status' => 80]);
        $white = Color::create(['name' => 'White', 'status' => 80]);
        $tee = $this->product('tee');
        $first = $this->attribute($tee, $black, 'M');
        $this->attribute($tee, $white, 'M');               // same size, higher id -> dropped
        $this->attribute($tee, $black, 'L', status: 99);   // inactive -> dropped
        $this->attribute($tee, $black, 'S');

        $loaded = Product::withSizeVariants()->find($tee->id)->attributes;

        $this->assertEqualsCanonicalizing(['M', 'S'], $loaded->pluck('size')->all());
        $this->assertSame($first->id, $loaded->firstWhere('size', 'M')->id);
    }

    public function test_size_variants_does_not_leak_between_products(): void
    {
        $black = Color::create(['name' => 'Black', 'status' => 80]);
        $a = $this->product('a');
        $b = $this->product('b');
        $this->attribute($a, $black, 'M');
        $this->attribute($b, $black, 'M');

        $products = Product::withSizeVariants()->orderBy('id')->get();

        $this->assertCount(1, $products[0]->attributes);
        $this->assertCount(1, $products[1]->attributes);
        $this->assertNotSame($products[0]->attributes[0]->id, $products[1]->attributes[0]->id);
    }

    public function test_size_variants_are_ordered_by_attribute_order(): void
    {
        $black = Color::create(['name' => 'Black', 'status' => 80]);
        $tee = $this->product('tee');
        $this->attribute($tee, $black, 'L', order: 2);
        $this->attribute($tee, $black, 'S', order: 1);

        $this->assertSame(['S', 'L'], Product::withSizeVariants()->find($tee->id)->attributes->pluck('size')->all());
    }
}
