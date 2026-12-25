{{-- Lencana seorang anak untuk ibu bapa. $badges, $childId --}}
@if($badges)
<div class="g-badges">
    @foreach($badges as $b)
        <a href="{{ route('parent.badges.show', [$childId, $b['code']]) }}">@include('partials.badge', ['b' => $b])</a>
    @endforeach
</div>
@else
<div class="small text-muted">Belum ada lencana. Apabila anda melihat sifat yang baik, abadikan dengan lencana dan ceritanya.</div>
@endif
