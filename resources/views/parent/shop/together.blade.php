@extends('layouts.app', ['title' => 'Main Bersama'])
@section('content')
@php use App\Services\Together; use App\Services\Duel; use App\Services\WordMatch; $old = session()->hasOldInput(); @endphp
<a href="{{ route('parent.play') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Main bersama</a>
<h1 class="h4 my-2">⚙️ Tetapan Main bersama</h1>
<p class="small text-muted">Penyertaan percuma dan hadiah datang daripada sistem, jadi GP anak yang kalah tidak berkurang. Hanya GP diberi, bukan XP, dan sasaran ganjaran tidak mengiranya. Dalam Kuiz Pantas, Dam Ular Ilmu dan Bina Masjid, setiap anak menerima soalan mengikut umurnya. Masa bermain dikira dalam <a href="{{ route('parent.games') }}">had masa sehari</a>, kecuali <a href="{{ route('parent.playtime') }}">masa yang anda anugerahkan</a>. Bermain dengan ibu bapa memberi anak GP yang sama; ibu bapa tidak menerima GP.</p>

<form method="post" action="{{ route('parent.together') }}" class="g-card" style="max-width:680px">
    @csrf
    <div class="form-check form-switch fs-5 mb-3">
        <input class="form-check-input" type="checkbox" role="switch" id="tg-on" name="on" value="1" @checked($old ? old('on') : $set['on'])>
        <label class="form-check-label fw-bold" for="tg-on">Buka permainan bersama</label>
    </div>
    <div class="row g-2">
        <div class="col-6 mb-2"><label class="form-label fw-semibold" for="tg-from">Dibuka dari</label><input type="time" class="form-control" id="tg-from" name="from" value="{{ old('from', $set['from']) }}" required></div>
        <div class="col-6 mb-2"><label class="form-label fw-semibold" for="tg-until">Hingga</label><input type="time" class="form-control" id="tg-until" name="until" value="{{ old('until', $set['until']) }}" required></div>
        @foreach(['team' => ['🕌 Misi bersama berjaya', 'Bagi setiap anak'], 'win' => ['🏆 Menang perlawanan', 'Seri dalam dam atau catur: ' . Together::tie(\App\Support\Ctx::familyId()) . ' GP'], 'join' => ['🌱 Menyertai', 'Jika sekurang-kurangnya ' . Together::EFFORT . ' jawapan betul atau ' . Duel::EFFORT . ' langkah atau ' . WordMatch::EFFORT . ' kata'], 'cap' => ['Had GP sehari', 'Setiap anak. Isi 0 untuk bermain tanpa GP']] as $k => [$label, $help])
        <div class="col-6 mb-2"><label class="form-label fw-semibold" for="tg-{{ $k }}">{{ $label }}</label>
            <div class="input-group"><input type="number" class="form-control" id="tg-{{ $k }}" name="{{ $k }}" min="0" max="{{ $k === 'cap' ? 200 : 100 }}" value="{{ old($k, $set[$k]) }}" required><span class="input-group-text">GP</span></div>
            <div class="form-text">{{ $help }}</div></div>
        @endforeach
    </div>
    <button class="btn btn-primary btn-lg w-100 mt-2">Simpan</button>
</form>

<a href="{{ route('parent.quiz') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body mt-3" style="max-width:680px">
    <span class="fs-2">❓</span><span class="flex-grow-1"><b class="d-block">Soalan kuiz</b><span class="small text-muted">{{ $own ? num($own) . ' soalan keluarga.' : 'Tambah soalan sendiri.' }} Sunting, import, eksport dan semak soalan sirah.</span></span><i class="bi bi-chevron-right"></i>
</a>

<div class="g-section-title">📋 Permainan terkini</div>
<div class="g-card" style="max-width:680px">
    @forelse($history as $r)
    <div class="py-2 {{ $loop->first ? '' : 'border-top' }}">
        <div class="fw-semibold small">{{ Together::GAMES[$r['game']][0] }} {{ Together::GAMES[$r['game']][1] }} · {{ Together::topicName($r) }}@if($r['game'] === 'masjid') · {{ $r['won'] ? 'Siap' : 'Belum siap' }}@endif</div>
        <div class="small text-muted">{{ tarikh(substr($r['updated_at'], 0, 10), false, true) }}, {{ jam(substr($r['updated_at'], 11, 5)) }}</div>
        @foreach($r['players'] as $p)
        <div class="small">{{ $p['avatar'] ?: '🧒' }} {{ $p['name'] }}{{ $r['game'] !== 'masjid' && $p['is_winner'] ? ' 🏆' : '' }} · {{ Duel::is($r['game']) ? "{$p['answered']} langkah" : (WordMatch::is($r['game']) ? "{$p['correct']} kata, {$p['score']} mata" : "{$p['correct']} betul daripada {$p['answered']}") }} · {{ $p['gp'] ? "+{$p['gp']} GP" : ($p['kind'] === 'parent' ? 'ibu bapa' : 'tiada GP') }}</div>
        @endforeach
    </div>
    @empty
    <p class="small text-muted mb-0">Belum ada permainan. Anak membukanya melalui kad Main bersama di skrin Utama, kemudian adik-beradiknya menyertai pada peranti lain atau peranti yang sama.</p>
    @endforelse
</div>

@endsection
