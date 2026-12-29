<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Services\Boarding;
use App\Services\FamilyService;
use App\Services\Feelings;
use App\Services\Garden;
use App\Services\Hadiths;
use App\Services\Missions;
use App\Services\Muhasabah;
use App\Services\Progress;
use App\Services\QuranTasks;
use App\Services\Recovery;
use App\Services\Rewards;
use App\Services\Shop;
use App\Services\Together;
use App\Services\Tracker;
use App\Support\Ctx;
use App\Support\Sql;

class DashboardController extends Controller
{
    public function index()
    {
        $fid = Ctx::familyId();
        $children = array_filter(FamilyService::children($fid), fn ($c) => $c['is_active']);
        $cards = array_map(fn ($c) => Progress::card($c, $fid), $children);
        $pending = Sql::all(
            "SELECT l.id, l.log_date, l.quantity, l.requested_status, l.note, l.details, l.photo_path, a.name AS activity, a.icon, a.unit_label, a.per_unit,
                    u.name AS child, u.avatar
             FROM activity_logs l JOIN activities a ON a.id = l.activity_id JOIN users u ON u.id = l.child_id
             WHERE l.family_id = ? AND l.status = 'pending' ORDER BY l.log_date DESC, l.id DESC LIMIT 5",
            [$fid]
        );
        QuranTasks::purge($fid);
        Hadiths::purge($fid);
        $missions = Missions::board($fid);
        return view('parent.dashboard', [
            'missionsWaiting' => count($missions['waiting']),
            // Misi yang belum cukup dan tamat hari ini atau esok
            'missionsEnding' => array_filter($missions['running'], fn ($u) => $u['days_left'] <= 1),
            'cards' => $cards,
            'boarding' => array_filter(array_map(fn ($c) => [$c, Boarding::notice($fid, (int) $c['id'])], array_values($children)), fn ($x) => $x[1]),
            'pendingCount' => Tracker::pendingCount($fid),
            'pending' => $pending,
            'recoveryWaiting' => Recovery::waitingCount($fid),
            'waitingTalk' => Feelings::waitingForTalk($fid),
            'reflectionsWaiting' => Muhasabah::waiting($fid),
            'rewardsWaiting' => count(Rewards::board($fid)['waiting']),
            'quranWaiting' => QuranTasks::waitingCount($fid),
            'hadithWaiting' => Hadiths::waitingCount($fid),
            'shopWaiting' => Shop::waiting($fid),
            'invite' => Together::invitation($fid, (int) auth()->id()),
            'family' => Ctx::family(),
        ]);
    }

    /** Kebun keluarga dan kebun setiap anak. */
    public function garden()
    {
        $fid = Ctx::familyId();
        $garden = Garden::family($fid);
        return view('parent.garden', ['garden' => $garden,
            'gardens' => array_map(fn ($c) => ['child' => $c] + Garden::forChild($fid, (int) $c['id']), $garden['children'])]);
    }
}
