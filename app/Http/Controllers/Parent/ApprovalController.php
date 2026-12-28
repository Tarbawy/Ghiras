<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Services\Hadiths;
use App\Services\Notices;
use App\Services\QuranTasks;
use App\Services\Recovery;
use App\Services\Shop;
use App\Services\Tracker;
use App\Support\Ctx;
use App\Support\Sql;
use Illuminate\Http\Request;
use RuntimeException;

class ApprovalController extends Controller
{
    public function index()
    {
        $items = Sql::all(
            "SELECT l.*, a.name AS activity, a.icon, a.unit_label, a.per_unit, a.points, u.name AS child, u.avatar
             FROM activity_logs l JOIN activities a ON a.id = l.activity_id JOIN users u ON u.id = l.child_id
             WHERE l.family_id = ? AND l.status = 'pending' ORDER BY l.log_date DESC, u.name, l.id",
            [Ctx::familyId()]
        );
        return view('parent.approvals', ['items' => $items, 'recoveryWaiting' => Recovery::waitingCount(Ctx::familyId()),
            'shopWaiting' => Shop::waiting(Ctx::familyId()), 'quranWaiting' => QuranTasks::waitingCount(Ctx::familyId()), 'hadithWaiting' => Hadiths::waitingCount(Ctx::familyId())]);
    }

    public function decide(Request $request)
    {
        $d = $request->validate([
            'ids' => 'required|array|min:1', 'ids.*' => 'integer',
            'action' => 'required|in:approve,reject',
            'comment' => 'nullable|string|max:255',
            'next' => 'nullable|integer',
        ], ['ids.required' => 'Sila pilih sekurang-kurangnya satu rekod.']);
        $n = 0;
        $errors = [];
        foreach ($d['ids'] as $id) {
            try {
                Tracker::decide(Ctx::familyId(), auth()->id(), (int) $id, $d['action'] === 'approve', $d['comment'] ?? null);
                $n++;
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }
        if ($n && $d['action'] === 'reject') {
            $marks = implode(',', array_fill(0, count($d['ids']), '?'));
            Notices::children(Ctx::familyId(), array_column(Sql::all("SELECT DISTINCT child_id FROM activity_logs WHERE family_id = ? AND status = 'rejected' AND id IN ($marks)",
                [Ctx::familyId(), ...array_values($d['ids'])]), 'child_id'), 'again');
        }
        $msg = $d['action'] === 'approve' ? "$n amalan disahkan. Alhamdulillah!" : "$n amalan dikembalikan kepada anak untuk diperbaiki.";
        if ($request->expectsJson()) {
            return response()->json(['ok' => $n > 0, 'message' => $msg, 'pending' => Tracker::pendingCount(Ctx::familyId())]);
        }
        $back = back()->with($n ? 'success' : 'danger', $n ? $msg : ($errors[0] ?? 'Tiada perubahan.'));
        // Selepas satu item disahkan, kembali ke item berikutnya dan bukan ke atas senarai
        return empty($d['next']) ? $back : $back->withFragment('amalan-' . (int) $d['next']);
    }
}
