@extends('website.layouts')
@section('title', 'Running Program')
@section('content')

<section class="running-video mt-5">
    <div class="container mt-4">
        <div class="row">
            <h1 class="text-center fw-bold mb-3">Our Program</h1>
            @if (isset($setting['running-video']))
            <video autoplay loop muted style="width: 80%;height: 10%;" class="mx-auto">
                <source src="{{ asset('storage/'. $setting['running-video']) }}" type="video/mp4">
                Your browser does not support the video tag.
            </video>
            @endif
        </div>
    </div>
</section>
<section class="week-program mt-4">
    <div class="container">
        <div class="row">
            <h4 class="fw-bold">Training Plan For Running</h4>
            @if (isset($getRunning))
            <ul class="nav nav-pills gap-2 my-3" role="tablist">
                @for ($i = 1; $i <= 4; $i++)
                <li class="nav-item" role="presentation">
                    <button type="button" class="btn btn-outline-dark {{ $i == 1 ? 'active' : '' }}" data-bs-toggle="pill" data-bs-target="#week{{$i}}" role="tab" aria-selected="{{ $i == 1 ? 'true' : 'false' }}">Week {{$i}}</button>
                </li>
                @endfor
            </ul>
            <div class="tab-content">
            @for ($i = 1; $i <= 4; $i++)
            <div class="tab-pane table-responsive {{ $i == 1 ? 'active' : '' }}" id="week{{$i}}" role="tabpanel">
                <table class="table table-bordered">
                    <tbody class="table-light">
                        @if (isset($getRunning[$i-1]))
                          @foreach ($getRunning[$i-1]->description as $desc)
                          <tr>
                              <th scope="row" class="table-dark" style="width: 110px">{{ ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'][$loop->index] }}</th>
                              <td>{!!$desc!!}</td>
                          </tr>
                          @endforeach                            
                        @endif
                    </tbody>
                  </table>
            </div>
            @endfor
            </div>
            @endif
        </div>
    </div>
</section>
<section class="information mt-4">
<div class="container">
  <div class="row">
    <div class="col-12 col-md-7">
      <div class="card p-4 shadow-sm" style="border-radius: 25px">
        <h3 class="text-center fw-bold">For Your Information</h3>
        {!!$setting['running-information'] ?? ''!!}
      </div>
    </div>
    <div class="col-12 col-md-5 mt-4 mt-sm-0">
      <div class="card p-4 shadow-sm" style="border-radius: 25px">
        <h3 class="text-center fw-bold">Disclaimer</h3>
        {!!$setting['running-disclaimer'] ?? ''!!}
      </div>
    </div>
  </div>
</div>
</section>
@stop