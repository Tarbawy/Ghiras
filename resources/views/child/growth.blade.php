@extends('layouts.app', ['title' => 'Jejak Tumbesaran'])
@section('content')
@php
    use App\Services\Growth;
    $heights = Growth::series($records, 'height_cm');
    $n = count($heights);
    $total = $n > 1 ? round($heights[$n - 1][1] - $heights[0][1], 1) : 0;
    $since = $n > 1 ? round($heights[$n - 1][1] - $heights[$n - 2][1], 1) : 0;
    $due = $records && $records[0]['measured_on'] < date('Y-m-d', strtotime('-' . Growth::REMIND_DAYS . ' days'));
@endphp
<a href="{{ route('child.me') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Saya</a>
<h1 class="h4 mt-2 mb-1">📏 Jejak Tumbesaran</h1>
<p class="small text-muted mb-0">Tubuh kita amanah daripada Allah. Jom lihat bagaimana kamu membesar!</p>

@include('growth._ages')

@if($n)
<div class="g-card">
    <div class="g-card-title">🌱 Tinggi kamu</div>
    @if($total > 0)
        <p class="mb-2">MasyaAllah, kamu bertambah tinggi <strong>{{ $total }} cm</strong> sejak {{ tarikh($heights[0][0], false) }}.@if($n > 2 && $since > 0) Sejak ukuran sebelum ini, <strong>{{ $since }} cm</strong>.@endif</p>
    @endif
    @if($n > 1)
        @include('growth._chart', ['title' => 'Tinggi', 'unit' => 'cm', 'points' => $heights])
    @else
        <p class="mb-0"><strong>{{ $heights[0][1] }} cm</strong> pada {{ tarikh($heights[0][0], false) }}. Ukur lagi selepas 3 bulan untuk melihat pertambahan kamu.</p>
    @endif
</div>
@endif

@if($due && !$edit)<div class="g-card g-talk"><strong>⏰ Masa untuk mengukur lagi!</strong> Sudah lebih 3 bulan sejak ukuran terakhir. Minta bantuan ayah atau ibu.</div>@endif

@include('growth._form')
@include('growth._records')

@if($showPrivate)
<a href="{{ route('child.baligh') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:1.8rem">🔒</span><span class="flex-grow-1"><span class="fw-bold d-block">Catatan peribadi</span><span class="small text-muted">Hanya untuk kamu, ayah dan ibu</span></span><i class="bi bi-chevron-right text-muted"></i>
</a>
@endif

<p class="g-principle mt-3">Rasulullah ﷺ bersabda: “Sesungguhnya jasadmu mempunyai hak ke atasmu.” (Riwayat al-Bukhari) Jaga makan, tidur dan bersenam. Setiap orang membesar pada kadar yang berbeza, jadi tidak perlu membandingkan diri dengan orang lain.</p>
<p class="small text-muted">👀 Ayah dan ibu boleh melihat ukuran kamu. Adik-beradik tidak boleh.</p>
@endsection
