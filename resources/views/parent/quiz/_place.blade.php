@php use App\Services\QuizQuestions; @endphp
<div class="row g-2">
    <div class="col-sm-6 mb-2"><label class="form-label fw-semibold" for="qz-topic">Topik</label>
        <select class="form-select" id="qz-topic" name="topic">@foreach(QuizQuestions::topics() as $code => $name)<option value="{{ $code }}" @selected(old('topic', $topic) === $code)>{{ $name }}</option>@endforeach</select></div>
    <div class="col-sm-6 mb-2"><label class="form-label fw-semibold" for="qz-level">Umur</label>
        <select class="form-select" id="qz-level" name="level">@foreach(QuizQuestions::LEVELS as $n => $name)<option value="{{ $n }}" @selected((int) old('level', $level) === $n)>{{ $name }}</option>@endforeach</select></div>
</div>
