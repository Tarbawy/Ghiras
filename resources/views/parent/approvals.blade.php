@extends('layouts.app', ['title' => 'Pengesahan'])
@section('content')
<h1 class="h4 mb-1">Pengesahan amalan</h1>
<p class="small text-muted">Sahkan amalan yang dilaporkan anak. Jika dikembalikan, beri komen yang membina supaya anak boleh memperbaikinya.</p>
@include('partials.quran-waiting')
@include('partials.hadith-waiting')
@include('partials.recovery-waiting')
@include('partials.shop-waiting')
@if($items)
<form method="post" action="{{ route('parent.approvals.decide') }}">
    @csrf
    <div class="g-card">
        <div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="all" data-check-all=".chk-item" checked><label class="form-check-label fw-bold" for="all">Pilih semua ({{ count($items) }})</label></div>
        <ul class="g-list">
        @foreach($items as $it)
            <li class="g-item">
                <input class="form-check-input chk-item m-0" type="checkbox" name="ids[]" value="{{ $it['id'] }}" checked>
                <div class="emoji">{{ $it['icon'] ?: '📌' }}</div>
                <div class="body">
                    <div class="name">{{ $it['activity'] }} @if($it['per_unit'])<span class="small text-muted">· {{ $it['quantity'] }} {{ $it['unit_label'] }}</span>@endif @if($it['requested_status'] === 'partial')<span class="badge text-bg-warning">sebahagian</span>@endif</div>
                    <div class="meta">{{ $it['avatar'] }} {{ $it['child'] }} · {{ tarikh($it['log_date']) }}@if($it['note']) · “{{ $it['note'] }}”@endif</div>
                    @include('partials.log-details', ['l' => ['note' => null] + $it, 'photoRoute' => 'parent.photo', 'full' => true])
                </div>
            </li>
        @endforeach
        </ul>
        <input class="form-control mt-2" name="comment" placeholder="Komen kepada anak (pilihan), cth. 'Bagus! Cuba kemaskan lagi esok.'">
    </div>
    <div class="g-sticky-actions mt-3 d-flex gap-2">
        <button name="action" value="approve" class="btn btn-primary btn-lg flex-grow-1 shadow"><i class="bi bi-check2-all"></i> Sahkan pilihan</button>
        <button name="action" value="reject" class="btn btn-light border btn-lg shadow" title="Kembalikan kepada anak"><i class="bi bi-arrow-counterclockwise"></i></button>
    </div>
</form>
@else
    <div class="g-card g-empty"><div class="e">🎉</div><div class="fw-bold">Tiada amalan menunggu pengesahan</div><div class="small">Alhamdulillah, semuanya telah disemak.</div></div>
@endif
@endsection
