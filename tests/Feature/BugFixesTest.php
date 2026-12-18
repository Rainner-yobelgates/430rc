<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\Color;
use App\Models\Gallery;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BugFixesTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $over = []): Product
    {
        return Product::create($over + [
            'name' => 'Test Tee', 'slugs' => 'test-tee', 'price' => 250000, 'image' => 'x.png',
            'category' => 'Shirt', 'description' => '<p>Tee</p>', 'weight' => 300, 'order' => 1, 'status' => 80,
        ]);
    }

    private function admin(): User
    {
        return User::forceCreate(['name' => 'owner', 'email' => 'owner@test.local', 'password' => bcrypt('x')]);
    }

    public function test_public_pages_render(): void
    {
        $this->product();

        foreach (['/', '/products', '/products/test-tee/detail', '/cart', '/workout-program', '/running-program'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_detail_whatsapp_link_reads_the_selected_size(): void
    {
        $this->product();

        $this->get('/products/test-tee/detail')->assertSee("input[name=\"size\"]:checked", false);
    }

    public function test_cart_rebuilds_whatsapp_link_when_address_changes(): void
    {
        $this->get('/cart')->assertSee('linkArgs', false);
    }

    public function test_search_result_links_to_product_detail(): void
    {
        $this->product();

        $this->get('/products')->assertSee('/products/:slug/detail', false);
        $this->getJson('/products?search=Tee', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonPath('data.0.slugs', 'test-tee');
    }

    public function test_workout_page_uses_the_workout_video(): void
    {
        Setting::create(['title' => 'a', 'key' => 'running-video', 'value' => 'uploads/program/running.mp4']);
        Setting::create(['title' => 'b', 'key' => 'workout-video', 'value' => 'uploads/program/workout.mp4']);

        $this->get('/workout-program')->assertSee('workout.mp4')->assertDontSee('running.mp4');
    }

    public function test_admin_product_table_shows_sold_status(): void
    {
        $this->product();
        $this->product(['name' => 'Sold Bottle', 'slugs' => 'sold-bottle', 'status' => 98]);

        $this->actingAs($this->admin())
            ->getJson('/panel/product/data', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('Sold')
            ->assertSee('Active');
    }

    public function test_product_edit_preselects_saved_category(): void
    {
        $product = $this->product(['category' => 'Drinking Bottle']);

        $this->actingAs($this->admin())
            ->get("/panel/product/{$product->id}/edit")
            ->assertOk()
            ->assertSeeInOrder(['value="Drinking Bottle"', 'selected'], false);
    }

    public function test_gallery_status_is_mass_assignable(): void
    {
        $gallery = Gallery::create(['image' => 'g.png', 'order' => 1, 'status' => 99]);
        $gallery->update(['status' => 80]);

        $this->assertSame(80, (int) $gallery->fresh()->status);
    }

    public function test_routes_can_be_cached_for_production(): void
    {
        // route:cache fails when two routes share a name; entrypoint.sh runs it on every deploy.
        $this->artisan('route:cache')->assertSuccessful();
        $this->artisan('route:clear');
    }

    public function test_admin_pages_require_login(): void
    {
        $this->get('/panel/dashboard')->assertRedirect();
    }

    public function test_attribute_rows_load_for_detail_page(): void
    {
        $product = $this->product();
        $black = Color::create(['name' => 'Black', 'status' => 80]);
        Attribute::create(['product_id' => $product->id, 'color_id' => $black->id, 'size' => 'M', 'order' => 1, 'status' => 80]);

        $this->get('/products/test-tee/detail')->assertOk()->assertSee('Black');
    }
}
