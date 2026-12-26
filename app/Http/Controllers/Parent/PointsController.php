<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Services\FamilyService;
use App\Services\Notices;
use App\Services\Progress;
use App\Services\Recovery;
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

    /** [ikon, sebab, mata, tugasan pemulihan yang dicadangkan] */
    public const DEDUCTION_PRESETS = [
        ['📱', 'Melebihi waktu penggunaan telefon', 5, 'Buat jadual penggunaan telefon bersama ayah atau ibu'],
        ['📋', 'Mengabaikan tugasan yang dipersetujui', 5, 'Siapkan tugasan yang tertinggal'],
        ['🗣️', 'Bercakap kasar', 10, 'Senaraikan tiga ayat yang baik untuk menggantikan kata-kata kasar, dan amalkan hari ini'],
        ['⚔️', 'Bergaduh dengan adik-beradik', 10, 'Lakukan satu kebaikan untuk adik-beradik yang terkesan'],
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
            "SELECT t.*, u.name AS child, u.avatar, r.status AS recovery,
                    (SELECT 1 FROM point_transactions b WHERE b.ref_key = CONCAT('restore:', t.id) LIMIT 1) AS restored,
                    EXISTS (SELECT 1 FROM point_transactions b WHERE b.child_id = t.child_id AND b.ref_key = CONCAT('cancel:', t.id)) AS cancelled
             FROM point_transactions t JOIN users u ON u.id = t.child_id
             LEFT JOIN recoveries r ON r.transaction_id = t.id
             WHERE t.family_id = ? AND t.source IN ('spontaneous','deduction','restore')
             ORDER BY t.id DESC LIMIT 50",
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
        ] + ($request->input('type') === 'deduction' ? RecoveryController::taskRules(false) : []), ['children.required' => 'Sila pilih sekurang-kurangnya seorang anak.'], ['points' => 'mata', 'reason' => 'sebab'] + RecoveryController::LABELS);
        $fid = Ctx::familyId();
        $deduct = $d['type'] === 'deduction';
        $task = $deduct && trim((string) ($d['task'] ?? '')) !== '';
        try {
            $n = Sql::transaction(function () use ($d, $fid, $deduct, $task) {
                $n = 0;
                foreach (array_unique($d['children']) as $cid) {
                    if (FamilyService::child($fid, (int) $cid)) {
                        $tx = Tracker::spontaneous($fid, auth()->id(), (int) $cid, (int) $d['points'], $d['reason'], $deduct);
                        if ($task) {
                            Recovery::assign($fid, auth()->id(), $tx, $d);
                        }
                        $n++;
                    }
                }
                return $n;
            });
        } catch (RuntimeException $e) {
            return back()->withInput()->with('danger', $e->getMessage());
        }
        if ($task) {
            Notices::children($fid, $d['children'], 'task');
        }
        $msg = $d['type'] === 'bonus'
            ? "+{$d['points']} XP & GP diberikan kepada $n anak. Barakallahu fikum!"
            : "Potongan {$d['points']} GP direkodkan untuk $n anak. " . ($task ? 'Tugasan pemulihan telah diberikan.' : 'Beri tugasan supaya anak boleh memulihkannya.');
        return redirect()->route($deduct && !$task ? 'parent.recovery' : 'parent.points')->with('success', $msg);
    }

    /** Batalkan penghargaan yang tersilap diberi. */
    public function cancel(int $tx)
    {
        abort_unless(Sql::value("SELECT id FROM point_transactions WHERE id = ? AND family_id = ? AND source = 'spontaneous'", [$tx, Ctx::familyId()]), 404);
        try {
            $t = Tracker::cancelBonus(Ctx::familyId(), auth()->id(), $tx);
        } catch (RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return back()->with('danger', $e->getMessage());
        }
        return redirect()->route('parent.points')->with('success', "Markah \u{201C}{$t['reason']}\u{201D} dibatalkan. {$t['gp']} XP & GP ditarik balik.");
    }
}
