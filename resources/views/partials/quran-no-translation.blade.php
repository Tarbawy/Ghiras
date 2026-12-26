{{-- Untuk ibu bapa: jelaskan sebab maksud ayat tidak kelihatan. --}}
@unless($translation)
<div class="small text-muted mt-2">Terjemahan Bahasa Melayu belum dimuat turun ke pelayan ini. @if(\App\Support\Ctx::isAdmin())<a href="{{ route('admin.maintenance') }}">Buka halaman Kemaskini untuk memuat turunnya</a>.@else Minta pentadbir memuat turunnya.@endif</div>
@endunless
