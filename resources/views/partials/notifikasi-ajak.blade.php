{{-- Ajakan menghidupkan notifikasi; dipaparkan oleh notifikasi.js hanya jika peranti menyokongnya dan belum dijawab --}}
<div class="g-card align-items-center gap-3 mb-3" data-push-ask data-url="{{ rel_route('push') }}" style="display:none">
    <span style="font-size:2rem">🔔</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">Hidupkan notifikasi?</span><span class="small text-muted">{{ $kids ? 'Supaya kamu tahu apabila ada pesanan atau tugasan baharu' : 'Supaya anda tahu apabila anak menghantar sesuatu untuk disemak' }}</span></span>
    <span class="d-flex flex-column gap-1"><button type="button" class="btn btn-sm btn-primary" data-push-on>Hidupkan</button><button type="button" class="btn btn-sm btn-link text-muted p-0" data-push-later>Nanti</button></span>
</div>
