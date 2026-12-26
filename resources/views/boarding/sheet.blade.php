@extends('layouts.app', ['title' => 'Borang asrama'])
@section('content')
@php
    use App\Services\Muhasabah;
    $L = $s['layout'];
    $dates = array_map(fn ($i) => date('Y-m-d', strtotime("{$s['week_on']} +$i days")), range(0, 6));
    $usable = fn (int $d) => in_array($dates[$d], $s['days'], true) && $dates[$d] <= today_str();
    $old = session()->hasOldInput();
    $starred = $old ? array_map('intval', (array) old('stars', [])) : array_map(fn ($d) => (int) date('N', strtotime($d)) - 1, $s['starred']);
    $isExcused = fn (int $d) => (bool) array_filter($cells, fn ($r) => ($r[$d]['status'] ?? null) === 'excused');
    $url = $isParent ? route('parent.boarding.sheet', $s['id']) : route('child.boarding.sheet', $s['id']);
@endphp
<a href="{{ $back }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> {{ $isParent ? 'Tempoh asrama' : 'Borang asrama' }}</a>
<h1 class="h4 mt-2 mb-1">{{ $isParent ? ($s['avatar'] ?: '👦') . ' ' . $s['child'] : '🏫 Borang asrama' }}</h1>
<div class="text-muted mb-3">{{ $s['label'] }}</div>

@if($s['saved_at'])
<div class="alert alert-info small">Disimpan oleh <strong>{{ $s['saver'] ?? 'pengguna' }}</strong>{{ $s['saver_role'] === 'parent' ? ' (ibu bapa)' : '' }} pada {{ tarikh($s['saved_at'], false) }}. Menyimpan sekali lagi hanya membetulkan rekod, tidak menggandakannya.</div>
@endif
@if($isParent && $s['starred'])
<div class="g-card g-talk mb-3">★ <strong>{{ $s['child'] }} mahu berbincang</strong> tentang {{ implode(', ', array_map(fn ($d) => tarikh($d, true, true), $s['starred'])) }}. Tanya dengan lembut apabila ada masa berdua.</div>
@endif

<form method="post" action="{{ $url }}" class="g-card" data-omr-grid data-sheet="{{ $s['id'] }}" @if(request()->boolean('imbas') && !$old) data-scan="1" @endif>
    @csrf <input type="hidden" name="method" value="{{ old('method', 'manual') }}">
    <div class="mb-3" data-omr-ask hidden>
        <div class="fw-bold">✅ <span data-omr-total></span></div>
        <div class="small text-muted" data-omr-left aria-live="polite"></div>
        <div class="mt-2" data-omr-asks></div>
    </div>
    <div class="small text-muted mb-2">Tekan petak untuk menukar tandanya. Susunannya sama dengan kertas. <strong>Belum disimpan</strong> sehingga butang di bawah ditekan.</div>
    <div class="g-omr"><table>
        <thead><tr><th></th>@foreach($dates as $d => $date)<th class="{{ $usable($d) ? '' : 'opacity-50' }}">{{ DAY_NAMES[$d] }}<small>{{ (int) substr($date, 8) }}</small></th>@endforeach</tr></thead>
        <tbody>
        @foreach($L['rows'] as $r => $row)
        <tr><th scope="row">{{ $row['name'] }}@if($row['unit'])<small>{{ $row['unit'] }}</small>@endif</th>
            @foreach($dates as $d => $date)
            @php $c = $cells[$r][$d] ?? null; @endphp
            <td>@if(!$c)<div class="g-omr-off"></div>@else
                @php $v = $c['locked'] ? $c['value'] : (int) old("cells.$r.$d", $c['value']); $one = count($row['opts']) === 1; $name = $row['name'] . ', ' . tarikh($date, true, true); @endphp
                <input type="hidden" name="cells[{{ $r }}][{{ $d }}]" value="{{ $v }}"><button type="button" class="g-omr-cell {{ $v ? 'on' : '' }}" data-key="{{ $r }},{{ $d }}" data-opts="{{ implode(',', $row['opts']) }}" data-name="{{ $name }}" aria-label="{{ $name }}: {{ $v ? ($one ? 'ditanda' : $v) : 'kosong' }}{{ $c['locked'] ? ' (dikunci)' : '' }}" @disabled($c['locked'])>{{ $v ? ($one ? '✓' : $v) : ($c['locked'] ? '–' : '') }}</button>
            @endif</td>
            @endforeach
        </tr>
        @endforeach
        @php $starRow = count($L['rows']); @endphp
        <tr><th scope="row">★ Mahu bincang</th>
            @foreach($dates as $d => $date)<td>@if($usable($d))@php $on = in_array($d, $starred, true); @endphp
                <input type="checkbox" class="visually-hidden" tabindex="-1" aria-hidden="true" name="stars[]" value="{{ $d }}" @checked($on)><button type="button" class="g-omr-cell {{ $on ? 'on' : '' }}" data-key="{{ $starRow }},{{ $d }}" data-opts="1" data-name="Mahu bincang, {{ tarikh($date, true, true) }}" aria-label="Mahu bincang, {{ tarikh($date, true, true) }}: {{ $on ? 'ditanda' : 'kosong' }}">{{ $on ? '✓' : '' }}</button>
            @else<div class="g-omr-off"></div>@endif</td>@endforeach
        </tr>
        @if($isParent)
        <tr><th scope="row">⚪ Uzur</th>
            @foreach($dates as $d => $date)<td>@if($usable($d))<label class="g-omr-day" title="Uzur pada {{ tarikh($date, true, true) }}"><input type="checkbox" class="form-check-input" name="excused[]" value="{{ $d }}" aria-label="Uzur, {{ tarikh($date, true, true) }}" @checked($old ? in_array((string) $d, (array) old('excused', []), true) : $isExcused($d))></label>@else<div class="g-omr-off"></div>@endif</td>@endforeach
        </tr>
        @endif
        </tbody>
    </table></div>
    @if($isParent)<div class="small text-muted mt-2">⚪ Uzur: amalan sasaran yang kosong pada hari itu dikecualikan daripada peratus, contohnya sakit, haid atau musafir. Menyimpan borang ini turut mengesahkan rekod anak yang masih menunggu.</div>
    @else<div class="small text-muted mt-2">Hari yang kosong semuanya tidak dikira tertinggal. Petak yang dikunci telah disahkan oleh ayah atau ibu.</div>@endif

    @if($reflect)
    <details class="mt-3" @if(old('grateful') || old('improve') || old('resolve')) open @endif>
        <summary class="fw-bold">🌙 Salin muhasabah minggu ini (pilihan)</summary>
        <p class="small text-muted mt-2 mb-2">Tulisan pada kertas tidak dibaca oleh app. Taip di sini jika kamu mahu menyimpannya.</p>
        @foreach(Muhasabah::QUESTIONS as $k => [$ico])
            <label class="form-label fw-semibold small" for="bm-{{ $k }}">{{ $ico }} {{ ['grateful' => 'Saya bersyukur kerana', 'improve' => 'Saya mahu memperbaiki', 'resolve' => 'Azam minggu depan'][$k] }}</label>
            <textarea class="form-control mb-2" id="bm-{{ $k }}" name="{{ $k }}" rows="2" maxlength="500" dir="auto">{{ old($k) }}</textarea>
        @endforeach
        <div class="g-form-types">
            <label><input type="radio" name="share" value="1" @checked(old('share') === '1')><span><b>👀 Ayah dan ibu</b><small>Mereka boleh membaca dan membalasnya</small></span></label>
            <label><input type="radio" name="share" value="0" @checked(old('share') === '0')><span><b>🔒 Saya sahaja</b><small>Tidak dipaparkan kepada ayah dan ibu dalam app</small></span></label>
        </div>
    </details>
    @endif
    <button class="btn btn-primary btn-lg w-100 mt-3">{{ $isParent ? 'Simpan dan sahkan' : 'Simpan rekod' }}</button>
</form>
<p class="g-principle mt-3">🤲 <strong>Amanah:</strong> tandakan hanya amalan yang benar-benar dilakukan. Borang ini untuk melatih diri, bukan untuk mencari salah.</p>
@endsection
@push('scripts')<script src="{{ asset_v('assets/js/asrama.js') }}"></script>@endpush
