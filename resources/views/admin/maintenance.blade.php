@extends('layouts.app', ['title' => 'Kemaskini Sistem'])
@section('content')
<h1 class="h4 mb-3">🔄 Kemaskini sistem</h1>
<div class="g-card">
    <dl class="row mb-0 small">
        <dt class="col-5">Versi Ghiras</dt><dd class="col-7">{{ $version }}</dd>
        <dt class="col-5">Laravel</dt><dd class="col-7">{{ $laravel }}</dd>
        <dt class="col-5">PHP</dt><dd class="col-7">{{ $php }}</dd>
    </dl>
</div>
<div class="g-card">
    <div class="g-card-title">Migrasi pangkalan data</div>
    <pre class="small bg-body-tertiary p-2 rounded-3" style="white-space:pre-wrap">{{ $status ?: 'Tiada migrasi tertunggak.' }}</pre>
    <p class="small text-muted">Di Raspberry Pi, kemaskini dibuat dengan skrip <code>deploy/update.sh</code>. Butang ini untuk pelayan tanpa SSH: ia menjalankan migrasi, data asas dan mengosongkan cache.</p>
    <form method="post" action="{{ route('admin.maintenance') }}" data-confirm="Jalankan kemaskini sistem sekarang?">@csrf<button class="btn btn-primary">Jalankan kemaskini</button></form>
    @if(session('output'))<pre class="small bg-body-tertiary p-2 rounded-3 mt-3" style="white-space:pre-wrap">{{ session('output') }}</pre>@endif
</div>
<div class="g-card">
    <div class="g-card-title">Terjemahan al-Quran (Basmeih)</div>
    <p class="small text-muted">{{ $translation ? 'Terjemahan sudah ada pada pelayan ini.' : 'Terjemahan belum dimuat turun, jadi halaman bacaan anak hanya memaparkan teks Arab.' }} Ia dimuat turun terus daripada <a href="https://tanzil.net/trans/" rel="noopener" target="_blank">tanzil.net</a> untuk kegunaan bukan komersial dan tidak disertakan dalam kod sumber awam.</p>
    <form method="post" action="{{ route('admin.translation') }}">@csrf<button class="btn btn-outline-primary">{{ $translation ? 'Muat turun semula' : 'Muat turun' }}</button></form>
</div>
@endsection
