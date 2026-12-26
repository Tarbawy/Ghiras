@extends('layouts.app', ['title' => 'Mod Asrama'])
@section('content')
<h1 class="h4 mb-1">🏫 Mod Asrama</h1>
<p class="small text-muted">Untuk anak yang tidak dibenarkan membawa peranti. Cetak borang sebelum anak pulang ke asrama, kemudian imbas semasa anak kembali.</p>
@if($kids)<a href="{{ route('parent.boarding.scan') }}" class="btn btn-primary btn-lg w-100 mb-3"><i class="bi bi-camera"></i> Imbas borang</a>@endif
@forelse($kids as $k)
<div class="g-card mb-3">
    <div class="d-flex align-items-center gap-3">
        <div class="g-avatar">{{ $k['avatar'] ?: '👦' }}</div>
        <div class="flex-grow-1"><div class="fw-bold">{{ $k['name'] }}</div>
            @if($k['notice'])<div class="small text-muted">{{ $k['notice']['period'] ? 'Di asrama sehingga ' . tarikh($k['notice']['period']['ends_on'], false) : 'Sudah pulang' }}{{ $k['notice']['waiting'] ? ' · ' . $k['notice']['waiting'] . ' borang belum diisi' : '' }}</div>@endif
        </div>
        <a href="{{ route('parent.boarding.create', ['anak' => $k['id']]) }}" class="btn btn-sm btn-outline-primary text-nowrap"><i class="bi bi-plus-lg"></i> Tempoh</a>
    </div>
    @if($k['periods'])
    <div class="g-list mt-2">
        @foreach(array_slice($k['periods'], 0, 6) as $p)
        <a href="{{ route('parent.boarding.show', $p['id']) }}" class="g-item text-decoration-none text-body">
            <span class="body"><span class="name">{{ tarikh($p['starts_on'], false, true) }} – {{ tarikh($p['ends_on'], false) }}</span></span>
            <span class="g-chip {{ $p['state'] === 'now' ? 'g-chip-emerald' : '' }}">{{ ['soon' => 'Akan datang', 'now' => 'Sekarang', 'past' => 'Tamat'][$p['state']] }}</span><i class="bi bi-chevron-right text-muted"></i>
        </a>
        @endforeach
    </div>
    @endif
</div>
@empty
<div class="g-card g-empty"><div class="e">👦</div><div class="fw-bold">Belum ada profil anak</div><a href="{{ route('parent.children.create') }}" class="btn btn-primary mt-2">Tambah anak</a></div>
@endforelse
<p class="g-principle mt-3">Dalam tempoh asrama, hanya amalan yang dipilih dikira dan hari yang kosong tidak memutuskan istiqamah. Borang ini berasaskan kejujuran anak. Tujuannya melatih diri, bukan memantau dari jauh.</p>
@endsection
