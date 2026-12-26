@extends('layouts.app', ['title' => $p ? 'Ubah tempoh asrama' : 'Tempoh asrama baharu'])
@section('content')
@php
    use App\Services\OmrSheet;
    $old = session()->hasOldInput();
    $picked = $p['activities'] ?? $last['activities'] ?? null;
    // Kali pertama: cadangkan solat, bacaan al-Quran dan satu kebaikan sahaja
    if ($picked === null) {
        $picked = array_map(fn ($a) => $a['suggest'], array_slice(array_filter($choices, fn ($a) => preg_match('/^solat|membaca al-quran|membantu orang/iu', $a['name'])), 0, 8, true));
    }
    $on = $old ? array_map('intval', (array) old('on', [])) : array_keys($picked);
    $flag = fn (string $k, bool $def) => $old ? (bool) old($k) : (bool) ($p[$k] ?? $last[$k] ?? $def);
    $cur = null;
@endphp
<a href="{{ $p ? route('parent.boarding.show', $p['id']) : route('parent.boarding') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> {{ $p ? 'Tempoh asrama' : 'Mod Asrama' }}</a>
<h1 class="h4 my-2">{{ $p ? 'Ubah tempoh asrama' : 'Tempoh asrama' }} {{ $c['name'] }}</h1>
<form method="post" action="{{ $p ? route('parent.boarding.edit', $p['id']) : route('parent.boarding.create') }}" class="g-card p-4" style="max-width:680px" id="boarding-form">
    @csrf <input type="hidden" name="child" value="{{ $c['id'] }}">
    <div class="row g-2">
        <div class="col-6 mb-2"><label class="form-label fw-semibold" for="b-from">Tarikh masuk asrama</label><input type="date" class="form-control" id="b-from" name="starts_on" value="{{ old('starts_on', $p['starts_on'] ?? today_str()) }}" required></div>
        <div class="col-6 mb-2"><label class="form-label fw-semibold" for="b-to">Tarikh pulang</label><input type="date" class="form-control" id="b-to" name="ends_on" value="{{ old('ends_on', $p['ends_on'] ?? date('Y-m-d', strtotime('+13 days'))) }}" required></div>
    </div>
    <div class="d-flex flex-wrap gap-2 mb-2">@foreach([7 => '1 minggu', 14 => '2 minggu', 28 => '4 minggu'] as $n => $t)<button type="button" class="btn btn-sm btn-light border" data-len="{{ $n }}">{{ $t }}</button>@endforeach</div>
    <div class="form-text mb-3">Kedua-dua tarikh ini termasuk dalam borang. Satu borang dicetak bagi setiap minggu, jadi ia sesuai sama ada anak pulang setiap minggu, dua minggu atau sebulan sekali.</div>

    <div class="form-label fw-semibold">Amalan pada borang <span class="text-muted fw-normal">(<span data-n>0</span> daripada {{ OmrSheet::MAX_ROWS }})</span></div>
    <div class="form-text mt-0 mb-2">Pilih sedikit sahaja. Amalan yang tidak dipilih tidak dikira sepanjang tempoh asrama.</div>
    @forelse($choices as $id => $a)
        @if($cur !== $a['domain_name'])@php $cur = $a['domain_name']; @endphp<div class="g-domain-head">{{ $a['domain_icon'] }} {{ $a['domain_name'] }}</div>@endif
        <div class="d-flex align-items-center gap-2 py-1">
            <div class="form-check flex-grow-1 mb-0"><input class="form-check-input" type="checkbox" name="on[]" value="{{ $id }}" id="ba{{ $id }}" @checked(in_array($id, $on, true)) data-act><label class="form-check-label" for="ba{{ $id }}">{{ $a['icon'] ?: '📌' }} {{ $a['name'] }}</label></div>
            @if(count($a['modes']) > 1)
            <select class="form-select form-select-sm" style="width:11.5rem" name="mode[{{ $id }}]" aria-label="Cara menanda {{ $a['name'] }}">@foreach($a['modes'] as $m => $t)<option value="{{ $m }}" @selected((int) old("mode.$id", $picked[$id] ?? $a['suggest']) === $m)>{{ $t }}</option>@endforeach</select>
            @endif
        </div>
    @empty
        <div class="g-empty small">Belum ada amalan ditetapkan. <a href="{{ route('parent.children.assignments', $c['id']) }}">Tetapkan amalan {{ $c['name'] }}</a> dahulu.</div>
    @endforelse
    <div class="form-text mb-3">Butiran seperti surah atau tajuk buku tidak diperlukan pada kertas. Amalan yang direkod oleh ibu bapa sahaja tidak disenaraikan.</div>

    <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="with_lines" value="1" id="b-lines" @checked($flag('with_lines', true))><label class="form-check-label" for="b-lines">Sediakan ruang menulis muhasabah</label></div>
    <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="show_name" value="1" id="b-name" @checked($flag('show_name', false))><label class="form-check-label" for="b-name">Cetak nama anak pada borang<span class="small text-muted d-block">Jika tidak ditanda, borang tidak mendedahkan pemiliknya apabila tercicir. Kod QR tidak pernah mengandungi nama.</span></label></div>
    @if($p)<div class="alert alert-info small">Jika senarai amalan diubah, cetak semula borang minggu yang berbaki. Borang lama yang sudah dicetak masih boleh diimbas.</div>@endif
    <button class="btn btn-primary btn-lg w-100">Simpan</button>
</form>
@endsection
@push('scripts')
<script>
(function () {
  const f = document.getElementById('boarding-form'), max = {{ OmrSheet::MAX_ROWS }};
  const count = () => { const n = f.querySelectorAll('[data-act]:checked').length; f.querySelector('[data-n]').textContent = n; f.querySelectorAll('[data-act]:not(:checked)').forEach((b) => (b.disabled = n >= max)); };
  f.addEventListener('change', count); count();
  f.addEventListener('click', (e) => {
    const b = e.target.closest('[data-len]'); if (!b || !f.starts_on.value) return;
    const d = new Date(f.starts_on.value + 'T00:00:00Z'); d.setUTCDate(d.getUTCDate() + Number(b.dataset.len) - 1);
    f.ends_on.value = d.toISOString().slice(0, 10);
  });
})();
</script>
@endpush
