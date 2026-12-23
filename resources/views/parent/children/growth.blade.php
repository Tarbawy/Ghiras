@extends('layouts.app', ['title' => 'Tumbesaran ' . $c['name']])
@section('content')
@php
    use App\Services\Growth;
    $a = $analysis;
    $ref = fn (string $kind, array $pts) => count($pts) > 1 ? Growth::reference($kind, $c, $pts[0][0], end($pts)[0]) : [];
    $missing = !$c['birth_date'] || !$c['gender'];
@endphp
<a href="{{ route('parent.children.show', $c['id']) }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> {{ $c['name'] }}</a>
<h1 class="h4 my-2">📏 Jejak Tumbesaran {{ $c['name'] }}</h1>
@include('growth._ages')

@if($a['height'] || $a['bmi'])
<div class="g-card">
    <div class="g-card-title">📊 Analisis</div>
    <div class="row g-3">
        @foreach(['height' => ['Tinggi', 'cm'], 'bmi' => ['BMI', 'kg/m²']] as $k => [$label, $unit])
            @if($m = $a[$k])
            <div class="col-sm-4 col-6"><div class="small text-muted">{{ $label }}, {{ tarikh($m['date'], false) }}</div>
                <div class="fs-4 fw-bold">{{ $m['value'] }} <span class="fs-6">{{ $unit }}</span></div>
                @if($m['label'])<span class="g-chip {{ $m['label'][1] ? 'g-chip-fire' : 'g-chip-emerald' }}">{{ $m['label'][1] ? '⚠️' : '✅' }} {{ $m['label'][0] }}</span>
                    <div class="small text-muted mt-1">Persentil {{ $m['pct'] >= 99 ? '99 ke atas' : ($m['pct'] <= 1 ? '1 ke bawah' : $m['pct']) }}</div>@endif
            </div>
            @endif
        @endforeach
        @if($a['rate'])
            <div class="col-sm-4 col-6"><div class="small text-muted">Kadar tumbuh</div><div class="fs-4 fw-bold">{{ $a['rate']['per_year'] }} <span class="fs-6">cm setahun</span></div>
                <div class="small text-muted">{{ $a['rate']['gain'] >= 0 ? '+' : '' }}{{ $a['rate']['gain'] }} cm sejak {{ tarikh($a['rate']['from'], false) }}</div></div>
        @endif
    </div>
    @if($missing)<p class="small mt-3 mb-0">Lengkapkan tarikh lahir dan jantina dalam <a href="{{ route('parent.children.edit', $c['id']) }}">profil</a> untuk perbandingan dengan rujukan WHO.</p>
    @elseif($a['height'] && $a['height']['pct'])<p class="small text-muted mt-3 mb-0">Contoh: persentil 40 bermaksud kira-kira 40 daripada 100 anak sebaya dan sama jantina mempunyai ukuran yang lebih kecil.</p>@endif
    @foreach($a['notes'] as $note)<div class="g-card g-talk mt-3 small">{{ $note }}</div>@endforeach
</div>
@endif

@if(count($a['heights']) > 1)<div class="g-card">@include('growth._chart', ['title' => 'Tinggi', 'unit' => 'cm', 'points' => $a['heights'], 'ref' => $ref('height', $a['heights'])])</div>@endif
@if(count($a['bmis']) > 1)<div class="g-card">@include('growth._chart', ['title' => 'BMI', 'unit' => 'kg/m²', 'points' => $a['bmis'], 'ref' => $ref('bmi', $a['bmis'])])</div>@endif

@include('growth._form')
@include('growth._records')

<a href="{{ route('parent.children.baligh', $c['id']) }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:1.8rem">🔒</span><span class="flex-grow-1"><span class="fw-bold d-block">Tarikh baligh</span><span class="small text-muted">Peribadi: hanya anak ini dan ibu bapa boleh melihatnya</span></span><i class="bi bi-chevron-right text-muted"></i>
</a>
<p class="g-principle mt-3">Analisis menggunakan rujukan pertumbuhan WHO (0 hingga 19 tahun) dan bukan diagnosis. BMI, persentil dan label ini tidak dipaparkan kepada anak, supaya dia tidak berasa malu dengan tubuhnya. Sesuai diukur setiap 3 bulan.</p>
@endsection
