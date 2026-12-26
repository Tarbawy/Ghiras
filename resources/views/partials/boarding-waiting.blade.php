{{-- Anak yang di asrama atau baru pulang. $boarding: [[anak, Boarding::notice()]] --}}
@foreach($boarding as [$k, $n])
<a href="{{ route('parent.boarding') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body mb-3">
    <span style="font-size:2rem">🏫</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">{{ $n['waiting'] ? $k['name'] . ': ' . $n['waiting'] . ' borang asrama belum diisi' : $k['name'] . ' di asrama' }}</span>
    <span class="small text-muted">{{ $n['waiting'] ? 'Imbas kertasnya apabila anak pulang' : 'Sehingga ' . tarikh($n['period']['ends_on'], false) }}</span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endforeach
