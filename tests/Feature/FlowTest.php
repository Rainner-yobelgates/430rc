<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\Color;
use App\Models\Faq;
use App\Models\Gallery;
use App\Models\Image;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FlowTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::forceCreate(['name' => 'owner', 'email' => 'owner@test.local', 'password' => bcrypt('x')]);
    }

    private function product(array $over = []): Product
    {
        return Product::create($over + [
            'name' => 'Tee', 'slugs' => 'tee', 'price' => 100000, 'image' => 'uploads/product/a.png',
            'category' => 'Shirt', 'description' => '<p>d</p>', 'weight' => 200, 'order' => 1, 'status' => 80,
        ]);
    }

    private function variant(Product $product, string $size = 'S', ?Color $color = null): Attribute
    {
        $color ??= Color::create(['name' => 'Black', 'status' => 80]);

        return Attribute::create(['product_id' => $product->id, 'color_id' => $color->id, 'size' => $size, 'order' => 1, 'status' => 80]);
    }

    private function productForm(array $over = []): array
    {
        return $over + [
            'name' => 'Tee', 'price' => 100000, 'category' => 'Shirt', 'description' => 'd',
            'weight' => 200, 'order' => 1, 'status' => 80,
        ];
    }

    public function test_every_admin_page_and_table_renders(): void
    {
        $this->actingAs($this->admin());
        $product = $this->product();
        $attribute = $this->variant($product);
        $image = Image::create(['product_id' => $product->id, 'image' => 'uploads/product/gallery/b.png', 'status' => 80]);
        $ids = [
            'faq' => Faq::create(['title' => 't', 'content' => 'c', 'order' => 1, 'status' => 80])->id,
            'gallery' => Gallery::create(['image' => 'uploads/gallery/c.png', 'order' => 1, 'status' => 80])->id,
            'color' => $attribute->color_id,
            'voucher' => Voucher::create(['name' => 'n', 'code' => 'c', 'amount' => 1, 'status' => 80])->id,
            'product' => $product->id,
            'attribute' => $attribute->id,
            'image' => $image->id,
        ];

        $checked = 0;
        foreach (app('router')->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'panel/') || ! in_array('GET', $route->methods()) || str_ends_with($route->uri(), 'log-out')) {
                continue;
            }
            $url = preg_replace_callback('/\{(\w+)(?::\w+)?\}/', fn ($m) => $ids[$m[1]], $route->uri());
            $headers = str_ends_with($url, '/data') ? ['X-Requested-With' => 'XMLHttpRequest'] : [];
            $response = $this->get('/' . $url, $headers);
            $this->assertSame(200, $response->status(), "GET /$url");
            $checked++;
        }
        $this->assertGreaterThan(35, $checked);
    }

    public function test_admin_can_create_edit_and_delete_simple_records(): void
    {
        $this->actingAs($this->admin());

        foreach ([
            ['faq', Faq::class, ['title' => 't', 'content' => 'c', 'order' => 1, 'status' => 80], 'title'],
            ['color', Color::class, ['name' => 'Red', 'status' => 80], 'name'],
            ['voucher', Voucher::class, ['name' => 'n', 'code' => 'C1', 'amount' => 5, 'status' => 80], 'name'],
        ] as [$name, $model, $data, $field]) {
            $this->post("/panel/$name/store", $data)->assertSessionHasNoErrors()->assertRedirect();
            $row = $model::firstOrFail();
            $this->patch("/panel/$name/{$row->id}/update", [$field => 'Changed'] + $data)->assertSessionHasNoErrors();
            $this->assertSame('Changed', $row->fresh()->$field);
            $this->delete("/panel/$name/{$row->id}/delete")->assertRedirect();
            $this->assertSame(0, $model::count());
        }
    }

    public function test_replacing_or_deleting_uploads_removes_the_old_files(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin());

        $this->post('/panel/product/store', $this->productForm(['image' => UploadedFile::fake()->image('a.png')]))->assertSessionHasNoErrors();
        $product = Product::firstOrFail();
        $first = $product->image;
        $this->patch("/panel/product/{$product->id}/update", $this->productForm(['image' => UploadedFile::fake()->image('b.png')]));
        Storage::disk('public')->assertMissing($first);

        $this->post("/panel/product/{$product->id}/image/store", ['status' => 80, 'image' => UploadedFile::fake()->image('g.png')])->assertSessionHasNoErrors();
        $extra = Image::firstOrFail()->image;
        $main = $product->fresh()->image;
        $this->delete("/panel/product/{$product->id}/delete");
        Storage::disk('public')->assertMissing([$main, $extra]);

        $this->post('/panel/gallery/store', ['order' => 1, 'status' => 80, 'image' => UploadedFile::fake()->image('c.png')])->assertSessionHasNoErrors();
        $gallery = Gallery::firstOrFail();
        $old = $gallery->image;
        $this->patch("/panel/gallery/{$gallery->id}/update", ['order' => 1, 'status' => 80, 'image' => UploadedFile::fake()->image('d.png')]);
        Storage::disk('public')->assertMissing($old);
        $new = $gallery->fresh()->image;
        $this->delete("/panel/gallery/{$gallery->id}/delete");
        Storage::disk('public')->assertMissing($new);

        $this->patch('/panel/setting/update', ['header' => UploadedFile::fake()->image('h.png')]);
        $header = Setting::where('key', 'header')->value('value');
        $this->patch('/panel/setting/update', ['header' => UploadedFile::fake()->image('i.png')]);
        Storage::disk('public')->assertMissing($header);
    }

    public function test_settings_save_when_optional_fields_are_left_empty(): void
    {
        $this->actingAs($this->admin());

        $this->patch('/panel/setting/update', ['whatsapp' => '', 'instagram' => '', 'location' => 'Jakarta'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Jakarta', Setting::where('key', 'location')->value('value'));
    }

    public function test_two_products_with_the_same_name_get_different_links(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin());

        foreach ([1, 2] as $i) {
            $this->post('/panel/product/store', $this->productForm(['image' => UploadedFile::fake()->image('a.png')]));
        }
        $this->assertSame(2, Product::pluck('slugs')->unique()->count());

        // Saving again must keep a product's own link.
        $first = Product::orderBy('id')->first();
        $this->patch("/panel/product/{$first->id}/update", $this->productForm());
        $this->assertSame('tee', $first->fresh()->slugs);
    }

    public function test_editing_a_variant_cannot_duplicate_another(): void
    {
        $this->actingAs($this->admin());
        $product = $this->product();
        $small = $this->variant($product, 'S');
        $medium = $this->variant($product, 'M', Color::find($small->color_id));

        $data = ['color_id' => $small->color_id, 'size' => 'S', 'order' => 1, 'status' => 80];
        $this->patch("/panel/product/{$product->id}/attribute/{$medium->id}/update", $data)->assertSessionHasErrors('color_id');
        $this->patch("/panel/product/{$product->id}/attribute/{$small->id}/update", $data)->assertSessionHasNoErrors();
    }

    public function test_only_a_real_variant_can_be_added_to_the_bag(): void
    {
        $product = $this->product();
        $variant = $this->variant($product);

        foreach ([[], ['color' => 999, 'size' => 'S'], ['color' => $variant->color_id, 'size' => 'XL']] as $bad) {
            $this->post('/add-to-cart', ['product_id' => $product->id] + $bad)->assertSessionHas('error');
        }
        $this->assertEmpty(session('cart', []));

        $this->post('/add-to-cart', ['product_id' => $product->id, 'color' => $variant->color_id, 'size' => 'S'])
            ->assertSessionHas('success');
    }

    public function test_sold_and_inactive_products_are_shown_but_cannot_be_bought(): void
    {
        $product = $this->product();
        $variant = $this->variant($product);
        $buy = ['product_id' => $product->id, 'color' => $variant->color_id, 'size' => 'S'];

        foreach ([98 => 'Sold', 99 => 'Out of Stock'] as $status => $label) {
            $product->update(['status' => $status]);

            foreach (['/', '/products', '/products/tee/detail'] as $page) {
                $this->get($page)->assertOk()->assertSee(">$label<", false);
            }
            $this->get('/products/tee/detail')->assertDontSee('submit-bag btn', false)->assertDontSee('id="whatsapp-link"', false);
            $this->get('/products?search=Tee', ['X-Requested-With' => 'XMLHttpRequest'])->assertJsonPath('data.0.stock_label', $label);
            $this->post('/add-to-cart', $buy)->assertSessionHas('error');
            $this->assertEmpty(session('cart', []));
        }

        $product->update(['status' => 80]);
        $this->get('/products/tee/detail')->assertSee('submit-bag btn', false)->assertDontSee('>Out of Stock<', false);
        $this->post('/add-to-cart', $buy)->assertSessionHas('success');
    }

    public function test_bag_cannot_be_ordered_once_an_item_is_sold(): void
    {
        $product = $this->product();
        $variant = $this->variant($product);
        $this->post('/add-to-cart', ['product_id' => $product->id, 'color' => $variant->color_id, 'size' => 'S']);
        $this->get('/cart')->assertSee('const blocked = false', false);

        $product->update(['status' => 98]);
        $this->get('/cart')->assertSee('const blocked = true', false)->assertSee('Remove this item');

        // Deleting the product altogether blocks it too.
        $product->delete();
        $this->get('/cart')->assertOk()->assertSee('const blocked = true', false);
    }

    public function test_bag_stays_usable_after_removing_the_first_item(): void
    {
        $product = $this->product();
        $small = $this->variant($product, 'S');
        $this->variant($product, 'M', Color::find($small->color_id));
        foreach (['S', 'M'] as $size) {
            $this->post('/add-to-cart', ['product_id' => $product->id, 'color' => $small->color_id, 'size' => $size]);
        }
        $this->delete('/delete-cart/0');

        // The script loops over this as a list; an object here breaks "Process Order".
        $html = $this->get('/cart')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/let cart = (JSON\.parse\(\'\[|\[)/', $html);
    }

    public function test_bag_still_opens_when_a_color_was_deleted(): void
    {
        $product = $this->product();
        $variant = $this->variant($product);
        $this->post('/add-to-cart', ['product_id' => $product->id, 'color' => $variant->color_id, 'size' => 'S']);
        Color::find($variant->color_id)->delete();

        $this->get('/cart')->assertOk();
    }

    public function test_sorting_and_price_filters_survive_pagination(): void
    {
        for ($i = 1; $i <= 17; $i++) {
            $this->product(['name' => "P$i", 'slugs' => "p$i", 'price' => $i * 1000]);
        }

        $this->get('/products?filter=high_price')->assertSee('filter=high_price&amp;page=2', false);
        $this->get('/products?min=16000')->assertSee('>P17<', false)->assertDontSee('>P15<', false);
        $this->get('/products?max=1000')->assertSee('>P1<', false)->assertDontSee('>P2<', false);
    }

    public function test_program_updates_show_on_the_public_pages(): void
    {
        $this->actingAs($this->admin());

        foreach (['running', 'workout'] as $program) {
            $data = [];
            for ($i = 1; $i <= 4; $i++) {
                $data["week$i"] = "Week $i";
                foreach (list_days($i) as $day) {
                    $data[$day] = "<p>$program $day</p>";
                }
            }
            $this->patch("/panel/program/$program/update", $data)->assertSessionHasNoErrors();
            $this->get("/$program-program")->assertOk()->assertSee("<p>$program sunday4</p>", false);
        }
    }
}
