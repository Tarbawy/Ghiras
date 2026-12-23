@foreach(\App\Services\Recovery::QUESTIONS as $k => [$ico, $q])
    @if(!empty($reflection[$k]))
        <div class="mb-2"><div class="small text-muted">{{ $ico }} {{ $q }}</div><div class="g-pre" dir="auto">{{ $reflection[$k] }}</div></div>
    @endif
@endforeach
