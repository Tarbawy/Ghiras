@extends('layouts.app', ['title' => 'Laporan ' . $child['name']])
@section('content')
@php $q = ['child' => $child['id'], 'jenis' => $r['type'], 'tarikh' => $r['from']]; @endphp
<a href="{{ route('parent.children.show', $child['id']) }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> {{ $child['name'] }}</a>
<h1 class="h4 my-2">📊 Laporan {{ $child['name'] }}</h1>
<div class="g-tabs">
    @foreach(\App\Services\Reports::TYPES as $k => [$label])<a href="?jenis={{ $k }}" class="{{ $k === $r['type'] ? 'active' : '' }}" @if($k === $r['type']) aria-current="page" @endif>{{ $label }}</a>@endforeach
    <a href="{{ route('parent.children.show', $child['id']) }}">Harian</a>
</div>
@include('partials.report-body', ['r' => $r])
@if($r['pct'] !== null)
<div class="g-card">
    <div class="g-card-title">📋 Setiap amalan</div>
    <div class="small text-muted mb-1">Disusun daripada yang paling istiqamah. Amalan di bawah mungkin memerlukan bantuan atau sasaran yang lebih kecil.</div>
    <ul class="g-list">
    @foreach($r['acts'] as $a)
        <li class="g-item py-2"><div class="emoji">{{ $a['icon'] }}</div><div class="body"><div class="d-flex justify-content-between"><span class="name">{{ $a['name'] }}</span><b>{{ $a['pct'] }}%</b></div><div class="progress mt-1" style="height:.4rem"><div class="progress-bar" style="width: {{ $a['pct'] }}%"></div></div></div></li>
    @endforeach
    </ul>
    @if($r['extra'])<div class="small mt-2"><b>Amalan tambahan:</b> @foreach($r['extra'] as $a){{ $a['icon'] ?: '📌' }} {{ $a['name'] }} ({{ num($a['qty']) }}{{ $a['unit_label'] ? ' ' . $a['unit_label'] : ' kali' }}){{ $loop->last ? '' : ', ' }}@endforeach</div>@endif
</div>
@include('partials.report-wins')
@if($nights)<a href="{{ route('parent.children.reflections', $child['id']) }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body"><span style="font-size:2rem">🌙</span><span class="flex-grow-1"><span class="fw-bold d-block">{{ $nights }} kali bermuhasabah</span><span class="small text-muted">Baca catatan yang dikongsi</span></span><i class="bi bi-chevron-right text-muted"></i></a>@endif

<div class="g-card">
    <div class="g-card-title">⬇️ Simpan laporan ini</div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-primary" href="{{ route('parent.reports.pdf', $q) }}" download><i class="bi bi-file-earmark-pdf"></i> PDF</a>
        <a class="btn btn-outline-primary" href="{{ route('parent.reports.excel', $q) }}" download><i class="bi bi-file-earmark-spreadsheet"></i> Excel</a>
        <a class="btn btn-outline-secondary" href="{{ route('parent.messages', ['anak' => $child['id']]) }}">💌 Hantar kata-kata semangat</a>
    </div>
    <p class="small text-muted mt-2 mb-0">Fail ini tidak mengandungi perasaan, muhasabah, tumbesaran, baligh atau uzur, supaya selamat jika dikongsi.</p>
</div>
@endif
<p class="g-principle mt-3">Hari ini tidak dikira dalam purata sehingga ia tamat. Amalan yang menunggu pengesahan dikira selepas disahkan. Laporan mengikut amalan yang aktif sekarang, jadi menutup sesuatu amalan mengubah kiraan bulan lalu juga.</p>
@endsection
