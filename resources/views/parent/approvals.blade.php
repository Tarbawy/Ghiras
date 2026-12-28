@extends('layouts.app', ['title' => 'Pengesahan'])
@section('content')
<h1 class="h4 mb-1">Pengesahan amalan</h1>
<p class="small text-muted">Sahkan amalan yang dilaporkan anak. Jika dikembalikan, beri komen yang membina supaya anak boleh memperbaikinya.</p>
@include('partials.quran-waiting')
@include('partials.hadith-waiting')
@include('partials.recovery-waiting')
@include('partials.shop-waiting')
@if($items)
{{-- Setiap item ada borangnya sendiri, jadi kotak pilihan dihubungkan ke borang pukal melalui atribut form --}}
    <div class="g-card">
        <div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="all" data-check-all=".chk-item" checked><label class="form-check-label fw-bold" for="all">Pilih semua ({{ count($items) }})</label></div>
        <ul class="g-list">
        @foreach($items as $it)
            <li class="g-item" id="amalan-{{ $it['id'] }}">
                <input class="form-check-input chk-item m-0" type="checkbox" name="ids[]" value="{{ $it['id'] }}" form="sah-pilihan" aria-label="Pilih {{ $it['activity'] }}, {{ $it['child'] }}" checked>
                <div class="emoji">{{ $it['icon'] ?: '📌' }}</div>
                <div class="body">
                    <div class="name">{{ $it['activity'] }} @if($it['per_unit'])<span class="small text-muted">· {{ $it['quantity'] }} {{ $it['unit_label'] }}</span>@endif @if($it['requested_status'] === 'partial')<span class="badge text-bg-warning">sebahagian</span>@endif</div>
                    <div class="meta">{{ $it['avatar'] }} {{ $it['child'] }} · {{ tarikh($it['log_date']) }}@if($it['note']) · “{{ $it['note'] }}”@endif</div>
                    @include('partials.log-details', ['l' => ['note' => null] + $it, 'photoRoute' => 'parent.photo', 'full' => true])
                </div>
                <form method="post" action="{{ route('parent.approvals.decide') }}" class="d-flex flex-column flex-sm-row gap-2 gap-sm-1">
                    @csrf <input type="hidden" name="ids[]" value="{{ $it['id'] }}">
                    @if($near = $items[$loop->index + 1]['id'] ?? $items[$loop->index - 1]['id'] ?? null)<input type="hidden" name="next" value="{{ $near }}">@endif
                    <button name="action" value="approve" class="btn btn-sm btn-primary" title="Sahkan" aria-label="Sahkan {{ $it['activity'] }}, {{ $it['child'] }}"><i class="bi bi-check-lg"></i></button>
                    <button name="action" value="reject" class="btn btn-sm btn-outline-secondary" title="Kembalikan" aria-label="Kembalikan {{ $it['activity'] }}, {{ $it['child'] }}"><i class="bi bi-arrow-counterclockwise"></i></button>
                </form>
            </li>
        @endforeach
        </ul>
    </div>
    <form method="post" action="{{ route('parent.approvals.decide') }}" id="sah-pilihan" class="g-card">
        @csrf
        <label class="form-label fw-semibold" for="komen">💌 Komen untuk semua yang dipilih (pilihan)</label>
        <input class="form-control" id="komen" name="comment" maxlength="255" placeholder="cth. Bagus! Cuba kemaskan lagi esok.">
        <div class="mt-3 d-flex flex-wrap gap-2">
            <button name="action" value="approve" class="btn btn-primary btn-lg flex-grow-1"><i class="bi bi-check2-all"></i> Sahkan pilihan</button>
            <button name="action" value="reject" class="btn btn-outline-secondary btn-lg flex-grow-1 flex-sm-grow-0"><i class="bi bi-arrow-counterclockwise"></i> Kembalikan</button>
        </div>
    </form>
@else
    <div class="g-card g-empty"><div class="e">🎉</div><div class="fw-bold">Tiada amalan menunggu pengesahan</div><div class="small">Alhamdulillah, semuanya telah disemak.</div></div>
@endif
@endsection
