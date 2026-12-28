<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Services\QuizBank;
use App\Services\QuizFiles;
use App\Services\QuizQuestions;
use App\Services\Together;
use App\Support\Ctx;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Bank soalan kuiz keluarga: tambah, sunting, buang, import, eksport dan semakan soalan sirah asal. */
class QuizController extends Controller
{
    public function index()
    {
        $fid = Ctx::familyId();
        $groups = [];
        foreach (QuizQuestions::all($fid) as $q) {
            $groups[$q['topic']][] = $q;
        }
        return view('parent.quiz.index', ['groups' => array_filter(array_replace(array_fill_keys(array_keys(QuizQuestions::topics()), []), $groups)), 'sirah' => QuizBank::sirah(), 'closed' => QuizBank::closedSirah($fid)]);
    }

    /** Buka, tutup atau buang soalan yang ditanda. */
    public function bulk(Request $request)
    {
        $d = $request->validate(['do' => 'required|in:open,close,delete', 'ids' => 'required|array', 'ids.*' => 'integer'], ['ids.required' => 'Tandakan sekurang-kurangnya satu soalan.']);
        $n = QuizQuestions::bulk(Ctx::familyId(), $d['ids'], $d['do']);
        return redirect()->route('parent.quiz')->with('success', "$n soalan " . ['open' => 'dibuka.', 'close' => 'ditutup.', 'delete' => 'dibuang.'][$d['do']]);
    }

    public function sirah(Request $request)
    {
        $d = $request->validate(['open' => 'nullable|array', 'open.*' => ['string', Rule::in(array_keys(QuizBank::sirah()))]]);
        Together::saveSirah(Ctx::familyId(), $d['open'] ?? []);
        return redirect()->route('parent.quiz')->with('success', 'Pilihan soalan sirah disimpan.');
    }

    // ================== Satu soalan ==================

    /** ?asal={kod}: mulakan daripada soalan sirah asal, yang akan diganti. */
    public function create(Request $request)
    {
        $code = (string) $request->query('asal');
        $s = QuizBank::sirah()[$code] ?? null;
        $q = $s ? ['topic' => 'sirah', 'level' => $s[0], 'question' => $s[1], 'answer' => $s[2], 'others' => $s[3]]
            : ['topic' => session('quiz_topic', 'umum'), 'level' => session('quiz_level', 0)];
        return view('parent.quiz.form', ['id' => null, 'q' => $q, 'from' => $s ? $code : null]);
    }

    public function edit(int $question)
    {
        return view('parent.quiz.form', ['id' => $question, 'q' => $this->question($question), 'from' => null]);
    }

    private function question(int $id): array
    {
        return QuizQuestions::find(Ctx::familyId(), $id) ?? abort(404);
    }

    public function store(Request $request)
    {
        return $this->save($request, null);
    }

    public function update(Request $request, int $question)
    {
        $this->question($question);
        return $this->save($request, $question);
    }

    private function save(Request $request, ?int $id)
    {
        $d = $request->validate($this->place() + [
            'question' => 'required|string|max:' . QuizQuestions::MAX_QUESTION, 'answer' => 'required|string|max:' . QuizQuestions::MAX_OPTION,
            'others' => 'required|array|max:' . QuizQuestions::MAX_OTHERS, 'others.*' => 'nullable|string|max:' . QuizQuestions::MAX_OPTION,
            'from' => ['nullable', Rule::in(array_keys(QuizBank::sirah()))],
        ], [], ['topic' => 'topik', 'level' => 'umur', 'question' => 'soalan', 'answer' => 'jawapan betul', 'others' => 'pilihan lain', 'others.*' => 'pilihan lain']);
        return $this->attempt(function () use ($request, $d, $id) {
            QuizQuestions::save(Ctx::familyId(), auth()->id(), $id, $d, $request->boolean('is_active'), $d['from'] ?? null);
            if ($request->input('next') === 'again') {
                return redirect()->route('parent.quiz.create')->with(['success' => 'Soalan disimpan. Tambah soalan seterusnya.', 'quiz_topic' => $d['topic'], 'quiz_level' => (int) $d['level']]);
            }
            return redirect()->route('parent.quiz')->with('success', 'Soalan disimpan.');
        });
    }

    private function place(): array
    {
        return ['topic' => ['required', Rule::in(array_keys(QuizQuestions::topics()))], 'level' => ['required', 'integer', Rule::in(array_keys(QuizQuestions::LEVELS))]];
    }

    private function attempt(Closure $fn)
    {
        try {
            return $fn();
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return back()->withInput()->with('danger', $e->getMessage());
        }
    }

    public function destroy(int $question)
    {
        $this->question($question);
        QuizQuestions::bulk(Ctx::familyId(), [$question], 'delete');
        return redirect()->route('parent.quiz')->with('success', 'Soalan dibuang.');
    }

    // ================== Import dan eksport ==================

    public function importForm()
    {
        return view('parent.quiz.import');
    }

    /** Baca fail atau teks dan tunjukkan hasilnya. Tiada apa-apa disimpan di sini. */
    public function preview(Request $request)
    {
        $d = $request->validate($this->place() + [
            'file' => 'nullable|required_without:text|file|max:2048|extensions:txt,gift,csv,tsv,xlsx', 'text' => 'nullable|required_without:file|string|max:200000',
        ], [
            'file.required_without' => 'Pilih fail atau tampal soalan dahulu.', 'text.required_without' => 'Pilih fail atau tampal soalan dahulu.',
            'file.extensions' => 'Fail mestilah .txt, .gift, .csv atau .xlsx.', 'file.max' => 'Fail terlalu besar (paling besar 2 MB).', 'file.uploaded' => 'Fail tidak dapat dimuat naik. Cuba lagi.',
        ], ['topic' => 'topik', 'level' => 'umur', 'file' => 'fail', 'text' => 'teks']);
        return $this->attempt(function () use ($request, $d) {
            $bytes = $request->hasFile('file') ? (string) $request->file('file')->get() : $d['text'];
            $r = QuizFiles::parse($bytes, ['topic' => $d['topic'], 'level' => (int) $d['level']]);
            $seen = QuizQuestions::existing(Ctx::familyId());
            foreach ($r['items'] as &$i) {
                $k = QuizQuestions::same($i['q']['question']);
                if (!$i['error']) {
                    $i['dup'] = isset($seen[$k]);
                    $seen[$k] = true;
                }
            }
            return view('parent.quiz.preview', $r);
        });
    }

    /** Simpan soalan yang ditanda pada pratonton; setiap satu disemak semula. */
    public function import(Request $request)
    {
        $d = $request->validate(['pick' => 'required|array|max:' . QuizFiles::MAX_ITEMS, 'pick.*' => 'required|json|max:4000'], ['pick.required' => 'Tiada soalan ditanda. Pilih fail sekali lagi dan tandakan soalan yang mahu disimpan.']);
        try {
            $n = QuizQuestions::import(Ctx::familyId(), auth()->id(), array_map(fn ($j) => json_decode($j, true), $d['pick']));
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return redirect()->route('parent.quiz.import')->with('danger', $e->getMessage());
        }
        return redirect()->route('parent.quiz')->with($n ? 'success' : 'danger', $n ? "$n soalan diimport." : 'Tiada soalan baharu untuk disimpan.');
    }

    public function sample(string $format)
    {
        return $this->file(QuizFiles::SAMPLES, $format, 'contoh');
    }

    public function export(Request $request)
    {
        $d = $request->validate(['format' => ['required', Rule::in(array_keys(QuizFiles::FORMATS))], 'topic' => ['nullable', Rule::in(array_keys(QuizQuestions::topics()))]]);
        $fid = Ctx::familyId();
        $list = QuizQuestions::all($fid);
        if ($request->boolean('sirah')) {
            foreach (array_diff_key(QuizBank::sirah(), array_flip(QuizBank::closedSirah($fid))) as [$level, $question, $answer, $others]) {
                $list[] = ['topic' => 'sirah'] + compact('level', 'question', 'answer', 'others');
            }
        }
        $list = array_values(array_filter($list, fn ($q) => empty($d['topic']) || $q['topic'] === $d['topic']));
        if (!$list) {
            return redirect()->route('parent.quiz')->with('danger', 'Tiada soalan untuk dieksport dalam pilihan ini.');
        }
        return $this->file($list, $d['format'], $d['topic'] ?? 'semua');
    }

    private function file(array $questions, string $format, string $label)
    {
        [$bin, $mime, $ext] = QuizFiles::export($questions, $format);
        return response($bin, 200, ['Content-Type' => $mime, 'Content-Disposition' => "attachment; filename=\"ghiras-kuiz-$label-$format.$ext\"", 'Content-Length' => strlen($bin)]);
    }
}
