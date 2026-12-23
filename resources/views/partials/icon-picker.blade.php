{{-- Senarai ikon mengikut kategori; tekan untuk mengisi kotak ikon ($target = pemilih CSS input). --}}
<details class="g-icon-picker mb-3" data-icon-picker="{{ $target }}">
    <summary class="small fw-semibold text-emerald" style="cursor:pointer"><i class="bi bi-grid-3x3-gap"></i> Pilih ikon mengikut kategori</summary>
    <div class="mt-2">
        @foreach(icon_categories() as $cat => $icons)
            <div class="small text-muted fw-semibold mt-2 mb-1">{{ $cat }}</div>
            <div class="d-flex flex-wrap gap-1">
                @foreach($icons as $i)
                    <button type="button" class="g-icon-choice" data-icon="{{ $i }}" aria-label="Ikon {{ $i }}">{{ $i }}</button>
                @endforeach
            </div>
        @endforeach
        <div class="small text-muted mt-2">Atau taip sebarang emoji terus dalam kotak Ikon.</div>
    </div>
</details>
