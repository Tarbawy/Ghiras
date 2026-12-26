@extends('layouts.app', ['title' => 'Tetapan'])
@section('content')
<h1 class="h4 mb-3">Tetapan keluarga</h1>
<div class="row g-3">
<div class="col-lg-6">
    <div class="collapse {{ $errors->has('code') ? 'show' : '' }}" id="ubah-kod">
        <form method="post" action="{{ route('parent.settings.code') }}" class="g-card" data-confirm="Tukar kod keluarga? Peranti anak yang menggunakan kod lama perlu memasukkan kod baharu.">
            @csrf
            <div class="g-card-title">🔑 Ubah kod keluarga</div>
            <label class="form-label small fw-semibold" for="code">Kod baharu (6–12 huruf atau nombor)</label>
            <input class="form-control fw-bold text-uppercase mb-2" id="code" name="code" value="{{ old('code', $family->code) }}" maxlength="12" autocapitalize="characters" autocomplete="off" style="letter-spacing:3px">
            <div class="small text-muted mb-3">Pilih kod yang mudah diingat anak tetapi tidak mudah diteka orang lain (elakkan nama keluarga sahaja). PIN anak tetap diperlukan untuk log masuk.</div>
            <div class="d-flex flex-wrap gap-2">
                <button class="btn btn-primary" name="action" value="custom">Simpan kod</button>
                <button class="btn btn-outline-secondary" name="action" value="random"><i class="bi bi-shuffle"></i> Jana kod rawak</button>
            </div>
            <div class="alert alert-warning small mt-3 mb-0">Selepas kod ditukar, peranti dan app Ghiras Anak yang menggunakan kod lama akan meminta kod baharu sekali lagi.</div>
        </form>
    </div>
    <form method="post" action="{{ route('parent.settings.family') }}" class="g-card">
        @csrf
        <div class="g-card-title">🏡 Keluarga</div>
        <div class="mb-3"><label class="form-label fw-semibold">Nama keluarga</label><input class="form-control" name="name" value="{{ $family->name }}" required></div>
        <div class="mb-3"><label class="form-label fw-semibold">Kod keluarga (untuk log masuk anak)</label>
            <div class="input-group">
                <input class="form-control fw-bold" value="{{ $family->code }}" readonly style="letter-spacing:3px">
                <button type="button" class="btn btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#ubah-kod"><i class="bi bi-pencil"></i> Ubah</button>
            </div>
        </div>
        <div class="g-card-title mt-4">🎯 Pemarkahan</div>
        <div class="row g-2">
            <div class="col-6 mb-3"><label class="form-label small fw-semibold">Ambang istiqamah (%)</label><input type="number" class="form-control" name="streak_threshold" min="50" max="100" value="{{ $s['streak_threshold'] }}"></div>
            <div class="col-6 mb-3"><label class="form-label small fw-semibold">Bonus semua sasaran selesai</label><input type="number" class="form-control" name="daily_bonus" min="0" max="500" value="{{ $s['daily_bonus'] }}"></div>
            <div class="col-6 mb-3"><label class="form-label small fw-semibold">Bonus konsisten 7 hari</label><input type="number" class="form-control" name="streak7_bonus" min="0" value="{{ $s['streak7_bonus'] }}"></div>
            <div class="col-6 mb-3"><label class="form-label small fw-semibold">Bonus konsisten 30 hari</label><input type="number" class="form-control" name="streak30_bonus" min="0" value="{{ $s['streak30_bonus'] }}"></div>
            <div class="col-12 mb-3"><label class="form-label small fw-semibold">Anak boleh merekod sehingga berapa hari ke belakang</label><input type="number" class="form-control" name="backfill_days" min="0" max="7" value="{{ $s['backfill_days'] }}"></div>
        </div>
        <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" role="switch" name="muhasabah_reminder" value="1" id="muh" @checked($s['muhasabah_reminder'] === '1')>
            <label class="form-check-label" for="muh">Ajak anak bermuhasabah di halaman utamanya setiap malam (mulai jam 6 petang)</label>
        </div>
        <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" role="switch" name="deductions_enabled" value="1" id="ded" @checked($s['deductions_enabled'] === '1')>
            <label class="form-check-label" for="ded">Benarkan potongan mata (GP sahaja, dengan pemulihan melalui tugasan)</label>
        </div>
        <p class="g-principle">Disyorkan mengutamakan penghargaan dan pemulihan tingkah laku. Mata tidak akan menjadi negatif.</p>
        <button class="btn btn-primary">Simpan tetapan</button>
    </form>

    @include('partials.notifikasi', ['kids' => false])
    <form method="post" action="{{ route('parent.settings.reminders') }}" class="g-card">
        @csrf
        <div class="g-card-title">⏰ Peringatan malam</div>
        <p class="small text-muted">Dihantar sekali sehari kepada telefon yang menghidupkan notifikasi, dan hanya jika ada yang belum selesai. Anak dalam tempoh asrama tidak menerimanya.</p>
        @foreach(['remind_child' => ['Ingatkan anak yang belum menanda amalan', '22:00'], 'remind_parent' => ['Ringkasan perkara yang menunggu semakan saya', '23:59']] as $k => [$label, $max])
        <div class="d-flex align-items-center gap-2 mb-3">
            <div class="form-check form-switch flex-grow-1 mb-0">
                <input class="form-check-input" type="checkbox" role="switch" name="{{ $k }}" value="1" id="{{ $k }}" @checked($s[$k] === '1')>
                <label class="form-check-label" for="{{ $k }}">{{ $label }}</label>
            </div>
            <input type="time" class="form-control" style="width:auto" name="{{ $k }}_at" value="{{ old($k . '_at', $s[$k . '_at']) }}" max="{{ $max }}" required aria-label="Masa: {{ $label }}">
        </div>
        @endforeach
        @unless(\App\Services\Notices::running())
            <div class="alert alert-warning small">Peringatan malam belum berjalan kerana jadual automatik (cron) pada pelayan belum dipasang atau terhenti. Lihat bahagian <strong>Peringatan malam</strong> dalam panduan pemasangan. Notifikasi lain tetap berfungsi.</div>
        @endunless
        <button class="btn btn-primary">Simpan masa</button>
    </form>

    <div class="g-card g-kids-card" id="app-anak">
        <div class="g-card-title">📱 App Ghiras Anak</div>
        <div class="d-flex gap-3 align-items-start">
            <img src="{{ rel_asset('icons/anak-192.png') }}" alt="" width="64" height="64" class="rounded-4 flex-shrink-0">
            <div class="small">
                App khas untuk anak dengan ikon dan paparan sendiri. Anak hanya perlu tekan gambar profil dan masukkan PIN; kod keluarga diingat oleh peranti.
            </div>
        </div>
        <ol class="small mt-3 mb-2 ps-3">
            <li>Buka pautan di bawah pada telefon atau tablet anak.</li>
            <li>Android (Chrome): menu ⋮ → <em>Pasang aplikasi</em> / <em>Tambah ke skrin utama</em>. iPhone/iPad (Safari): butang Kongsi → <em>Add to Home Screen</em>.</li>
            <li>Ikon <strong>Ghiras Anak</strong> akan muncul di skrin utama.</li>
        </ol>
        @php $kidsLink = url('/anak/masuk') . '?kod=' . $family->code; @endphp
        <div class="input-group">
            <input class="form-control form-control-sm" value="{{ $kidsLink }}" readonly id="kids-link">
            <button type="button" class="btn btn-sm btn-outline-primary" data-copy="#kids-link"><i class="bi bi-clipboard"></i> Salin</button>
            <a class="btn btn-sm btn-primary" href="{{ $kidsLink }}" target="_blank" rel="noopener">Buka</a>
        </div>
        <div class="small text-muted mt-2">Pautan ini mengandungi kod keluarga. Kongsikan hanya dengan ahli keluarga.</div>
    </div>

    <form method="post" action="{{ route('parent.settings.domains') }}" class="g-card">
        @csrf
        <div class="g-card-title">⚖️ Pemberat domain</div>
        <p class="small text-muted">Menentukan sumbangan setiap domain kepada peratus pencapaian harian. Jumlah disyorkan 100%.</p>
        @foreach($domains as $d)
            <div class="d-flex align-items-center gap-2 mb-2">
                <span class="flex-grow-1">{{ $d['icon'] }} {{ $d['name'] }}</span>
                <div class="input-group input-group-sm" style="width:110px"><input type="number" class="form-control text-end" name="weight[{{ $d['id'] }}]" min="0" max="100" step="0.5" value="{{ (float) $d['weight'] }}"><span class="input-group-text">%</span></div>
            </div>
        @endforeach
        <div class="small text-muted mb-2">Jumlah semasa: <strong>{{ array_sum(array_map(fn($d) => (float) $d['weight'], $domains)) }}%</strong></div>
        <button class="btn btn-primary">Simpan pemberat</button>
    </form>
</div>

<div class="col-lg-6">
    <div class="g-card">
        <div class="g-card-title">👨‍👩‍👧 Ibu bapa / penjaga</div>
        @foreach($parents as $p)
            <div class="d-flex align-items-center gap-2 py-1"><span class="fs-4">{{ $p['avatar'] }}</span><div class="flex-grow-1"><div class="fw-semibold">{{ $p['name'] }}</div><div class="small text-muted">{{ ucfirst($p['relation']) }} · {{ $p['email'] }}</div></div></div>
        @endforeach
        <details class="mt-2">
            <summary class="fw-semibold text-emerald" style="cursor:pointer">+ Tambah ibu / ayah / penjaga</summary>
            <form method="post" action="{{ route('parent.settings.parent') }}" class="mt-2">
                @csrf
                <div class="row g-2">
                    <div class="col-7 mb-2"><input class="form-control" name="name" placeholder="Nama" required></div>
                    <div class="col-5 mb-2"><select class="form-select" name="relation"><option value="ibu">Ibu</option><option value="ayah">Ayah</option><option value="penjaga">Penjaga</option></select></div>
                    <div class="col-12 mb-2"><input type="email" class="form-control" name="email" placeholder="E-mel" required></div>
                    <div class="col-12 mb-2"><input type="password" class="form-control" name="password" placeholder="Kata laluan sementara (min. 8)" required autocomplete="new-password"></div>
                </div>
                <button class="btn btn-outline-primary btn-sm">Tambah akaun</button>
            </form>
        </details>
    </div>

    <form method="post" action="{{ route('parent.settings.account') }}" class="g-card">
        @csrf
        <div class="g-card-title">👤 Akaun saya</div>
        <div class="mb-3"><label class="form-label fw-semibold">Nama</label><input class="form-control" name="name" value="{{ $me->name }}" required></div>
        <div class="mb-3">
            <label class="form-label fw-semibold">Avatar</label>
            @include('partials.avatar-field', ['value' => old('avatar', $me->avatar), 'id' => 'saya'])
        </div>
        <div class="mb-3">
            <label class="form-label fw-semibold">PIN peranti keluarga {{ $me->pin_hash ? '(telah ditetapkan)' : '' }}</label>
            <input type="password" class="form-control" name="pin" inputmode="numeric" maxlength="6" placeholder="4–6 digit untuk tukar profil dengan pantas" autocomplete="new-password">
            @if($me->pin_hash)<div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="remove_pin" value="1" id="rp"><label class="form-check-label small" for="rp">Buang PIN</label></div>@endif
        </div>
        <details class="mb-3">
            <summary class="fw-semibold" style="cursor:pointer">Tukar kata laluan</summary>
            <input type="password" class="form-control mt-2" name="current_password" placeholder="Kata laluan semasa" autocomplete="current-password">
            <input type="password" class="form-control mt-2" name="new_password" placeholder="Kata laluan baharu" autocomplete="new-password">
            <input type="password" class="form-control mt-2" name="new_password_confirmation" placeholder="Sahkan kata laluan baharu" autocomplete="new-password">
        </details>
        <button class="btn btn-primary">Simpan akaun</button>
    </form>
</div>
</div>
@endsection
