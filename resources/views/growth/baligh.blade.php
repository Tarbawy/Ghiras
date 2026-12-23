@extends('layouts.app', ['title' => $isParent ? 'Tarikh baligh' : 'Catatan peribadi'])
@section('content')
@php
    use App\Support\Hijri;
    $cal = old('calendar', 'masihi');
    [$hy, $hm, $hd] = $b ? Hijri::from($b['date'], $b['adj']) : [null, null, null];
    $adj = old('adj', $b['adj'] ?? 0);
    $who = $isParent ? $c['name'] : 'kamu';
    $sign = ['L' => 'mimpi basah (keluar mani)', 'P' => 'haid atau keluar mani'][$c['gender'] ?? ''] ?? 'keluar mani, atau haid bagi perempuan';
@endphp
<a href="{{ $url('growth') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Jejak Tumbesaran</a>
<h1 class="h4 my-2">🔒 Tarikh baligh{{ $isParent ? ' ' . $c['name'] : ' saya' }}</h1>

@if($b)
<div class="g-card">
    <div class="g-ages">
        <div><small>Masihi</small><div class="v">{{ tarikh($b['date'], false) }}</div>@if($ages)<small>Pada umur {{ umur($ages['masihi']) }}</small>@endif</div>
        <div><small>Hijrah</small><div class="v">{{ Hijri::format($b['date'], $b['adj']) }}</div>@if($ages)<small>Pada umur {{ umur($ages['hijri']) }}</small>@endif</div>
    </div>
    @if($full && $b['date'] > $full)<p class="small mt-3 mb-0">Tarikh ini selepas genap 15 tahun Hijrah ({{ tarikh($full, false) }}). Mengikut mazhab Syafii, seseorang sudah dikira baligh selewat-lewatnya pada hari itu.</p>@endif
</div>
@if(!$isParent)
<div class="g-card">
    <div class="g-card-title">🌿 Alhamdulillah, kamu sudah mukalaf</div>
    <ul class="mb-0 ps-3">
        <li>Solat lima waktu dan puasa Ramadan kini wajib. Puasa yang tertinggal perlu diganti.</li>
        <li>Belajar cara mandi wajib dan bila ia perlu dilakukan.</li>
        <li>Jaga aurat dan pergaulan.</li>
        <li>Setiap amalan dicatat untuk diri kamu sendiri. Allah Maha Pengampun, jadi bertaubatlah apabila tersilap.</li>
    </ul>
    <p class="small text-muted mt-2 mb-0">Ada soalan? Tanyalah ayah atau ibu. Mereka pernah melaluinya juga.</p>
</div>
@endif
@else
<div class="g-card">
    <p class="mb-2">Baligh ialah permulaan tanggungjawab sebagai mukalaf. Tandanya: {{ $sign }}. Ia perkara biasa dan bukan sesuatu yang memalukan.</p>
    @if($full)<p class="mb-0">Jika tiada tanda, mengikut mazhab Syafii seseorang dikira baligh apabila genap 15 tahun Hijrah. Untuk {{ $who }}: <strong>{{ Hijri::format($full, (int) $c['birth_hijri_adj']) }}</strong> ({{ tarikh($full, false) }}){{ $full <= today_str() ? ', dan tarikh itu sudah berlalu' : '' }}.</p>
    @elseif($isParent)<p class="mb-0">Isi <a href="{{ route('parent.children.edit', $c['id']) }}">tarikh lahir</a> untuk melihat bila {{ $c['name'] }} genap 15 tahun Hijrah.</p>@endif
</div>
@endif

<form method="post" action="{{ $url('baligh') }}" class="g-card" data-calendar>
    @csrf
    <div class="g-card-title">{{ $b ? '✏️ Betulkan tarikh' : '📝 Catat tarikh' }}</div>
    <div class="d-flex gap-3 mb-3">
        @foreach(['masihi' => 'Tarikh Masihi', 'hijri' => 'Tarikh Hijrah'] as $k => $l)
            <div class="form-check"><input class="form-check-input" type="radio" name="calendar" id="cal-{{ $k }}" value="{{ $k }}" @checked($cal === $k)><label class="form-check-label fw-semibold" for="cal-{{ $k }}">{{ $l }}</label></div>
        @endforeach
    </div>
    <div class="mb-3" data-calendar-fields="masihi" @if($cal !== 'masihi') hidden @endif>
        <label class="form-label small fw-semibold mb-1" for="date">Tarikh</label>
        <input type="date" class="form-control" id="date" name="date" max="{{ today_str() }}" value="{{ old('date', $b['date'] ?? '') }}">
    </div>
    <div class="row g-2 mb-3" data-calendar-fields="hijri" @if($cal !== 'hijri') hidden @endif>
        <div class="col-3"><label class="form-label small fw-semibold mb-1" for="hd">Hari</label><input type="number" class="form-control" id="hd" name="hd" min="1" max="30" inputmode="numeric" value="{{ old('hd', $hd) }}"></div>
        <div class="col-5"><label class="form-label small fw-semibold mb-1" for="hm">Bulan</label><select class="form-select" id="hm" name="hm">@foreach(Hijri::MONTHS as $i => $m)<option value="{{ $i }}" @selected((int) old('hm', $hm) === $i)>{{ $m }}</option>@endforeach</select></div>
        <div class="col-4"><label class="form-label small fw-semibold mb-1" for="hy">Tahun</label><input type="number" class="form-control" id="hy" name="hy" min="1300" max="1600" inputmode="numeric" placeholder="{{ Hijri::from(today_str())[0] }}" value="{{ old('hy', $hy) }}"></div>
    </div>
    <details class="mb-3" @if((int) $adj !== 0) open @endif><summary class="small fw-semibold py-1">Tarikh Hijrah berbeza sehari?</summary>
        <div class="mt-2">@include('growth._adj', ['name' => 'adj', 'value' => $adj])</div>
        <div class="form-text">Takwim rasmi boleh berbeza sehari, dan hari Hijrah bermula pada waktu Maghrib.</div></details>
    <button class="btn btn-primary btn-lg w-100">Simpan</button>
</form>
@if($b)
<form method="post" action="{{ $url('baligh.clear') }}" data-confirm="Padam tarikh baligh ini?" class="mt-2">@csrf<button class="btn btn-link text-danger w-100">Padam tarikh</button></form>
@endif
<p class="g-principle mt-3">{{ $isParent ? 'Sambut dengan tenang dan hormat. Terangkan mandi wajib, solat, puasa dan perubahan tubuh secara peribadi, sebaik-baiknya oleh ibu bapa yang sama jantina. Anak dimaklumkan bahawa ibu bapa boleh melihat tarikh ini. Tanda baligh tidak direkod.' : '👀 Hanya kamu, ayah dan ibu boleh melihat halaman ini. Jangan lupa log keluar jika peranti ini dikongsi.' }}</p>
@endsection
