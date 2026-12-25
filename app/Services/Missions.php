<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Audit;
use App\Support\Hijri;
use App\Support\Sql as DB;
use RuntimeException;

/**
 * Misi khas: cabaran bertempoh dengan satu atau beberapa tugasan.
 *
 * Prinsip:
 *  - Tugasan yang dipautkan kepada amalan dikira terus daripada rekod amalan, jadi anak tidak merekod dua kali.
 *  - Tugasan khas ditanda sendiri oleh anak secara amanah. Ibu bapa mengesahkan sekali sahaja, apabila misi cukup.
 *  - Hari uzur tidak menggagalkan misi: ia mengurangkan bilangan hari yang diperlukan dan tidak memutuskan rantaian.
 *  - Kemajuan dikira setiap kali dipaparkan; hanya pengesahan (mission_awards) dan bonusnya disimpan.
 *  - Misi yang tidak cukup tidak ditolak apa-apa mata, dan anak hanya melihat usahanya sendiri.
 */
final class Missions
{
    public const MEASURES = [
        'daily' => 'Setiap hari sepanjang misi',
        'days' => 'Beberapa hari sahaja',
        'streak' => 'Hari berturut-turut',
        'total' => 'Jumlah tertentu',
        'once' => 'Sekali siap',
    ];

    public const MAX_TASKS = 8;
    public const MAX_DAYS = 120;

    /** Misi yang tamat lebih lama daripada ini tidak lagi dipaparkan (kecuali yang telah disahkan). */
    private const HISTORY_DAYS = 120;

    /** Sekurang-kurangnya sekian hari misi mesti berada dalam bulan Ramadan untuk lencana Wira Ramadan. */
    private const RAMADAN_DAYS = 20;

    /** Contoh misi: tugasan = [nama amalan untuk dipautkan | null, nama, ikon, ukuran, sasaran, unit]. */
    private const IDEAS = [
        'ramadan' => ['🌙', 'Misi Ramadan', 'individual', 0, 'Ubah sasaran mengikut umur dan kemampuan anak.', [
            [null, 'Berpuasa', '🌙', 'daily', null, null],
            [null, 'Solat Tarawih', '🕌', 'days', 15, null],
            ['Membaca al-Quran', 'Membaca al-Quran', '📖', 'days', 20, null],
            [null, 'Membantu menyediakan juadah berbuka', '🍽️', 'days', 10, null],
        ]],
        'syawal' => ['✨', 'Puasa Enam Syawal', 'individual', 0, null, [[null, 'Puasa sunat Syawal', '✨', 'days', 6, null]]],
        'subuh' => ['🌅', 'Subuh Berjemaah 7 Hari', 'individual', 14, null, [[null, 'Solat Subuh berjemaah', '🌅', 'streak', 7, null]]],
        'mulk' => ['🧠', 'Hafazan Surah al-Mulk', 'individual', 30, null, [[null, 'Menghafaz Surah al-Mulk', '🧠', 'total', 30, 'ayat']]],
        'buku' => ['📚', 'Sebuah Buku Seminggu', 'individual', 7, null, [[null, 'Habiskan sebuah buku dan ceritakan isinya', '📚', 'once', null, null]]],
        'telefon' => ['📵', 'Telefon Sejam Sehari', 'individual', 7, null, [[null, 'Guna telefon tidak lebih sejam', '📵', 'daily', null, null]]],
        'masak' => ['🍳', 'Belajar Memasak', 'individual', 14, null, [[null, 'Masak satu hidangan baharu untuk keluarga', '🍳', 'once', null, null]]],
        'khatam' => ['👨‍👩‍👧‍👦', 'Keluarga al-Quran', 'group', 30, 'Setiap halaman yang dibaca menyumbang kepada jumlah keluarga.', [
            ['Membaca al-Quran', 'Membaca al-Quran', '📖', 'total', 300, 'halaman'],
        ]],
    ];

    // ================== Contoh dan tarikh Hijrah ==================

    /** Tarikh Ramadan semasa atau akan datang mengikut kalendar Umm al-Qura: [mula, tamat]. */
    public static function ramadan(): array
    {
        return self::hijriSpan(9, 1);
    }

    /** Dari hari ke-$day bulan Hijrah $month hingga akhir bulan itu, bagi tahun yang belum berlalu. */
    private static function hijriSpan(int $month, int $day): array
    {
        [$y] = Hijri::from(today_str());
        for (; ; $y++) {
            $end = date('Y-m-d', strtotime(Hijri::toGregorian($y, $month + 1, 1) . ' -1 day'));
            if ($end >= today_str()) {
                return [Hijri::toGregorian($y, $month, $day), $end];
            }
        }
    }

    /** Contoh misi untuk borang, dengan tarikh dan amalan keluarga ini. */
    public static function ideas(int $familyId): array
    {
        $acts = array_column(self::activities($familyId), null, 'name');
        $out = [];
        foreach (self::IDEAS as $key => [$icon, $title, $scope, $days, $hint, $tasks]) {
            [$start, $end] = match ($key) {
                'ramadan' => self::ramadan(),
                'syawal' => self::hijriSpan(10, 2),
                default => [today_str(), date('Y-m-d', strtotime('+' . ($days - 1) . ' days'))],
            };
            $out[$key] = ['icon' => $icon, 'title' => $title, 'scope' => $scope, 'starts_on' => $start, 'ends_on' => $end, 'hint' => $hint,
                'hijri' => $days === 0, 'is_ramadan' => $key === 'ramadan' ? 1 : 0, 'bonus' => 50, 'note' => null, 'members' => [],
                'tasks' => array_map(fn ($t) => ['activity_id' => $acts[$t[0]]['id'] ?? null, 'name' => $t[1], 'icon' => $t[2],
                    'measure' => $t[3], 'target' => $t[4], 'unit' => $t[5]], $tasks)];
        }
        return $out;
    }

    /** Amalan aktif keluarga yang boleh dipautkan. */
    public static function activities(int $familyId): array
    {
        return DB::all('SELECT a.id, a.name, a.icon, a.unit_label, a.per_unit FROM activities a JOIN domains d ON d.id = a.domain_id
                        WHERE a.family_id = ? AND a.is_active = 1 ORDER BY d.sort_order, a.sort_order, a.id', [$familyId]);
    }

    private static function inRamadan(string $from, string $to): bool
    {
        $n = 0;
        for ($d = $from; $d <= $to; $d = self::next($d)) {
            $n += Hijri::from($d)[1] === 9 ? 1 : 0;
        }
        return $n >= self::RAMADAN_DAYS;
    }

    private static function next(string $date): string
    {
        return date('Y-m-d', strtotime($date . ' +1 day'));
    }

    // ================== Kemajuan ==================

    public static function find(int $familyId, int $id): ?array
    {
        $m = DB::one('SELECT * FROM missions WHERE id = ? AND family_id = ?', [$id, $familyId]);
        return $m ? self::withParts([$m])[0] : null;
    }

    /** Tambah 'tasks' (mengikut id) dan 'members' (mengikut id anak). */
    private static function withParts(array $missions): array
    {
        if (!$missions) {
            return [];
        }
        $in = implode(',', array_map(fn ($m) => (int) $m['id'], $missions));
        $tasks = $members = [];
        foreach (DB::all("SELECT t.*, COALESCE(a.name, t.name) AS name, COALESCE(a.icon, t.icon) AS icon, a.kind, a.per_unit
                          FROM mission_tasks t LEFT JOIN activities a ON a.id = t.activity_id
                          WHERE t.mission_id IN ($in) ORDER BY t.sort_order, t.id") as $t) {
            $tasks[$t['mission_id']][(int) $t['id']] = $t;
        }
        foreach (DB::all("SELECT mc.mission_id, mc.child_id, u.name, u.avatar, u.is_active
                          FROM mission_children mc JOIN users u ON u.id = mc.child_id JOIN child_profiles cp ON cp.user_id = u.id
                          WHERE mc.mission_id IN ($in) ORDER BY cp.sort_order, cp.birth_date, u.id") as $c) {
            $members[$c['mission_id']][(int) $c['child_id']] = $c;
        }
        return array_map(fn ($m) => $m + ['tasks' => $tasks[$m['id']] ?? [], 'members' => $members[$m['id']] ?? []], $missions);
    }

    /**
     * Rekod setiap tugasan mengikut anak dan tarikh.
     * @return array<int,array<int,array<string,array{status:string,qty:int,by:?int}>>> tugasan => anak => tarikh => rekod
     */
    private static function records(array $missions): array
    {
        $out = [];
        $ids = $acts = $kids = [];
        foreach ($missions as $m) {
            $ids = array_merge($ids, array_keys($m['tasks']));
            foreach ($m['tasks'] as $t) {
                if ($t['activity_id']) {
                    $acts[(int) $t['activity_id']] = true;
                    $kids += $m['members'];
                }
            }
        }
        if ($ids) {
            foreach (DB::all('SELECT * FROM mission_ticks WHERE task_id IN (' . implode(',', $ids) . ')') as $r) {
                $out[(int) $r['task_id']][(int) $r['child_id']][$r['tick_date']] = ['status' => $r['status'], 'qty' => (int) $r['quantity'], 'by' => (int) $r['logged_by']];
            }
        }
        if (!$acts || !$kids) {
            return $out;
        }
        // Beberapa rekod pada hari yang sama (amalan tambahan) digabungkan; kuantiti hanya daripada rekod yang diterima
        $logs = [];
        foreach (DB::all(
            "SELECT l.activity_id, l.child_id, l.log_date, MAX(l.status = 'done') AS done, MAX(l.status = 'pending') AS pending,
                    MAX(l.status = 'partial') AS part, MAX(l.status IN ('excused', 'na')) AS skip,
                    SUM(IF(l.status = 'done' OR (l.status = 'partial' AND a.per_unit = 1), l.quantity, 0)) AS qty
             FROM activity_logs l JOIN activities a ON a.id = l.activity_id
             WHERE l.activity_id IN (" . implode(',', array_keys($acts)) . ') AND l.child_id IN (' . implode(',', array_keys($kids)) . ')
               AND l.log_date BETWEEN ? AND ? GROUP BY l.activity_id, l.child_id, l.log_date',
            [min(array_column($missions, 'starts_on')), max(array_column($missions, 'ends_on'))]
        ) as $r) {
            $status = match (true) {
                (bool) $r['done'] => 'done', (bool) $r['pending'] => 'pending', (bool) $r['part'] => 'partial', (bool) $r['skip'] => 'excused', default => null,
            };
            if ($status) {
                $logs[(int) $r['activity_id']][(int) $r['child_id']][$r['log_date']] = ['status' => $status, 'qty' => (int) $r['qty'], 'by' => null];
            }
        }
        foreach ($missions as $m) {
            foreach ($m['tasks'] as $id => $t) {
                if ($t['activity_id']) {
                    $out[$id] = $logs[(int) $t['activity_id']] ?? [];
                }
            }
        }
        return $out;
    }

    /** Hari amalan dijadualkan bagi setiap anak: "amalan:anak" => days_mask. */
    private static function masks(array $missions): array
    {
        $acts = [];
        foreach ($missions as $m) {
            foreach ($m['tasks'] as $t) {
                if ($t['activity_id'] && $t['kind'] === 'scheduled') {
                    $acts[] = (int) $t['activity_id'];
                }
            }
        }
        return $acts ? array_column(DB::all("SELECT CONCAT(activity_id, ':', child_id) AS k, days_mask FROM activity_assignments
                                             WHERE activity_id IN (" . implode(',', $acts) . ')'), 'days_mask', 'k') : [];
    }

    /** Kemajuan seorang anak bagi satu tugasan. 'days' = setiap hari misi dengan status untuk kalendar. */
    private static function taskProgress(array $m, array $t, int $childId, array $recs, array $masks): array
    {
        $mask = $t['activity_id'] && $t['kind'] === 'scheduled' ? (int) ($masks[$t['activity_id'] . ':' . $childId] ?? 127) : 127;
        $until = min(today_str(), $m['stopped_on'] ?? today_str());
        $days = [];
        $done = $qty = $possible = $run = $best = 0;
        $last = null;
        for ($d = $m['starts_on']; $d <= $m['ends_on']; $d = self::next($d)) {
            $r = $d <= $until ? ($recs[$d] ?? null) : null;
            $st = $r['status'] ?? null;
            $on = (bool) ($mask & day_bit($d));
            $days[$d] = ['status' => $st ?? ($on ? null : 'off'), 'qty' => $r['qty'] ?? 0, 'by' => $r['by'] ?? null];
            $qty += $r['qty'] ?? 0;
            if ($st === 'done') {
                $done++;
                $best = max($best, ++$run);
            } elseif ($on && $st !== 'excused') {
                $run = 0;
            }
            // Hari uzur dan hari yang tidak dijadualkan tidak dituntut, melainkan anak tetap melakukannya
            $possible += $st === 'done' || ($on && $st !== 'excused') ? 1 : 0;
            if ($st === 'done' || (($r['qty'] ?? 0) > 0 && $t['measure'] === 'total' && $st !== 'excused')) {
                $last = $d;
            }
        }
        $target = (int) $t['target'];
        [$have, $need] = match ($t['measure']) {
            'daily' => [$done, $possible],
            'days' => [$done, min($target, $possible)],
            'streak' => [$best, min($target, $possible)],
            'total' => [$qty, $target],
            'once' => [min(1, $done), 1],
        };
        return ['have' => $have, 'need' => $need, 'ok' => $have >= $need, 'days' => $days, 'last' => $last];
    }

    /**
     * Kemajuan satu misi untuk seorang anak, atau seluruh kumpulan jika $childId null.
     * Misi kumpulan: tugasan 'total' dijumlahkan bersama; tugasan lain perlu dicukupkan oleh setiap ahli.
     */
    private static function unit(array $m, ?int $childId, array $recs, array $masks): array
    {
        $kids = $childId !== null ? [$childId] : array_keys(array_filter($m['members'], fn ($c) => $c['is_active']));
        $tasks = [];
        $pct = 0.0;
        $any = false;
        $last = null;
        foreach ($m['tasks'] as $id => $t) {
            $each = [];
            foreach ($kids as $cid) {
                $each[$cid] = self::taskProgress($m, $t, $cid, $recs[$id][$cid] ?? [], $masks);
                $last = max($last, $each[$cid]['last']);
                $any = $any || $each[$cid]['have'] > 0;
            }
            $shared = $childId === null && $t['measure'] === 'total';
            $have = array_sum(array_column($each, 'have'));
            $need = $shared ? (int) $t['target'] : array_sum(array_column($each, 'need'));
            $ok = $shared ? $have >= $need : !in_array(false, array_column($each, 'ok'), true);
            // Lebihan seorang ahli tidak menutup kekurangan ahli lain
            $counted = $shared ? $have : array_sum(array_map(fn ($e) => min($e['have'], $e['need']), $each));
            $ratio = $need > 0 ? min(1.0, $counted / $need) : 1.0;
            $pct += $ratio / count($m['tasks']);
            $tasks[$id] = ['task' => $t, 'have' => $have, 'need' => $need, 'ok' => $ok, 'shared' => $shared, 'each' => $each, 'pct' => (int) floor($ratio * 100)];
        }
        // $any: misi yang seluruhnya uzur tidak dianggap selesai
        $achieved = $any && $kids && $tasks && !in_array(false, array_column($tasks, 'ok'), true);
        return [
            'mission' => $m, 'child_id' => $childId, 'child' => $childId !== null ? $m['members'][$childId] : null, 'tasks' => $tasks,
            'pct' => $achieved ? 100 : min(99, $any ? (int) floor($pct * 100) : 0), 'achieved' => $achieved, 'completed_on' => $last,
            'days_left' => (int) round((strtotime($m['ends_on']) - strtotime(today_str())) / 86400),
        ];
    }

    /**
     * Misi keluarga mengikut keadaan. Satu unit = satu misi × (seorang anak | kumpulan).
     * @return array{upcoming:array,running:array,waiting:array,ended:array} 'waiting' = cukup, belum disahkan
     */
    public static function board(int $familyId, ?int $childId = null): array
    {
        $out = ['upcoming' => [], 'running' => [], 'waiting' => [], 'ended' => []];
        $missions = array_filter(self::withParts(DB::all(
            'SELECT * FROM missions WHERE family_id = ? AND ends_on >= ? ORDER BY ends_on, id',
            [$familyId, date('Y-m-d', strtotime('-' . self::HISTORY_DAYS . ' days'))]
        )), fn ($m) => $childId === null || isset($m['members'][$childId]));
        if (!$missions) {
            return $out;
        }
        $given = self::givenKeys($familyId);
        $recs = self::records($missions);
        $masks = self::masks($missions);
        foreach ($missions as $m) {
            $who = $m['scope'] === 'group' ? [null] : ($childId !== null ? [$childId] : array_keys($m['members']));
            foreach ($who as $cid) {
                if (isset($given[$m['id'] . ':' . ($cid ?? 0)]) || ($cid !== null && !$m['members'][$cid]['is_active'])) {
                    continue;
                }
                $u = self::unit($m, $cid, $recs, $masks);
                $state = match (true) {
                    $u['achieved'] => 'waiting',
                    $m['stopped_on'] !== null => null,
                    $m['starts_on'] > today_str() => 'upcoming',
                    $m['ends_on'] < today_str() => 'ended',
                    default => 'running',
                };
                if ($state) {
                    $out[$state][] = $u;
                }
            }
        }
        $out['ended'] = array_reverse($out['ended']);
        return $out;
    }

    /** Unit yang telah disahkan: "misi:anak", dan "misi:0" bagi misi kumpulan. */
    private static function givenKeys(int $familyId): array
    {
        $out = [];
        foreach (DB::all('SELECT w.mission_id, w.child_id, m.scope FROM mission_awards w JOIN missions m ON m.id = w.mission_id WHERE w.family_id = ?', [$familyId]) as $w) {
            $out[$w['mission_id'] . ':' . ($w['scope'] === 'group' ? 0 : $w['child_id'])] = true;
        }
        return $out;
    }

    /** Kemajuan satu misi untuk halaman kalendar anak itu, tanpa mengira keadaannya. */
    public static function forChild(array $m, int $childId): array
    {
        return self::unit($m, $childId, self::records([$m]), self::masks([$m]));
    }

    public static function given(int $familyId, ?int $childId = null, int $limit = 40): array
    {
        return DB::all(
            'SELECT w.*, m.title, m.icon, m.scope, u.name AS child, u.avatar
             FROM mission_awards w JOIN missions m ON m.id = w.mission_id JOIN users u ON u.id = w.child_id
             WHERE w.family_id = ?' . ($childId === null ? '' : ' AND w.child_id = ?') . ' ORDER BY w.id DESC LIMIT ' . $limit,
            $childId === null ? [$familyId] : [$familyId, $childId]
        );
    }

    public static function awarded(int $missionId, ?int $childId = null): bool
    {
        return DB::value('SELECT id FROM mission_awards WHERE mission_id = ?' . ($childId === null ? '' : ' AND child_id = ?') . ' LIMIT 1',
            $childId === null ? [$missionId] : [$missionId, $childId]) !== null;
    }

    // ================== Tanda tugasan khas ==================

    /** Benar jika anak boleh menanda tarikh ini: dalam tempoh misi dan tempoh rekod lewat keluarga. */
    public static function childMayTick(array $m, string $date): bool
    {
        $back = Settings::int((int) $m['family_id'], 'backfill_days');
        return $m['stopped_on'] === null && $date >= $m['starts_on'] && $date <= min($m['ends_on'], today_str())
            && $date >= date('Y-m-d', strtotime("-$back days"));
    }

    /**
     * Tanda satu hari bagi tugasan khas. $status: 'done' | 'excused' (ibu bapa sahaja) | 'clear'.
     * Bagi tugasan berjumlah, $qty ialah jumlah pada hari itu.
     */
    public static function tick(int $familyId, int $byId, bool $parent, int $childId, int $taskId, string $date, string $status, int $qty = 1): void
    {
        DB::transaction(function () use ($familyId, $byId, $parent, $childId, $taskId, $date, $status, $qty) {
            // Kunci misi supaya tanda tidak berubah serentak dengan pengesahan
            $id = DB::value('SELECT m.id FROM mission_tasks t JOIN missions m ON m.id = t.mission_id WHERE t.id = ? AND m.family_id = ? FOR UPDATE', [$taskId, $familyId]);
            $m = $id ? self::find($familyId, (int) $id) : null;
            if (!$m || !isset($m['members'][$childId])) {
                throw new RuntimeException('Misi tidak dijumpai.');
            }
            $t = $m['tasks'][$taskId];
            if ($t['activity_id']) {
                throw new RuntimeException('Tugasan ini dikira daripada rekod amalan. Rekodkannya di halaman Amalan.');
            }
            if (!in_array($status, $parent ? ['done', 'excused', 'clear'] : ['done', 'clear'], true)) {
                throw new RuntimeException('Status tidak sah.');
            }
            if (self::awarded((int) $m['id'], $childId)) {
                throw new RuntimeException($parent ? 'Misi ini telah disahkan. Batalkan pengesahan dahulu untuk membetulkan rekodnya.' : 'Misi ini telah disahkan oleh ayah atau ibu.');
            }
            $ok = $parent ? $date >= $m['starts_on'] && $date <= min($m['ends_on'], today_str()) : self::childMayTick($m, $date);
            if (!$ok) {
                throw new RuntimeException('Tarikh ini tidak boleh ditanda.');
            }
            $old = DB::one('SELECT * FROM mission_ticks WHERE task_id = ? AND child_id = ? AND tick_date = ?', [$taskId, $childId, $date]);
            if (!$parent && $old && (int) $old['logged_by'] !== $childId) {
                throw new RuntimeException('Hari ini telah direkodkan oleh ayah atau ibu.');
            }
            if ($status === 'clear') {
                DB::run('DELETE FROM mission_ticks WHERE task_id = ? AND child_id = ? AND tick_date = ?', [$taskId, $childId, $date]);
                return;
            }
            $data = ['status' => $status, 'quantity' => $status === 'done' && $t['measure'] === 'total' ? max(1, min(9999, $qty)) : 1, 'logged_by' => $byId];
            if ($status === 'excused') {
                $data['quantity'] = 0;
            }
            if ($old) {
                DB::update('mission_ticks', $data, 'id = :id', ['id' => $old['id']]);
            } else {
                DB::insert('mission_ticks', $data + ['task_id' => $taskId, 'child_id' => $childId, 'tick_date' => $date]);
            }
        });
    }

    // ================== Urus misi ==================

    /** Syarat dikunci selepas misi tamat, dihentikan atau disahkan: janji kepada anak tidak diubah di hujung jalan. */
    public static function locked(array $m): bool
    {
        return $m['ends_on'] < today_str() || $m['stopped_on'] !== null || self::awarded((int) $m['id']);
    }

    /**
     * @param array $d medan borang yang telah disahkan; $d['tasks'] = senarai [id?, activity_id?, name, icon, measure, target, unit]
     * @param int[] $children
     */
    public static function save(int $familyId, int $parentId, array $d, array $children, ?array $mission = null): int
    {
        $text = ['title' => $d['title'], 'icon' => ($d['icon'] ?? null) ?: '🎯', 'note' => $d['note'] ?? null];
        if ($mission && self::locked($mission)) {
            DB::update('missions', $text, 'id = :id', ['id' => $mission['id']]);
            Audit::log('mission.update', 'mission', (int) $mission['id']);
            return (int) $mission['id'];
        }
        $children = array_values(array_unique(array_map('intval', $children)));
        $names = [];
        foreach ($children as $cid) {
            $names[$cid] = (FamilyService::child($familyId, $cid) ?? throw new RuntimeException('Anak tidak dijumpai.'))['name'];
        }
        $group = $d['scope'] === 'group';
        if (count($children) < ($group ? 2 : 1)) {
            throw new RuntimeException($group ? 'Misi bersama memerlukan sekurang-kurangnya dua orang anak.' : 'Sila pilih sekurang-kurangnya seorang anak.');
        }
        $length = (int) round((strtotime($d['ends_on']) - strtotime($d['starts_on'])) / 86400) + 1;
        if ($length < 1 || $length > self::MAX_DAYS) {
            throw new RuntimeException('Tempoh misi mesti antara 1 dan ' . self::MAX_DAYS . ' hari.');
        }
        if ($d['ends_on'] < today_str()) {
            throw new RuntimeException('Tempoh ini telah pun tamat. Pilih tarikh akhir yang lebih lewat.');
        }
        if (!empty($d['is_ramadan']) && !self::inRamadan($d['starts_on'], $d['ends_on'])) {
            throw new RuntimeException('Untuk lencana Wira Ramadan, sekurang-kurangnya ' . self::RAMADAN_DAYS . ' hari misi mesti berada dalam bulan Ramadan. Semak semula tarikhnya.');
        }
        $tasks = self::cleanTasks($familyId, $d['tasks'], $names, $length);
        $data = $text + [
            'scope' => $d['scope'], 'starts_on' => $d['starts_on'], 'ends_on' => $d['ends_on'],
            'bonus' => (int) ($d['bonus'] ?? 0), 'is_ramadan' => empty($d['is_ramadan']) ? 0 : 1,
        ];
        return DB::transaction(function () use ($familyId, $parentId, $data, $children, $tasks, $mission) {
            if ($mission) {
                $id = (int) $mission['id'];
                DB::update('missions', $data, 'id = :id', ['id' => $id]);
            } else {
                $id = DB::insert('missions', $data + ['family_id' => $familyId, 'created_by' => $parentId]);
            }
            // Kekalkan id tugasan dan ahli yang masih ada supaya tanda anak tidak hilang apabila misi disunting
            $old = $mission['tasks'] ?? [];
            foreach ($tasks as $t) {
                $tid = $t['id'];
                unset($t['id']);
                if ($tid && isset($old[$tid])) {
                    DB::update('mission_tasks', $t, 'id = :id', ['id' => $tid]);
                    unset($old[$tid]);
                } else {
                    DB::insert('mission_tasks', $t + ['mission_id' => $id]);
                }
            }
            foreach (array_keys($old) as $tid) {
                DB::run('DELETE FROM mission_tasks WHERE id = ?', [$tid]);
            }
            $had = array_keys($mission['members'] ?? []);
            foreach (array_diff($children, $had) as $cid) {
                DB::insert('mission_children', ['mission_id' => $id, 'child_id' => $cid]);
            }
            foreach (array_diff($had, $children) as $cid) {
                DB::run('DELETE FROM mission_children WHERE mission_id = ? AND child_id = ?', [$id, $cid]);
            }
            Audit::log($mission ? 'mission.update' : 'mission.create', 'mission', $id);
            return $id;
        });
    }

    private static function cleanTasks(int $familyId, array $rows, array $names, int $length): array
    {
        $acts = array_column(self::activities($familyId), null, 'id');
        $out = [];
        foreach (array_values($rows) as $i => $r) {
            $act = null;
            if (!empty($r['activity_id'])) {
                $act = $acts[(int) $r['activity_id']] ?? throw new RuntimeException('Amalan tidak dijumpai.');
                // Tanpa penetapan ini anak tidak dapat merekod amalan, jadi misinya mustahil diselesaikan
                $has = array_column(DB::all('SELECT child_id FROM activity_assignments WHERE activity_id = ? AND is_active = 1', [$act['id']]), 'child_id');
                if ($missing = array_diff_key($names, array_flip($has))) {
                    throw new RuntimeException("Amalan \u{201C}{$act['name']}\u{201D} belum ditetapkan untuk " . implode(', ', $missing)
                        . '. Tetapkannya di halaman Amalan anak itu, atau jadikan ia tugasan khas misi.');
                }
            }
            $name = $act['name'] ?? trim((string) ($r['name'] ?? ''));
            if ($name === '') {
                throw new RuntimeException('Sila tulis nama setiap tugasan misi.');
            }
            $measure = $r['measure'];
            $target = in_array($measure, ['days', 'streak', 'total'], true) ? (int) ($r['target'] ?? 0) : null;
            if ($target !== null && $target < 1) {
                throw new RuntimeException("Sila isi sasaran untuk \u{201C}$name\u{201D}.");
            }
            if (in_array($measure, ['days', 'streak'], true) && $target > $length) {
                throw new RuntimeException("Sasaran \u{201C}$name\u{201D} ialah $target hari, tetapi misi ini hanya $length hari.");
            }
            $unit = $act ? ($act['per_unit'] ? $act['unit_label'] : null) : (trim((string) ($r['unit'] ?? '')) ?: null);
            $out[] = ['id' => (int) ($r['id'] ?? 0), 'activity_id' => $act['id'] ?? null, 'name' => $name,
                'icon' => $act['icon'] ?? (($r['icon'] ?? null) ?: '🎯'), 'measure' => $measure, 'target' => $target,
                'unit' => $measure === 'total' ? ($unit ?? 'kali') : null, 'sort_order' => $i];
        }
        if (!$out) {
            throw new RuntimeException('Misi memerlukan sekurang-kurangnya satu tugasan.');
        }
        return $out;
    }

    /** Hentikan misi lebih awal. Anak yang sudah mencukupkannya tetap menunggu pengesahan. */
    public static function stop(array $m): void
    {
        DB::update('missions', ['stopped_on' => today_str()], 'id = :id AND stopped_on IS NULL', ['id' => $m['id']]);
        Audit::log('mission.stop', 'mission', (int) $m['id']);
    }

    public static function delete(array $m): void
    {
        if (self::awarded((int) $m['id'])) {
            throw new RuntimeException('Misi ini telah disahkan untuk anak, jadi ia hanya boleh dihentikan supaya sejarah anak kekal.');
        }
        DB::run('DELETE FROM missions WHERE id = ?', [$m['id']]);
        Audit::log('mission.delete', 'mission', (int) $m['id']);
    }

    // ================== Pengesahan ==================

    private static function lock(int $familyId, int $missionId): array
    {
        DB::one('SELECT id FROM missions WHERE id = ? AND family_id = ? FOR UPDATE', [$missionId, $familyId]);
        return self::find($familyId, $missionId) ?? throw new RuntimeException('Misi tidak dijumpai.');
    }

    /** Ibu bapa mengesahkan misi yang cukup; bonus XP dan GP diberi kepada anak itu, atau setiap ahli kumpulan. */
    public static function confirm(int $familyId, int $parentId, int $missionId, ?int $childId, ?string $message): void
    {
        $kids = DB::transaction(function () use ($familyId, $parentId, $missionId, $childId, $message) {
            self::lock($familyId, $missionId);
            foreach (self::board($familyId)['waiting'] as $u) {
                $m = $u['mission'];
                if ((int) $m['id'] !== $missionId || $u['child_id'] !== $childId) {
                    continue;
                }
                $kids = $childId !== null ? [$childId] : array_keys(array_filter($m['members'], fn ($c) => $c['is_active']));
                foreach ($kids as $cid) {
                    DB::insert('mission_awards', [
                        'family_id' => $familyId, 'mission_id' => $missionId, 'child_id' => $cid, 'completed_on' => $u['completed_on'],
                        'bonus' => $m['bonus'], 'message' => $message ? mb_substr($message, 0, 255) : null, 'given_by' => $parentId,
                    ]);
                    Tracker::settle($familyId, $cid, "mission:$missionId:$cid", (int) $m['bonus'], (int) $m['bonus'], 'bonus', 'Misi selesai: ' . $m['title'], $parentId);
                }
                Audit::log('mission.confirm', 'mission', $missionId, ['children' => $kids]);
                return $kids;
            }
            throw new RuntimeException('Misi ini belum cukup atau telah pun disahkan.');
        });
        foreach ($kids as $cid) {
            Badges::sync($familyId, $cid);
        }
    }

    /** Batalkan pengesahan yang tersilap: bonus ditarik balik sebagai pembetulan dan misi kembali menunggu. */
    public static function unconfirm(int $familyId, int $parentId, int $missionId, ?int $childId): void
    {
        $kids = DB::transaction(function () use ($familyId, $parentId, $missionId, $childId) {
            $m = self::lock($familyId, $missionId);
            if ($m['scope'] === 'group') {
                $childId = null; // misi bersama disahkan dan dibatalkan sekali gus
            } elseif ($childId === null) {
                throw new RuntimeException('Sila pilih anak.');
            }
            $kids = array_map('intval', array_column(DB::all(
                'SELECT child_id FROM mission_awards WHERE mission_id = ?' . ($childId === null ? '' : ' AND child_id = ?'),
                $childId === null ? [$missionId] : [$missionId, $childId]
            ), 'child_id'));
            if (!$kids) {
                throw new RuntimeException('Rekod pengesahan tidak dijumpai.');
            }
            foreach ($kids as $cid) {
                Tracker::settle($familyId, $cid, "mission:$missionId:$cid", 0, 0, 'bonus', 'Misi selesai: ' . $m['title'], $parentId);
                DB::run('DELETE FROM mission_awards WHERE mission_id = ? AND child_id = ?', [$missionId, $cid]);
            }
            Audit::log('mission.unconfirm', 'mission', $missionId, ['children' => $kids]);
            return $kids;
        });
        foreach ($kids as $cid) {
            Badges::sync($familyId, $cid);
        }
    }

    /** Bilangan tahun Hijrah berbeza anak ini menyelesaikan misi Ramadan (lencana Wira Ramadan). */
    public static function ramadanCount(int $childId): int
    {
        $years = [];
        foreach (DB::all('SELECT m.starts_on, m.ends_on FROM mission_awards w JOIN missions m ON m.id = w.mission_id WHERE w.child_id = ? AND m.is_ramadan = 1', [$childId]) as $m) {
            // Pertengahan misi sentiasa dalam tahun Hijrah Ramadan itu
            $years[Hijri::from(date('Y-m-d', intdiv(strtotime($m['starts_on']) + strtotime($m['ends_on']), 2)))[0]] = true;
        }
        return count($years);
    }

    /** Sasaran satu tugasan dalam ayat pendek. */
    public static function targetLabel(array $t): string
    {
        return match ($t['measure']) {
            'daily' => 'Setiap hari',
            'days' => $t['target'] . ' hari',
            'streak' => $t['target'] . ' hari berturut-turut',
            'total' => num($t['target']) . ' ' . $t['unit'],
            'once' => 'Sekali siap',
        };
    }
}
