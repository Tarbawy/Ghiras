{{-- Hidupkan atau matikan notifikasi pada peranti ini. $kids: paparan anak. Keadaan ditentukan oleh notifikasi.js --}}
<div class="g-card" id="notifikasi" data-push data-url="{{ rel_route('push') }}">
    <div class="g-card-title">🔔 Notifikasi pada telefon ini</div>
    <p class="small text-muted">{{ $kids
        ? 'Dapatkan notis apabila ada pesanan, tugasan baharu atau amalan yang belum ditanda, walaupun Ghiras ditutup.'
        : 'Dapatkan notis apabila anak menghantar bacaan, tugasan atau permohonan, walaupun Ghiras ditutup. Hidupkan pada setiap telefon yang anda gunakan.' }}</p>
    <div class="small mb-2" data-push-state role="status">Menyemak…</div>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-primary" data-push-on hidden><i class="bi bi-bell"></i> Hidupkan notifikasi</button>
        <button type="button" class="btn btn-outline-primary" data-push-test hidden>Hantar notis percubaan</button>
        <button type="button" class="btn btn-outline-secondary" data-push-off hidden>Matikan</button>
    </div>
</div>
