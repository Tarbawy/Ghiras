@extends('layouts.app', ['title' => 'Amalan ' . $child['name']])
@section('content')
<a href="{{ route('parent.children.show', $child['id']) }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> {{ $child['name'] }}</a>
<h1 class="h4 my-2">{{ $child['avatar'] }} Amalan untuk {{ $child['name'] }}</h1>
<p class="text-muted small">Pilih amalan, sasaran dan hari. <strong>Tadarruj</strong>: mulakan dengan sasaran yang mampu dicapai, kemudian tingkatkan secara berperingkat.</p>
<form method="post" action="{{ route('parent.children.assignments', $child['id']) }}">
    @csrf
    @php $cur = null; @endphp
    <div class="g-card">
    @foreach($activities as $a)
        @if($cur !== $a['domain_id'])
            @php $cur = $a['domain_id']; @endphp
            <div class="g-domain-head">{{ $a['domain_icon'] }} {{ $a['domain_name'] }}</div>
        @endif
        @php $on = $a['asg_id'] && $a['asg_active']; $mask = (int) ($a['days_mask'] ?? 127); @endphp
        <div class="g-item flex-wrap">
            <div class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" role="switch" name="on[]" value="{{ $a['id'] }}" id="on{{ $a['id'] }}" @checked($on)></div>
            <label class="body" for="on{{ $a['id'] }}">
                <div class="name">{{ $a['icon'] }} {{ $a['name'] }}</div>
                <div class="meta">{{ $a['kind'] === 'repeatable' ? 'Tambahan (berulang)' : 'Sasaran harian' }} · {{ verification_label($a['verification']) }} · +{{ $a['points'] }}{{ $a['per_unit'] ? '/' . $a['unit_label'] : '' }}</div>
            </label>
            @if($a['kind'] === 'scheduled')
                <div class="d-flex align-items-center gap-2 flex-wrap ms-5 ms-sm-0">
                    @if($a['per_unit'])
                        <div class="input-group input-group-sm" style="width:150px"><span class="input-group-text">Sasaran</span><input type="number" min="1" max="999" name="qty[{{ $a['id'] }}]" value="{{ $a['target_qty'] ?? 1 }}" class="form-control"></div>
                    @endif
                    <div class="g-days btn-group btn-group-sm" role="group">
                        @foreach(DAY_NAMES as $i => $dn)
                            <input type="checkbox" class="btn-check" name="days[{{ $a['id'] }}][]" value="{{ $i }}" id="d{{ $a['id'] }}_{{ $i }}" autocomplete="off" @checked($mask & (1 << $i))>
                            <label class="btn btn-outline-primary" for="d{{ $a['id'] }}_{{ $i }}">{{ mb_substr($dn, 0, 2) }}</label>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    @endforeach
    </div>
    <div class="g-sticky-actions mt-3"><button class="btn btn-primary btn-lg w-100 shadow">Simpan penetapan</button></div>
</form>
@endsection
