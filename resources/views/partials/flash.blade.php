@foreach(['success', 'danger', 'warning', 'info'] as $t)
    @if(session($t))
        <div class="alert alert-{{ $t }} alert-dismissible fade show {{ ($nav ?? '') === 'none' ? 'm-3' : '' }}" role="alert" data-autohide>
            {{ session($t) }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
@endforeach
@if($errors->any())
    <div class="alert alert-danger {{ ($nav ?? '') === 'none' ? 'mb-3' : '' }}" role="alert">
        <ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif
