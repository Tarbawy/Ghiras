@extends('layouts.app', ['title' => $child ? 'Ubah Profil' : 'Tambah Anak'])
@section('content')
@php $editing = (bool) $child; @endphp
<a href="{{ $editing ? route('parent.children.show', $child['id']) : route('parent.children') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Kembali</a>
<h1 class="h4 my-2">{{ $editing ? 'Ubah profil ' . $child['name'] : 'Tambah profil anak' }}</h1>
<form method="post" class="g-card p-4" style="max-width:640px" action="{{ $editing ? route('parent.children.edit', $child['id']) : route('parent.children.create') }}">
    @csrf
    <div class="mb-3">
        <label class="form-label fw-semibold">Avatar</label>
        @include('partials.avatar-field', ['value' => old('avatar', $child['avatar'] ?? '👦'), 'id' => 'anak'])
    </div>
    <div class="row g-2">
        <div class="col-sm-7 mb-3">
            <label class="form-label fw-semibold" for="name">Nama panggilan</label>
            <input class="form-control" id="name" name="name" value="{{ old('name', $child['name'] ?? '') }}" required>
        </div>
        <div class="col-sm-5 mb-3">
            <label class="form-label fw-semibold" for="username">Nama pengguna</label>
            <input class="form-control" id="username" name="username" value="{{ old('username', $child['username'] ?? '') }}" required autocapitalize="off" placeholder="cth. abdullah">
            <div class="form-text">Huruf kecil, nombor, titik atau sengkang.</div>
        </div>
    </div>
    <div class="row g-2">
        <div class="col-sm-5 mb-3">
            <label class="form-label fw-semibold" for="birth_date">Tarikh lahir</label>
            <input type="date" class="form-control" id="birth_date" name="birth_date" value="{{ old('birth_date', $child['birth_date'] ?? '') }}">
        </div>
        <div class="col-sm-3 mb-3">
            <label class="form-label fw-semibold" for="gender">Jantina</label>
            <select class="form-select" id="gender" name="gender">
                <option value="">–</option>
                <option value="L" @selected(old('gender', $child['gender'] ?? '') === 'L')>Lelaki</option>
                <option value="P" @selected(old('gender', $child['gender'] ?? '') === 'P')>Perempuan</option>
            </select>
        </div>
        <div class="col-sm-4 mb-3">
            <label class="form-label fw-semibold" for="pin">PIN {{ $editing ? 'baharu' : '' }}</label>
            <input type="password" class="form-control text-center fw-bold" id="pin" name="pin" inputmode="numeric" pattern="[0-9]*" maxlength="6" {{ $editing ? '' : 'required' }} placeholder="4–6 digit" autocomplete="new-password">
            @if($editing)<div class="form-text">Biarkan kosong jika tidak ditukar.</div>@endif
        </div>
    </div>
    <div class="mb-3">
        <label class="form-label fw-semibold" for="birth_hijri_adj">Tarikh lahir Hijrah</label>
        @include('growth._adj', ['name' => 'birth_hijri_adj', 'value' => old('birth_hijri_adj', $child['birth_hijri_adj'] ?? 0)])
        <div class="form-text">
            @if($editing && $child['birth_date'])Kini dikira sebagai <strong>{{ \App\Support\Hijri::format($child['birth_date'], (int) $child['birth_hijri_adj']) }}</strong>. @endif
            Hari Hijrah bermula pada waktu Maghrib. Pilih lewat sehari jika anak lahir selepas Maghrib.
        </div>
    </div>
    <div class="mb-3">
        <label class="form-label fw-semibold" for="daily_note">Sasaran / catatan ibu bapa (pilihan)</label>
        <input class="form-control" id="daily_note" name="daily_note" value="{{ old('daily_note', $child['daily_note'] ?? '') }}" placeholder="cth. Fokus solat awal waktu bulan ini">
    </div>
    @if($editing)
        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" @checked($child['is_active'])>
            <label class="form-check-label" for="is_active">Profil aktif (boleh log masuk)</label>
        </div>
    @else
        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" id="assign_defaults" name="assign_defaults" value="1" checked>
            <label class="form-check-label" for="assign_defaults">Tetapkan semua amalan asas keluarga kepada anak ini (boleh diubah selepas ini)</label>
        </div>
    @endif
    <button class="btn btn-primary btn-lg">{{ $editing ? 'Simpan perubahan' : 'Tambah anak' }}</button>
</form>
@endsection
