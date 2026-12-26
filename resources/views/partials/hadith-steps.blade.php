{{-- Kemajuan tiga peringkat. $t: tugasan hadith --}}
@php use App\Services\Hadiths; @endphp
<div class="g-stages">
    @foreach(array_slice($t['steps'], 0, count(Hadiths::LEARN)) as $s)
    @php $now = ($t['current']['id'] ?? 0) === $s['id']; @endphp
    <span class="{{ $s['status'] === 'done' ? 'is-done' : ($now ? 'is-now' : '') }}">{{ $s['status'] === 'done' ? '✅' : Hadiths::STAGES[$s['stage']][0] }} {{ Hadiths::STAGES[$s['stage']][1] }}</span>
    @endforeach
</div>
