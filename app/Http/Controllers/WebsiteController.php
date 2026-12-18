<?php

namespace App\Http\Controllers;

use App\Models\Faq;
use App\Models\City;
use App\Models\Color;
use App\Models\Gallery;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Province;
use App\Models\Attribute;
use Illuminate\Http\Request;
use App\Models\CustomerEmail;
use App\Models\RunningProgram;
use App\Models\WorkoutProgram;
use App\Http\Controllers\Controller;
use App\Models\Voucher;
use Illuminate\Support\Facades\Session;

class WebsiteController extends Controller
{
    protected $setting;
    public function __construct(Request $request)
    {
        $this->setting = Setting::pluck('value', 'key')->toArray();
    }
    // Liveness probe: the constructor already queries `settings`, so a 200 also proves the DB is reachable.
    public function health(){
        return response('ok');
    }
    public function home(){
        $getFaq = Faq::where('status', 80)->orderBy('order', 'ASC')->get();
        $getProduct = Product::withSizeVariants()->orderBy('order', 'ASC')->limit(8)->get();

        $setting = $this->setting;
        return view('website.home', compact('setting', 'getFaq', 'getProduct'));
    }
    public function about(){
        $setting = $this->setting;
        return view('website.about', compact('setting'));
    }
    public function gallery(){
        $getGallery = Gallery::where('status', 80)->orderBy('order', 'ASC')->limit(20)->get();
        $setting = $this->setting;
        return view('website.gallery', compact('setting', 'getGallery'));
    }
    public function products(Request $request){
        $setting = $this->setting;
        $getProduct = Product::withSizeVariants();
        if ($request->ajax()) {
            if($request->search != ''){
                $getProduct = $getProduct->where('name', 'LIKE', '%' . $request->search . '%')->paginate(15);
            }else{
                $getProduct = $getProduct->paginate(15);
            }
            return $getProduct;
        } else if ($request->filter == 'latest') {
            $getProduct = $getProduct->latest()->paginate(15);
        } else if ($request->filter == 'az') {
            $getProduct = $getProduct->orderBy('name', 'ASC')->paginate(15);
        } else if ($request->filter == 'za') {
            $getProduct = $getProduct->orderBy('name', 'DESC')->paginate(15);
        } else if ($request->filter == 'low_price') {
            $getProduct = $getProduct->orderBy('price', 'ASC')->paginate(15);
        } else if ($request->filter == 'high_price') {
            $getProduct = $getProduct->orderBy('price', 'DESC')->paginate(15);
        } else if ($request->filled('min') || $request->filled('max')) {
            $getProduct = $getProduct
                ->when($request->filled('min'), fn ($query) => $query->where('price', '>=', (float) $request->min))
                ->when($request->filled('max'), fn ($query) => $query->where('price', '<=', (float) $request->max))
                ->paginate(15);
        } else if (in_array($request->filter, list_size_product())){
            $getProduct = $getProduct->whereHas('attributes', function($query) use ($request) {
                $query->where('attributes.size', $request->filter)
                ->where('status', 80);
            })->paginate(15);
        } else {
            $getProduct = $getProduct->paginate(15);
        }
        return view('website.products', compact('setting', 'getProduct'));
    }
    public function detail(Product $product){
        $setting = $this->setting;
        $getColor = Color::pluck('name', 'id')->toArray();

        $newProduct = Product::withSizeVariants()->orderBy('created_at', 'DESC')->limit(4)->get();
        $limitedImages = $product->images()
        ->where('status', 80)
        ->limit(6)
        ->get();
        return view('website.detail', compact('setting', 'product', 'newProduct', 'getColor', 'limitedImages'));
    }
    public function checkAvailable(Request $request){
        if($request->ajax()){
            if($request->type == 'size'){
                $availableColor = Attribute::where('product_id', $request->productId)->where('size', $request->value)->where('status', 80)->groupBy('color_id')->pluck('color_id');
                return response()->json([
                    'type' => $request->type,
                    'data' => $availableColor
                ]);
            }else{
                $availableSize = Attribute::where('product_id', $request->productId)->where('color_id', $request->value)->where('status', 80)->groupBy('size')->pluck('size');
                return response()->json([
                    'type' => $request->type,
                    'data' => $availableSize
                ]);
            }
        }
    }
    public function running(){
        $setting = $this->setting;
        $getRunning = RunningProgram::get();
        foreach ($getRunning as $key => $running) {
            $getRunning[$key]['description'] = json_decode($running->description);
        }

        return view('website.running', compact('setting', 'getRunning'));
    }
    public function workout(){
        $setting = $this->setting;
        $getWorkout = WorkoutProgram::get();
        foreach ($getWorkout as $key => $workout) {
            $getWorkout[$key]['description'] = json_decode($workout->description);
        }
        return view('website.workout', compact('setting', 'getWorkout'));
    }
    public function addToCart(Request $request){
        $product = Product::find($request->product_id);

        if (!$product) {
            return redirect()->route('products')->with('error', 'Product Not Found');
        }

        if ($product->stock_label) {
            return redirect()->route('detail', $product->slugs)->with('error', 'This product cannot be bought right now');
        }
        if (!$this->hasVariant($product->id, $request->color, $request->size)) {
            return redirect()->route('detail', $product->slugs)->with('error', 'Please choose an available color and size');
        }

        $cart = $request->session()->get('cart', []);

        $cartItem = [
            'product_id' => $request->product_id,
            'name' => $product->name,
            'slugs' => $product->slugs,
            'category' => $product->category,
            'price' => $product->price,
            'image' => $product->image,
            'color' => $request->color,
            'size' => $request->size,
            'weight' => $product->weight,
        ];

        $existingItem = collect($cart)->first(function ($item) use ($request) {
            return $item['product_id'] === $request->product_id 
                && $item['size'] === $request->size 
                && $item['color'] === $request->color;
        });

        if (!$existingItem) {
            $cart[] = $cartItem;
            $request->session()->put('cart', $cart);
            return redirect()->route('detail',$product->slugs)->with('success', 'Product was successfully added to cart');
        } else {
            return redirect()->route('detail',$product->slugs)->with('error', 'Product is already in the cart');
        }
    }
    public function cart(){
        $setting = $this->setting;
        $getCart = Session::get('cart');
        $getColor = Color::pluck('name', 'id')->toArray();
        $getProvince = Province::pluck('province', 'id')->toArray();

        $newProduct = Product::withSizeVariants()->orderBy('created_at', 'DESC')->limit(4)->get();
        $totalPrice = 0;
        $countProduct = 0;
        $totalWeight = 0;
        if ($getCart) {
            foreach ($getCart as $product) {
                $totalWeight += $product['weight'];
                $countProduct += 1;
                $totalPrice += $product['price'];
            }
        }

        // Items can be sold or removed by the admin after they were put in the bag.
        $buyable = Product::whereIn('id', array_column($getCart ?? [], 'product_id'))->get()
            ->whereNull('stock_label')->modelKeys();
        $unavailable = array_keys(array_filter($getCart ?? [], fn ($item) =>
            !in_array($item['product_id'], $buyable) || !$this->hasVariant($item['product_id'], $item['color'], $item['size'])));

        return view('website.cart', compact('getCart', 'setting', 'getColor', 'newProduct', 'totalPrice', 'totalWeight', 'countProduct', 'getProvince', 'unavailable'));
    }

    private function hasVariant($productId, $colorId, $size): bool
    {
        return Attribute::where('product_id', $productId)->where('color_id', $colorId)
            ->where('size', $size)->where('status', 80)->exists();
    }

    public function deleteCart($id){
        $cart = Session::get('cart', [$id]);

        if (isset($cart[$id])) {
            unset($cart[$id]); // Menghapus elemen sesuai dengan indeks yang dipilih
            Session::put('cart', $cart); // Memperbarui session 'cart' setelah menghapus elemen
            return redirect()->route('cart')->with('success', 'Product deleted successfuly');
        } else {
            return redirect()->route('cart')->with('error', 'Product deleted failed');
        }
    }

    public function getCities(Request $request){
        $getCity = City::where('province_id', $request->province_id)->get();
        $result = '';
        foreach ($getCity as $index => $city) {
            $selected = '';
            if($index == 0){
                $selected = 'selected';
            }
            $result .= '<option ' . $selected . ' value="' . $city->id . '">' . $city->type . ' ' . $city->city . '</option>';
        }
        return response()->json(['result' => $result]);
    }

    public function getCourier(Request $request){
        $setting = $this->setting;

        $response = get_courier($setting['city'] ?? '', $request->city_id ?? 17, $request->weight, 'jne');

        $list = '<option value="" hidden>Choose Courier</option>';

        // Anything but a list (no result, or a cURL error string) leaves the placeholder instead of a 500.
        if (is_array($response)) {
            foreach ($response as $data) {
                $list .= '<option value="' . $data['cost'][0]['value'] . '">' . "JNE | " . $data['description'] . " (" . $data['service'] . ")" . '</option>';
            };
        }
        return response()->json(['list' => $list]);
    }

    public function sendEmail(Request $request){
        $data = $this->validate($request, [
            'email' => 'required|email'
        ]);
        CustomerEmail::create($data);
        return redirect('about')->with('success', 'Email sent successfully');
    }

    public function checkVoucher(Request $request){
        $getVoucher = Voucher::where('code', $request->code)
                         ->where('status', 80)
                         ->first();

        if ($getVoucher) {
            return response()->json([
                'success' => true,
                'message' => 'Voucher is valid.',
                'voucher' => $getVoucher
            ]);
        } else {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired voucher code.'
            ]);
        }
    }

    public function usedVoucher(Request $request){
        // One UPDATE decides the winner, so two simultaneous requests cannot both spend the code.
        $used = Voucher::where('code', $request->code)->where('status', 80)->update(['status' => 99]);

        return response()->json(['success' => $used > 0]);
    }
}
