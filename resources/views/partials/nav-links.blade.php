@php
    $links = match($nav) {
        'parent' => [
            ['parent.home', 'house-heart', 'Utama', ['parent.home', 'parent.garden', 'parent.reports', 'parent.messages', 'parent.play*'], false, 'house-heart-fill'],
            ['parent.children', 'people', 'Anak', ['parent.children*', 'parent.reports.show', 'parent.boarding*'], false, 'people-fill'],
            ['parent.points', 'plus-lg', 'Markah', ['parent.points*', 'parent.recovery*'], true, 'plus-lg'],
            ['parent.approvals', 'patch-check', 'Sahkan', ['parent.approvals*', 'parent.quran*', 'parent.hadith*'], false, 'patch-check-fill'],
            ['parent.activities', 'list-check', 'Amalan', 'parent.activities*', false, 'list-check'],
        ],
        'child' => [
            ['child.home', 'house-heart', 'Utama', ['child.home', 'child.feelings', 'child.reflections', 'child.recovery*', 'child.together*'], false, 'house-heart-fill'],
            ['child.activities', 'check2-square', 'Amalan', ['child.activities', 'child.entry', 'child.quran*', 'child.hadith*'], false, 'check-square-fill'],
            ['child.journal', 'journal-bookmark', 'Jurnal', 'child.journal', false, 'journal-bookmark-fill'],
            ['child.garden', 'tree', 'Kebun', 'child.garden*', false, 'tree-fill'],
            ['child.me', 'person', 'Saya', ['child.me', 'child.about', 'child.growth', 'child.baligh', 'child.rewards', 'child.shop', 'child.games*', 'child.badges', 'child.missions', 'child.progress', 'child.messages', 'child.boarding*'], false, 'person-fill'],
        ],
        'admin' => [
            ['admin.home', 'grid', 'Keluarga', 'admin.home', false, 'grid-fill'],
            ['admin.templates', 'collection', 'Templat', 'admin.templates', false, 'collection-fill'],
            ['admin.maintenance', 'arrow-repeat', 'Kemaskini', 'admin.maintenance', false, 'arrow-repeat'],
        ],
        default => [],
    };
@endphp
@foreach($links as $l)
    @php $active = request()->routeIs(...(array) $l[3]); $fab = !$desktop && ($l[4] ?? false); @endphp
    <a href="{{ route($l[0]) }}" class="{{ $active ? 'active' : '' }} {{ $fab ? 'g-fab' : '' }}">
        @if($desktop)
            <i class="bi bi-{{ $l[1] }} me-1"></i>{{ $l[2] }}
            @if($l[0] === 'parent.approvals' && $pendingCount)<span class="badge rounded-pill text-bg-danger ms-1">{{ $pendingCount }}</span>@endif
        @else
            <span class="ico"><i class="bi bi-{{ $active && !$fab ? $l[5] : $l[1] }}"></i></span>{{ $l[2] }}
            @if($l[0] === 'parent.approvals' && $pendingCount)<span class="badge rounded-pill text-bg-danger">{{ $pendingCount }}</span>@endif
        @endif
    </a>
@endforeach
