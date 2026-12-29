@extends('layouts.app', ['title' => 'Papan Pemuka'])
@section('content')
<div class="g-hero mb-3">
    <div class="muted small">{{ tarikh(today_str()) }}</div>
    <h1 class="h4 mb-1">Assalamualaikum, {{ auth()->user()->name }}!</h1>
    <div class="muted">{{ greeting_time() }}. Semoga Allah memudahkan urusan mentarbiah anak-anak hari ini.</div>
    <div class="d-flex flex-wrap gap-3 mt-3 fw-bold">
        <span>👨‍👩‍👧‍👦 {{ count($cards) }} anak</span>
        <a href="{{ route('parent.approvals') }}" class="text-white text-decoration-none">⏳ {{ $pendingCount }} pengesahan</a>
        <span class="muted">Kod keluarga: <span class="text-white" style="letter-spacing:2px">{{ $family->code }}</span></span>
    </div>
</div>

@include('partials.notifikasi-ajak', ['kids' => false])
@if($invite)
<a href="{{ route('parent.play') }}" class="g-card g-talk d-flex align-items-center gap-3 text-decoration-none text-body mb-3">
    <span style="font-size:2rem">🎮</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">{{ $invite }} mengajak bermain bersama</span><span class="small text-muted">Sertai sebelum permainan bermula</span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif
@foreach($waitingTalk as $w)
<a href="{{ route('parent.children.feelings', $w['child_id']) }}" class="g-card g-talk d-flex align-items-center gap-3 text-decoration-none text-body mb-3">
    <span style="font-size:2rem">{{ \App\Services\Feelings::MOODS[$w['mood']][0] }}</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">{{ $w['name'] }} mahu berbual dengan ayah atau ibu</span><span class="small text-muted">{{ tarikh($w['feel_date']) }} · Baca dan balas</span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endforeach

@if($reflectionsWaiting)
<div class="g-card mb-3">
    <div class="g-card-title">🌙 Muhasabah yang dikongsi</div>
    @foreach($reflectionsWaiting as $w)
        <a href="{{ route('parent.children.reflections', $w['child_id']) }}" class="d-flex align-items-center gap-2 py-1 text-decoration-none text-body"><span>{{ $w['avatar'] ?: '👦' }}</span><span class="flex-grow-1">{{ $w['name'] }} <span class="small text-muted">· {{ $w['n'] }} menunggu balasan</span></span><i class="bi bi-chevron-right text-muted"></i></a>
    @endforeach
</div>
@endif

@include('partials.boarding-waiting')
@include('partials.quran-waiting')
@include('partials.hadith-waiting')
@include('partials.recovery-waiting')
@include('partials.shop-waiting')

@if($rewardsWaiting)
<a href="{{ route('parent.rewards') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body mb-3">
    <span style="font-size:2rem">🎁</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">{{ $rewardsWaiting }} ganjaran telah dicapai</span><span class="small text-muted">Serahkan segera supaya anak merasai hasil usahanya</span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif

@if($missionsWaiting)
<a href="{{ route('parent.missions') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body mb-3">
    <span style="font-size:2rem">🎯</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">{{ $missionsWaiting }} misi telah cukup</span><span class="small text-muted">Sahkan supaya anak menerima bonusnya</span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif

@if($missionsEnding)
<a href="{{ route('parent.missions') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body mb-3">
    <span style="font-size:2rem">⏰</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">{{ count($missionsEnding) }} misi hampir tamat</span>
    @foreach(array_slice($missionsEnding, 0, 3) as $u)<span class="small text-muted d-block">{{ $u['mission']['title'] }} · {{ $u['child']['name'] ?? 'Bersama' }} · {{ $u['days_left'] ? 'tamat esok' : 'hari terakhir' }}</span>@endforeach</span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif

@if($pendingCount)
<div class="g-card mb-3">
    <div class="g-card-title justify-content-between"><span>⏳ Menunggu pengesahan</span><a href="{{ route('parent.approvals') }}" class="small">Lihat semua ({{ $pendingCount }})</a></div>
    <ul class="g-list">
        @foreach($pending as $p)
            <li class="g-item">
                <div class="emoji">{{ $p['icon'] ?: '📌' }}</div>
                <div class="body">
                    <div class="name">{{ $p['activity'] }} @if($p['per_unit'])<span class="text-muted small">· {{ $p['quantity'] }} {{ $p['unit_label'] }}</span>@endif</div>
                    <div class="meta">{{ $p['avatar'] }} {{ $p['child'] }} · {{ tarikh($p['log_date'], false, true) }}@if($p['note']) · “{{ $p['note'] }}”@endif</div>
                    @include('partials.log-details', ['l' => ['note' => null] + $p, 'photoRoute' => 'parent.photo'])
                </div>
                <form method="post" action="{{ route('parent.approvals.decide') }}" class="d-flex gap-1">
                    @csrf <input type="hidden" name="ids[]" value="{{ $p['id'] }}">
                    <button name="action" value="approve" class="btn btn-sm btn-primary" title="Sahkan"><i class="bi bi-check-lg"></i></button>
                    <button name="action" value="reject" class="btn btn-sm btn-outline-secondary" title="Kembalikan"><i class="bi bi-arrow-counterclockwise"></i></button>
                </form>
            </li>
        @endforeach
    </ul>
</div>
@endif

<div class="g-section-title"><span>Anak-anak hari ini</span><a href="{{ route('parent.children.create') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-plus-lg"></i> Tambah anak</a></div>
@forelse($cards as $c)
    @include('partials.child-card', ['c' => $c])
@empty
    <div class="g-card g-empty">
        <div class="e">🌰</div>
        <div class="fw-bold mb-1">Belum ada profil anak</div>
        <p class="small">Mulakan dengan menambah profil anak pertama. Setiap anak akan mempunyai kebun mayanya sendiri.</p>
        <a href="{{ route('parent.children.create') }}" class="btn btn-primary">Tambah anak</a>
    </div>
@endforelse

<div class="row g-3 mt-1">
    <div class="col-md-6">
        <a href="{{ route('parent.garden') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none h-100">
            <span style="font-size:2rem">🏡</span><span><span class="fw-bold d-block text-body">Kebun keluarga</span><span class="small text-muted">Bunga istiqamah semua anak dalam satu kebun bersama</span></span>
        </a>
    </div>
    <div class="col-md-6">
        <a href="{{ route('parent.reports') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none h-100">
            <span style="font-size:2rem">📊</span><span><span class="fw-bold d-block text-body">Laporan</span><span class="small text-muted">Carta kemajuan setiap anak, laporan bulanan, PDF dan Excel</span></span>
        </a>
    </div>
    <div class="col-md-6">
        <a href="{{ route('parent.messages') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none h-100">
            <span style="font-size:2rem">💌</span><span><span class="fw-bold d-block text-body">Pesanan</span><span class="small text-muted">Hantar penghargaan, semangat, nasihat atau doa kepada anak</span></span>
        </a>
    </div>
    <div class="col-md-6">
        <a href="{{ route('parent.quran') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none h-100">
            <span style="font-size:2rem">📖</span><span><span class="fw-bold d-block text-body">Bacaan al-Quran</span><span class="small text-muted">Beri petikan pendek, dengar rakaman anak dan sahkan</span></span>
        </a>
    </div>
    <div class="col-md-6">
        <a href="{{ route('parent.hadith') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none h-100">
            <span style="font-size:2rem">📜</span><span><span class="fw-bold d-block text-body">Hadith Nabawi</span><span class="small text-muted">Luluskan hadith pendek, kemudian latih anak membaca, memahami dan menghafalnya</span></span>
        </a>
    </div>
    <div class="col-md-6">
        <a href="{{ route('parent.boarding') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none h-100">
            <span style="font-size:2rem">🏫</span><span><span class="fw-bold d-block text-body">Mod Asrama</span><span class="small text-muted">Borang bercetak untuk anak di asrama, diimbas dengan kamera semasa pulang</span></span>
        </a>
    </div>
    <div class="col-md-6">
        <a href="{{ route('parent.missions') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none h-100">
            <span style="font-size:2rem">🎯</span><span><span class="fw-bold d-block text-body">Misi khas</span><span class="small text-muted">Cabaran bertempoh seperti misi Ramadan atau hafazan sebulan</span></span>
        </a>
    </div>
    <div class="col-md-6">
        <a href="{{ route('parent.badges') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none h-100">
            <span style="font-size:2rem">🏅</span><span><span class="fw-bold d-block text-body">Lencana</span><span class="small text-muted">Iktiraf sahsiah anak seperti berani, jujur dan amanah</span></span>
        </a>
    </div>
    <div class="col-md-6">
        <a href="{{ route('parent.rewards') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none h-100">
            <span style="font-size:2rem">🎁</span><span><span class="fw-bold d-block text-body">Ganjaran</span><span class="small text-muted">Tetapkan sasaran GP dan ganjaran untuk seorang anak atau sekumpulan</span></span>
        </a>
    </div>
    <div class="col-md-6">
        <a href="{{ route('parent.shop') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none h-100">
            <span style="font-size:2rem">🛍️</span><span><span class="fw-bold d-block text-body">Kedai GP</span><span class="small text-muted">Sediakan ganjaran yang ditebus anak dengan GP</span></span>
        </a>
    </div>
    <div class="col-md-6">
        <a href="{{ route('parent.play') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none h-100">
            <span style="font-size:2rem">🤝</span><span><span class="fw-bold d-block text-body">Main bersama</span><span class="small text-muted">Bermain dengan anak, cuba setiap permainan dan beri masa bermain</span></span>
        </a>
    </div>
    <div class="col-md-6">
        <a href="{{ route('parent.points') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none h-100">
            <span style="font-size:2rem">🌟</span><span><span class="fw-bold d-block text-body">Beri markah spontan</span><span class="small text-muted">Hargai kebaikan yang dilihat hari ini</span></span>
        </a>
    </div>
    <div class="col-md-6">
        <a href="{{ route('parent.activities') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none h-100">
            <span style="font-size:2rem">📋</span><span><span class="fw-bold d-block text-body">Urus amalan</span><span class="small text-muted">Tambah, ubah dan tetapkan amalan anak</span></span>
        </a>
    </div>
</div>

<div class="g-card mt-3 g-install-banner align-items-center gap-3">
    <span style="font-size:1.8rem">📲</span>
    <div class="flex-grow-1"><div class="fw-bold">Pasang Ghiras di skrin utama</div><div class="small text-muted">Buka seperti aplikasi, tanpa bar alamat.</div></div>
    <button class="btn btn-primary btn-sm" data-install>Pasang</button>
</div>

<a href="{{ route('parent.settings') }}#app-anak" class="g-card g-kids-card mt-3 d-flex align-items-center gap-3 text-decoration-none">
    <img src="{{ rel_asset('icons/anak-192.png') }}" alt="" width="48" height="48" class="rounded-3">
    <span class="flex-grow-1"><span class="fw-bold d-block text-body">App Ghiras Anak</span><span class="small text-muted">Pasang app khas anak di telefon atau tablet mereka</span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>

<p class="g-principle mt-4">“Mata aplikasi bukan pahala di sisi Allah.” Ghiras membantu membina tabiat; keikhlasan dan kasih sayang tetap menjadi asas tarbiah.</p>
@endsection
