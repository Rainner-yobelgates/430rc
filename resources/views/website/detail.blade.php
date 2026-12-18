@extends('website.layouts')
@section('title', 'Detail Product')
@section('content')

<section class="detail mt-5">
    <div class="container">
        <div class="row">
          <div class="col-md-6">
            <a href="{{asset('storage/'. $product->image)}}" data-lightbox="models" data-title="Image Of Product {{$product->name}}">
                <img src="{{asset('storage/' . $product->image)}}" class="detail-main mb-3" alt="{{$product->name}}">
            </a>
            <div class="row mt-4">
                @forelse ($limitedImages as $image)
                <div class="col-4">
                    <a href="{{asset('storage/'. $image->image)}}" data-lightbox="models" data-title="Image Of Product {{$product->name}}">
                        <img src="{{asset('storage/' . $image->image)}}" class="detail-thumb" loading="lazy" alt="Gallery Product">
                    </a>
                </div>
                @empty

                @endforelse
            </div>
          </div>
          <div class="col-md-6">
            <h1 class="mb-4 mt-5 fw-bold">{{$product->name}}</h1>
            <p class="h5 mb-4">Rp {{number_format($product->price)}} IDR</p>
            @if ($product->stock_label)
                <button type="button" class="btn btn-secondary mb-4 w-100" disabled>{{$product->stock_label}}</button>
            @else
            <form action="{{route('addToCart')}}" method="post">
                @csrf
                <input type="hidden" name="product_id" value="{{$product->id}}">
                <div class="select-color mb-4">
                    <p class="h6 fw-bold">Select Color</p>
                    {{-- foreach  --}}
                    @foreach ($product->attributes->where('status', 80)->pluck('color_id')->unique() as $color)
                        <label for="color_{{$color}}" id="label-{{$color}}" class="btn-color btn btn-outline-dark rounded me-2">
                            <input style="display: none" type="radio" name="color" id="color_{{$color}}" data-id="{{$color}}" class="size-input" onclick="colorInput(this)" value="{{$color}}" >
                            <span class="p m-0">{{$getColor[$color]}}</span>
                        </label>                        
                    @endforeach
                    {{-- endforeach  --}}
                </div>
                <div class="select-size mb-4">
                    <p class="h6 fw-bold">Select Size</p>
                    {{-- foreach  --}}
                    @foreach ($product->attributes->where('status', 80)->sortBy('order')->pluck('size')->unique() as $size)
                    <label for="size_{{$size}}" id="label-{{$size}}" class="btn-size btn btn-light me-2">
                        <input style="display: none" type="radio" name="size" id="size_{{$size}}" data-id="{{$size}}" class="size-input" onclick="sizeInput(this)" value="{{$size}}" >
                        <span class="p m-0">{{$size}}</span>
                    </label>
                    @endforeach
                    {{-- endforeach  --}}
                </div>
                <button type="submit" class="submit-bag btn btn-outline-dark mb-3 w-100" disabled >Add To Bag</button>
            </form>
                <div class="mb-4">
                    <a href="javascript:void(0)" class="text-decoration-none text-white" id="whatsapp-link"><button class="submit-buy btn btn-dark w-100" disabled for="whatsapp-link">Buy It Now</button></a>
                </div>
            @endif
            <div class="bg-light p-4 shadow-sm">
                {!! $product->description !!}
            </div>
          </div>
        </div>
    </div>
</section>
<section class="newest mt-5">
    <div class="container">
        <hr>
        <div class="row">
            <h1 class="fw-bold mb-4">Our Newest Product</h1>
            @forelse ($newProduct as $newItem)
                    <div class="col-lg-3 col-6">
                        <a class="nav-link p-0 mb-4" href="{{route('detail', $newItem->slugs)}}">
                            <div class="item">
                                <div class="card">
                                    <img src="{{asset('storage/' . $newItem->image)}}" class="card-img-top" alt="{{$newItem->name}}">
                                    <div class="card-body">
                                      <h5 class="card-title text-dark mb-0 mb-sm-2">{{$newItem->name}}</h5>
                                      <div class="mb-sm-3 mb-2">
                                        @forelse ($newItem->attributes as $attr)
                                        <div class="btn btn-light mt-2 container-size">
                                            <p class="mb-0">{{$attr->size}}</p>
                                        </div>
                                        @empty
                                        <div class="btn btn-light mt-2 container-size">
                                            <p class="mb-0">No size available</p>
                                        </div>
                                        @endforelse
                                      </div>
                                      @if($newItem->stock_label)<span class="badge bg-dark mb-2">{{$newItem->stock_label}}</span>@endif
                                      <p class="card-title text-dark">Rp {{number_format($newItem->price)}} IDR</p>
                                    </div>
                                </div>
                            </div>
                        </a>
                    </div>
                    @empty
                        
                    @endforelse
            <div class="col-12 text-center">
                <a href="{{route('products')}}" class="btn btn-dark w-25 mt-3 rounded-pill">View All</a>
            </div>
        </div>
    </div>
</section>
@stop
@section('script')
<script>
    let getColor = {{ Js::from($getColor) }};
    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        }
    });
    function checkAvailable(type, value){
        $.ajax({
            url : "{{route('checkAvailable')}}",
            type : 'POST',
            data:{
                productId : '{{$product->id}}',
                type : type,
                value : value
            },
            success: function(response){
                if(response.data.length > 0){
                    // A size was picked, so limit the colors, and the other way round.
                    const other = response.type == 'size' ? 'color' : 'size'
                    const available = response.data.map(String)
                    // Matched by value: sizes such as "All Size" contain spaces and cannot be used as an id selector.
                    $('input[name="'+other+'"]').each(function(){
                        const ok = available.includes(this.value)
                        $(this).prop('disabled', !ok)
                        if (!ok) this.checked = false
                        $(this).parent().toggleClass('disabled-'+other, !ok)
                        if (!ok) $(this).parent().removeClass(other == 'color' ? 'btn-dark' : 'btn-secondary').addClass(other == 'color' ? 'btn-outline-dark' : 'btn-light')
                    })
                    checkInputProcess()
                };
            }
        });
    }
    
    function sizeInput(el){
        $('.btn-size').addClass('btn-light');
        $('.btn-size').removeClass('btn-secondary');
        $(el).parent().addClass('btn-secondary');
        $(el).parent().removeClass('btn-light');
        checkAvailable('size', $(el).val())
    }
    function colorInput(el){
        $('.btn-color').addClass('btn-outline-dark');
        $('.btn-color').removeClass('btn-dark');
        $(el).parent().addClass('btn-dark');
        $(el).parent().removeClass('btn-outline-dark');
        checkAvailable('color', $(el).val())
    }
    function checkInputProcess(){
        const ready = $('input[name="size"]').is(':checked') && $('input[name="color"]').is(':checked')
        $('.submit-bag, .submit-buy').prop("disabled", !ready);
        if (ready) {
            updateWhatsAppLink()
        } else {
            $('#whatsapp-link').attr('href', 'javascript:void(0)').removeAttr('target');
        }
    }
    
    function updateWhatsAppLink() {
        let size = $('input[name="size"]:checked').val();
        let color = getColor[$('input[name="color"]:checked').val()];
        let cleanName = encodeURIComponent({{ Js::from($product->name) }});
        let link = `https://wa.me/62{{$setting['whatsapp'] ?? ''}}?text=Hello,%20I%20want%20to%20ask%20about%20the%20availability%20of%20this%20product%20%3F%0A%0A---- The%20Product ----%20%0AName%20%3A%20`+cleanName+`%0APrice%20%3A%20{{number_format($product->price)}}%0ACategory%20%3A%20{{rawurlencode($product->category)}}%0ASize%20%3A%20` + encodeURIComponent(size) + `%0AColor%20%3A%20` + encodeURIComponent(color) + `%0ALink%20%3A%20{{url()->current()}}%0A%0AIf%20this%20product%20is%20available,%20I%20am%20interested%20in%20continuing%20with%20the%20ordering%20process`;
        
        $('#whatsapp-link').attr('href', link);
        $('#whatsapp-link').attr('target', '_blank');
    }
</script>
@stop