<?php

namespace App\Http\Controllers;

use App\Services\Boarding;
use App\Services\FamilyService;
use App\Services\Muhasabah;
use App\Services\OmrSheet;
use App\Support\Ctx;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Borang asrama: imbas, semak dan simpan. Digunakan oleh ibu bapa (semua anak) dan anak (borangnya sendiri). */
class BoardingController extends Controller
{
    private function childId(): ?int
    {
        return Ctx::isParent() ? null : Ctx::actorId();
    }

    private function url(string $name, mixed $params = []): string
    {
        return route((Ctx::isParent() ? 'parent.' : 'child.') . $name, $params);
    }

    /** Halaman anak: borang yang boleh diisi sekarang. */
    public function index()
    {
        $c = FamilyService::child(Ctx::familyId(), Ctx::actorId());
        abort_unless($c, 403);
        return view('child.boarding', ['c' => $c, 'period' => Boarding::current((int) $c['id']), 'sheets' => array_reverse(Boarding::openSheets(Ctx::familyId(), (int) $c['id']))]);
    }

    public function scan()
    {
        return view('boarding.scan', ['isParent' => Ctx::isParent()]);
    }

    /** Kedudukan bulatan bagi kod QR yang diimbas. Kod milik keluarga atau anak lain dilayan seperti tidak wujud. */
    public function lookup(string $code)
    {
        $s = Boarding::findSheet(Ctx::familyId(), 'code', $code, $this->childId());
        if (!$s) {
            return response()->json(['ok' => false, 'error' => Ctx::isParent() ? 'Borang ini tidak dijumpai dalam keluarga anda.' : 'Borang ini bukan borang kamu, atau tempoh mengisinya sudah tamat. Minta bantuan ayah atau ibu.'], 404);
        }
        return response()->json(['ok' => true, 'id' => (int) $s['id'], 'child' => $s['child'], 'label' => $s['label'], 'saved' => (bool) $s['saved_at'],
            'url' => rel_route((Ctx::isParent() ? 'parent' : 'child') . '.boarding.sheet', ['sheet' => $s['id'], 'imbas' => 1]), 'layout' => OmrSheet::reader($s['layout'])]);
    }

    private function find(int $sheet): array
    {
        $s = Boarding::findSheet(Ctx::familyId(), 'id', $sheet, $this->childId());
        abort_unless($s && $s['days'][0] <= today_str(), 404);
        return $s;
    }

    public function sheet(int $sheet)
    {
        $s = $this->find($sheet);
        $isParent = Ctx::isParent();
        $until = min(end($s['days']), today_str());
        return view('boarding.sheet', ['s' => $s, 'cells' => Boarding::cells($s, $isParent), 'isParent' => $isParent, 'until' => $until,
            'back' => $isParent ? route('parent.boarding.show', $s['period_id']) : route('child.boarding'),
            'reflect' => !$isParent && !Ctx::viewing() && !Muhasabah::on((int) $s['child_id'], $until)]);
    }

    public function save(Request $request, int $sheet)
    {
        $s = $this->find($sheet);
        $isParent = Ctx::isParent();
        $d = $request->validate([
            'cells' => 'nullable|array', 'cells.*' => 'array', 'cells.*.*' => 'nullable|integer|min:0|max:9999',
            'stars' => 'nullable|array', 'stars.*' => 'integer|between:0,6', 'excused' => 'nullable|array', 'excused.*' => 'integer|between:0,6',
            'method' => ['nullable', Rule::in(['scan', 'manual'])],
            'grateful' => 'nullable|string|max:500', 'improve' => 'nullable|string|max:500', 'resolve' => 'nullable|string|max:500', 'share' => 'nullable|in:0,1',
        ], [], array_map(fn ($q) => 'jawapan', Muhasabah::QUESTIONS));
        $write = !$isParent && array_filter(array_intersect_key($d, Muhasabah::QUESTIONS), fn ($v) => trim((string) $v) !== '');
        if ($write && !isset($d['share'])) {
            return back()->withInput()->with('danger', 'Pilih siapa yang boleh membaca muhasabah kamu.');
        }
        try {
            $r = Boarding::save($s, Ctx::actorId(), $isParent, $d['cells'] ?? [], array_map('intval', $d['stars'] ?? []),
                $isParent ? array_map('intval', $d['excused'] ?? []) : null, $d['method'] ?? 'manual');
            $until = min(end($s['days']), today_str());
            if ($write && !Muhasabah::on((int) $s['child_id'], $until)) {
                Muhasabah::save(Ctx::familyId(), (int) $s['child_id'], $until, $d, $d['share'] === '1');
            }
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return back()->withInput()->with('danger', $e->getMessage());
        }
        $msg = ($isParent ? "Rekod {$s['child']} bagi {$s['label']} disimpan." : 'Alhamdulillah, rekod minggu ' . $s['label'] . ' disimpan!')
            . ($r['changed'] ? '' : ' Tiada perubahan: borang ini sudah direkod sebelum ini.')
            . (!$isParent && $r['pending'] ? ' Sebahagian menunggu pengesahan ayah atau ibu. ⏳' : '');
        // Kembali ke halaman imbas: borang lain yang telah dibaca mungkin masih menunggu semakan
        $to = ($d['method'] ?? '') === 'scan' ? $this->url('boarding.scan') : ($isParent ? route('parent.boarding.show', $s['period_id']) : route('child.boarding'));
        return redirect()->to($to)->with('success', $msg)->with('sheet_saved', (int) $s['id']);
    }
}
