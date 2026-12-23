{{-- Jurnal anak: $types, $type, $counts, $entries, $more, $page, $photoRoute --}}
<div class="g-tabs mb-3">
    @foreach($types as $k => $t)
        <a href="?jenis={{ $k }}" class="{{ $k === $type ? 'active' : '' }}" @if($k === $type) aria-current="page" @endif>{{ $t['icon'] }} {{ $t['journal'] }} <span>{{ $counts[$k] }}</span></a>
    @endforeach
</div>
@if(!$entries)
    <div class="g-card g-empty"><div class="e">{{ $types[$type]['icon'] }}</div><div class="fw-bold">Belum ada catatan</div><div class="small">Catatan muncul di sini apabila amalan dengan borang {{ mb_strtolower($types[$type]['label']) }} direkod.</div></div>
@elseif($type === 'vocab')
    <div class="g-card" data-vocab>
        <button type="button" class="btn btn-sm btn-outline-primary mb-2" data-vocab-toggle>🙈 Sembunyikan makna</button>
        <span class="small text-muted ms-1">Uji diri: tekan perkataan untuk melihat maknanya.</span>
        @foreach($entries as $e)
            <div class="g-domain-head">{{ tarikh($e['log_date']) }} · {{ $e['details']['fields']['bahasa'] ?? '' }}@if($e['details']['fields']['sumber'] ?? null) · {{ $e['details']['fields']['sumber'] }}@endif</div>
            @foreach($e['details']['rows'] as $r)
                <button type="button" class="g-word"><bdi class="w">{{ $r['perkataan'] }}</bdi><span class="m"><bdi>{{ $r['makna'] }}</bdi>@if(!empty($r['ayat']))<small><bdi>{{ $r['ayat'] }}</bdi></small>@endif</span></button>
            @endforeach
        @endforeach
    </div>
@else
    @foreach($entries as $e)
        <div class="g-card">
            <div class="small text-muted">{{ status_meta($e['status'])[1] }} {{ tarikh($e['log_date']) }} · {{ $e['activity'] }}</div>
            @include('partials.log-details', ['l' => $e, 'full' => true])
        </div>
    @endforeach
@endif
@if($page > 1 || $more)
<div class="d-flex justify-content-between mt-3">
    @if($page > 1)<a class="btn btn-sm btn-outline-primary" href="?jenis={{ $type }}&m={{ $page - 1 }}">Lebih baharu</a>@else<span></span>@endif
    @if($more)<a class="btn btn-sm btn-outline-primary" href="?jenis={{ $type }}&m={{ $page + 1 }}">Lebih lama</a>@endif
</div>
@endif
