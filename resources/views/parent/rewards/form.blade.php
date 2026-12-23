@extends('layouts.app', ['title' => $g ? 'Urus Sasaran' : 'Sasaran Ganjaran Baharu'])
@section('content')
@php
    $v = fn ($k, $def = null) => old($k, $g[$k] ?? $def);
    $scope = old('scope', $scope);
    $picked = array_map('intval', (array) old('children', array_keys($g['members'] ?? [])));
    $on = fn ($k) => session()->hasOldInput() ? (bool) old($k) : (bool) ($g[$k] ?? false);
@endphp
<a href="{{ route('parent.rewards') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Ganjaran</a>
<h1 class="h4 my-2">{{ $g ? 'Urus sasaran ganjaran' : 'Sasaran ganjaran baharu' }}</h1>

<form method="post" class="g-card p-4" style="max-width:680px" id="reward-form" action="{{ $g ? route('parent.rewards.edit', $g['id']) : route('parent.rewards.create') }}">
    @csrf
    @if($locked)
        <div class="alert alert-info small">Syarat sasaran ini dikunci kerana tempoh pertama telah tamat atau ganjarannya telah diserahkan. Anda masih boleh mengubah nama, ganjaran dan pesanan. Untuk syarat baharu, hentikan sasaran ini dan cipta yang baharu.</div>
    @else
    <div class="mb-3">
        <div class="form-label fw-semibold">Jenis</div>
        <div class="form-check"><input class="form-check-input" type="radio" name="scope" value="individual" id="s1" @checked($scope === 'individual')><label class="form-check-label" for="s1">👤 <strong>Perseorangan</strong>: setiap anak yang dipilih mengejar sasarannya sendiri</label></div>
        <div class="form-check"><input class="form-check-input" type="radio" name="scope" value="group" id="s2" @checked($scope === 'group')><label class="form-check-label" for="s2">👥 <strong>Kumpulan</strong>: GP anak-anak yang dipilih dijumlahkan</label></div>
    </div>
    @endif

    <div class="row g-2">
        <div class="col-3 col-sm-2 mb-3"><label class="form-label fw-semibold" for="rw-icon">Ikon</label><input class="form-control text-center fs-4 p-1" id="rw-icon" name="icon" value="{{ $v('icon', '🎁') }}" maxlength="16" autocomplete="off"></div>
        <div class="col-9 col-sm-10 mb-3"><label class="form-label fw-semibold" for="rw-title">Nama sasaran</label><input class="form-control" id="rw-title" name="title" value="{{ $v('title') }}" maxlength="120" required placeholder="cth. Minggu Istiqamah"></div>
    </div>
    <div class="mb-3">
        <label class="form-label fw-semibold" for="rw-reward">Ganjaran yang dijanjikan</label>
        <input class="form-control" id="rw-reward" name="reward" value="{{ $v('reward') }}" maxlength="190" required placeholder="cth. Pilih menu makan malam keluarga">
        @foreach(\App\Services\Rewards::IDEAS as $k => $ideas)
        <div class="d-flex flex-wrap gap-2 mt-2" data-scope="{{ $k }}">
            @foreach($ideas as [$i, $r])<button type="button" class="btn btn-sm btn-light border" data-idea="{{ $r }}" data-icon-value="{{ $i }}">{{ $i }} {{ $r }}</button>@endforeach
        </div>
        @endforeach
        <div class="form-text">Masa bersama, pilihan dan pengalaman lebih membina motivasi dalaman berbanding barangan.</div>
    </div>

    @unless($locked)
    <div class="mb-3">
        <div class="form-label fw-semibold">Anak</div>
        @foreach($children as $c)
        <div class="d-flex align-items-center gap-2 py-1">
            <div class="form-check flex-grow-1">
                <input class="form-check-input" type="checkbox" name="children[]" value="{{ $c['id'] }}" id="rc{{ $c['id'] }}" @checked(in_array((int) $c['id'], $picked, true))>
                <label class="form-check-label" for="rc{{ $c['id'] }}">{{ $c['avatar'] }} {{ $c['name'] }} <span class="small text-muted d-block">Purata {{ num($average[$c['id']] ?? 0) }} GP seminggu</span></label>
            </div>
            <div data-scope="individual" style="width:9.5rem"><input type="number" class="form-control form-control-sm" name="targets[{{ $c['id'] }}]" min="1" max="100000" value="{{ old('targets.' . $c['id'], $g['members'][$c['id']]['target_gp'] ?? '') }}" placeholder="Sasaran khas" aria-label="Sasaran khas untuk {{ $c['name'] }}"></div>
        </div>
        @endforeach
        <div class="form-text" data-scope="individual">Isi sasaran khas jika kemampuan anak berbeza, contohnya adik yang mempunyai lebih sedikit amalan. Kosongkan untuk guna sasaran biasa.</div>
    </div>

    <div class="row g-2">
        <div class="col-sm-6 mb-3">
            <label class="form-label fw-semibold" for="rw-target"><span data-scope="individual">Sasaran GP setiap anak</span><span data-scope="group">Jumlah GP kumpulan</span></label>
            <input type="number" class="form-control" id="rw-target" name="target_gp" min="1" max="100000" value="{{ $v('target_gp') }}" required>
            <div class="form-text">Cadangan: 10 hingga 20 peratus melebihi purata biasa, supaya mencabar tetapi boleh dicapai.</div>
        </div>
        <div class="col-sm-6 mb-3" data-scope="group">
            <label class="form-label fw-semibold" for="rw-min">Sumbangan minimum setiap anak (pilihan)</label>
            <input type="number" class="form-control" id="rw-min" name="min_each" min="1" max="100000" value="{{ $v('min_each') }}">
            <div class="form-text">Supaya semua ahli berusaha dan tidak bergantung kepada seorang sahaja.</div>
        </div>
    </div>

    <div class="row g-2">
        <div class="col-sm-6 mb-3">
            <label class="form-label fw-semibold" for="rw-period">Tempoh</label>
            <select class="form-select" name="period" id="rw-period">
                @foreach(\App\Services\Rewards::PERIODS as $k => $label)<option value="{{ $k }}" @selected($v('period', 'week') === $k)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="col-sm-6 mb-3" data-period="days"><label class="form-label fw-semibold" for="rw-days">Bilangan hari</label><input type="number" class="form-control" id="rw-days" name="days" min="1" max="366" value="{{ $v('days', 10) }}"></div>
        <div class="col-sm-6 mb-3" data-period="date"><label class="form-label fw-semibold" for="rw-end">Tarikh akhir</label><input type="date" class="form-control" id="rw-end" name="ends_on" value="{{ $v('ends_on') }}"></div>
        <div class="col-sm-6 mb-3"><label class="form-label fw-semibold" for="rw-start">Tarikh mula</label><input type="date" class="form-control" id="rw-start" name="starts_on" value="{{ $v('starts_on', today_str()) }}" required></div>
    </div>
    <div class="form-check form-switch mb-2" data-period="week month days"><input class="form-check-input" type="checkbox" name="is_recurring" value="1" id="rw-rec" @checked($on('is_recurring'))><label class="form-check-label" for="rw-rec">🔁 Ulang secara automatik apabila tempoh tamat</label></div>
    <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" name="count_deductions" value="1" id="rw-ded" @checked($on('count_deductions'))><label class="form-check-label" for="rw-ded">Potongan GP mengurangkan kemajuan sasaran ini<span class="small text-muted d-block">Biasanya dimatikan, supaya satu kesilapan tidak memadamkan kebaikan yang telah diusahakan.</span></label></div>
    @endunless

    <div class="mb-3"><label class="form-label fw-semibold" for="rw-note">Pesanan kepada anak (pilihan)</label><input class="form-control" id="rw-note" name="note" value="{{ $v('note') }}" maxlength="255" placeholder="cth. Niatkan kerana Allah, sedikit tetapi berterusan."></div>
    <button class="btn btn-primary btn-lg w-100">Simpan</button>
</form>

@if($g)
<div class="g-card mt-3 d-flex flex-wrap gap-2" style="max-width:680px">
    @unless($g['stopped_on'])
    <form method="post" action="{{ route('parent.rewards.stop', $g['id']) }}" data-confirm="Hentikan sasaran ini? Ganjaran yang sudah tercapai tetap menunggu untuk diserahkan.">@csrf<button class="btn btn-outline-secondary">Hentikan sasaran</button></form>
    @endunless
    <form method="post" action="{{ route('parent.rewards.delete', $g['id']) }}" data-confirm="Padam sasaran ini sepenuhnya?">@csrf<button class="btn btn-outline-danger">Padam</button></form>
</div>
@endif
@endsection
@push('scripts')
<script>
(function () {
    const f = document.getElementById('reward-form');
    f.addEventListener('click', (e) => {
        const b = e.target.closest('[data-idea]');
        if (!b) return;
        f.elements.reward.value = b.dataset.idea;
        f.elements.icon.value = b.dataset.iconValue;
    });
    const fixed = @json($g['scope'] ?? null);
    const sync = () => {
        const scope = f.elements.scope?.value || fixed;
        const period = f.elements.period?.value;
        const show = (el, on) => {
            el.classList.toggle('d-none', !on);
            el.querySelectorAll('input').forEach((i) => (i.disabled = !on));
        };
        f.querySelectorAll('[data-scope]').forEach((el) => show(el, el.dataset.scope === scope));
        f.querySelectorAll('[data-period]').forEach((el) => show(el, el.dataset.period.split(' ').includes(period)));
    };
    f.addEventListener('change', sync);
    sync();
})();
</script>
@endpush
