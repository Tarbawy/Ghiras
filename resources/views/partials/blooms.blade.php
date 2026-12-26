{{-- Bunga istiqamah: satu bagi setiap hari. Bunga terkini berada di hadapan dan yang tumbuh hari ini mekar dengan animasi. --}}
@foreach($dates as $date)
    @php [$x, $y] = $slots[$loop->index % count($slots)]; $new = $today && $loop->last; $hue = ['#fff', '#fff7c2', '#ffe1ef'][$loop->index % 3]; @endphp
    <g transform="translate({{ $x + $shift }} {{ $y }})">
        @if($stem)<path d="M0 0v12" stroke="#4d9a2a" stroke-width="2.4" stroke-linecap="round"/>@endif
        <g class="g-bloom {{ $new ? 'is-new' : '' }}"><path d="M0-7.6a3.9 3.9 0 0 1 3.6 5.4a3.9 3.9 0 1 1 .9 7a3.9 3.9 0 0 1-9 0a3.9 3.9 0 1 1 .9-7A3.9 3.9 0 0 1 0-7.6z" fill="{{ $hue }}" stroke="#b83280" stroke-opacity=".35" stroke-width=".7"/><circle r="2.6" fill="#f5a80b"/></g>
    </g>
@endforeach
