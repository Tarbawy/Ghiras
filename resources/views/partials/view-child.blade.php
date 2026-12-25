{{-- Butang ibu bapa untuk membuka paparan anak tanpa PIN (lihat sahaja). $id; pilihan: $name --}}
<form method="post" action="{{ route('parent.children.view', $id) }}" class="d-grid mt-2 {{ isset($name) ? 'mb-3' : '' }}">
    @csrf
    <button class="btn btn-outline-primary btn-sm"><i class="bi bi-eye"></i> Lihat paparan {{ $name ?? 'anak' }}</button>
</form>
