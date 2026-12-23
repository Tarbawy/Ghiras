{{-- Medan tugasan pemulihan. $r = rekod sedia ada (pilihan) --}}
@php $r = $r ?? []; @endphp
<div data-recovery-fields>
    <label class="form-label fw-semibold" for="rec-idea">Cadangan tugasan</label>
    <select class="form-select mb-2" id="rec-idea">
        <option value="">Pilih cadangan…</option>
        @foreach(\App\Services\Recovery::IDEAS as $group => $ideas)
            <optgroup label="{{ $group }}">@foreach($ideas as $idea)<option>{{ $idea }}</option>@endforeach</optgroup>
        @endforeach
    </select>
    <label class="form-label fw-semibold" for="rec-task">Tugasan untuk anak <span class="text-muted fw-normal">(boleh taip sendiri)</span></label>
    <textarea class="form-control mb-2" id="rec-task" name="task" rows="3" maxlength="255" placeholder="cth. Minta maaf kepada adik dan bantu adik mengemas mainan">{{ old('task', $r['task'] ?? '') }}</textarea>
    <label class="form-label fw-semibold" for="rec-guide">Pesanan kepada anak <span class="text-muted fw-normal">(pilihan)</span></label>
    <textarea class="form-control mb-2" id="rec-guide" name="guidance" rows="2" maxlength="500" placeholder="cth. Ayah sayang kamu. Ayah tahu kamu boleh membetulkannya.">{{ old('guidance', $r['guidance'] ?? '') }}</textarea>
    <label class="form-label fw-semibold" for="rec-due">Sebaiknya siap sebelum <span class="text-muted fw-normal">(pilihan, tiada denda jika terlewat)</span></label>
    <input type="date" class="form-control mb-3" id="rec-due" name="due_on" min="{{ today_str() }}" value="{{ old('due_on', $r['due_on'] ?? '') }}">
    <input type="hidden" name="needs_reflection" value="0">
    <div class="form-check form-switch mb-3">
        <input class="form-check-input" type="checkbox" role="switch" name="needs_reflection" value="1" id="rec-refl" @checked((int) old('needs_reflection', $r['needs_reflection'] ?? 1))>
        <label class="form-check-label" for="rec-refl"><span class="fw-semibold">Anak menjawab empat soalan renungan</span><br><span class="small text-muted">Matikan untuk anak kecil yang belum pandai menulis; bincangkan secara lisan.</span></label>
    </div>
</div>
@push('scripts')
<script>
document.querySelectorAll('[data-recovery-fields] select').forEach(function (s) {
    s.addEventListener('change', function () { if (s.value) s.closest('[data-recovery-fields]').querySelector('[name=task]').value = s.value; });
});
document.querySelectorAll('[data-task]').forEach(function (b) {
    b.addEventListener('click', function () { b.closest('form').querySelector('[name=task]').value = b.dataset.task; });
});
</script>
@endpush
