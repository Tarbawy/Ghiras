@extends('layouts.app', ['title' => 'Tiada internet', 'nav' => 'none'])
@section('content')
{{-- Rangka tanpa data: disimpan oleh sw.js dan dipaparkan kepada sesiapa yang menggunakan peranti ini --}}
<div class="container-lg py-3" style="max-width:640px">
    <div class="g-hero mb-3">
        <h1 class="h4 mb-1" id="luar-talian-nama">Assalamualaikum!</h1>
        <div class="muted">📱 Tiada internet sekarang. Amalan yang ditanda di sini disimpan dalam telefon, kemudian dihantar apabila talian pulih.</div>
    </div>
    <div id="luar-talian"></div>
    <p class="g-principle mt-3">🤲 <strong>Amanah:</strong> tandakan hanya amalan yang benar-benar dilakukan. Allah Maha Melihat.</p>
</div>
@endsection
@push('scripts')<script src="{{ asset_v('assets/js/luar-talian.js') }}"></script>@endpush
