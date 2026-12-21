<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Services\FamilyService;
use App\Services\Progress;
use App\Services\Settings;
use App\Services\Tracker;
use App\Support\Ctx;
use App\Support\Sql;
use Illuminate\Http\Request;
use RuntimeException;

class PointsController extends Controller
{
    /** Pratetap bonus (cadangan) — ibu bapa boleh menaip sebab sendiri. */
    public const BONUS_PRESETS = [
        ['🌟', 'Membantu tanpa disuruh', 15],
        ['💎', 'Mengakui kesalahan dengan jujur', 10],
        ['🎯', 'Menyelesaikan misi khas keluarga', 50],
        ['🤗', 'Berbuat baik kepada adik-beradik', 10],
        ['📣', 'Menunjukkan adab yang baik', 10],
    ];

    public const DEDUCTION_PRESETS = [
        ['📱', 'Melebihi waktu penggunaan telefon', 5],
        ['📋', 'Mengabaikan tugasan yang dipersetujui', 5],
        ['🗣️', 'Bercakap kasar', 10],
        ['⚔️', 'Bergaduh dengan adik-beradik', 10],
    ];

    public function index()
    {
        $fid = Ctx::familyId();
        $children = array_values(array_filter(FamilyService::children($fid), fn ($c) => $c['is_active']));
        foreach ($children as &$c) {
            $c += Progress::totals((int) $c['id']);
        }
        unset($c);
        $recent = Sql::all(
            "SELECT t.*, u.name AS child, u.avatar,
                    (SELECT 1 FROM point_transactions r WHERE r.ref_key = CONCAT('restore:', t.id) LIMIT 1) AS restored
             FROM point_transactions t JOIN users u ON u.id = t.child_id
             WHERE t.family_id = ? AND t.source IN ('spontaneous','deduction','restore')
             ORDER BY t.id DESC LIMIT 20",
            [$fid]
        );
        return view('parent.points', [
            'children' => $children,
            'recent' => $recent,
            'deductions' => Settings::int($fid, 'deductions_enabled') === 1,
            'bonusPresets' => self::BONUS_PRESETS,
            'deductionPresets' => self::DEDUCTION_PRESETS,
        ]);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'children' => 'required|array|min:1', 'children.*' => 'integer',
            'points' => 'required|integer|min:1|max:1000',
            'reason' => 'required|string|min:2|max:190',
            'type' => 'required|in:bonus,deduction',
        ], ['children.required' => 'Sila pilih sekurang-kurangnya seorang anak.'], ['points' => 'mata', 'reason' => 'sebab']);
        $fid = Ctx::familyId();
        $n = 0;
        try {
            foreach ($d['children'] as $cid) {
                if (FamilyService::child($fid, (int) $cid)) {
                    Tracker::spontaneous($fid, auth()->id(), (int) $cid, (int) $d['points'], $d['reason'], $d['type'] === 'deduction');
                    $n++;
                }
            }
        } catch (RuntimeException $e) {
            return back()->withInput()->with('danger', $e->getMessage());
        }
        $msg = $d['type'] === 'bonus'
            ? "+{$d['points']} XP & GP diberikan kepada $n anak. Barakallahu fikum!"
            : "Potongan {$d['points']} GP direkodkan untuk $n anak. Beri peluang untuk pemulihan.";
        return redirect()->route('parent.points')->with('success', $msg);
    }

    public function restore(int $tx)
    {
        try {
            Tracker::restore(Ctx::familyId(), auth()->id(), $tx);
        } catch (RuntimeException $e) {
            return back()->with('danger', $e->getMessage());
        }
        return back()->with('success', 'Mata telah dipulihkan. Alhamdulillah, anak telah membetulkan kesilapan.');
    }
}
