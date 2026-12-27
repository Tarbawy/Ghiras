<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Sql as DB;

/**
 * Pengiraan pencapaian.
 *
 * Prinsip:
 *  - Hanya amalan "scheduled" yang dijadualkan pada hari itu dikira dalam peratus.
 *  - Status 'excused' (uzur) dan 'na' (tidak berkenaan) dikeluarkan daripada pengiraan ('Adalah).
 *  - 'partial' dikira separuh (atau kuantiti/sasaran bagi amalan berunit).
 *  - Hari di asrama: hanya amalan yang dipilih untuk asrama dikira, dan hari yang belum diisi langsung tidak dikira (Boarding).
 *  - Peratus akhir ialah purata berwajaran mengikut domain; domain tanpa amalan berkenaan diabaikan.
 *  - Anak dibandingkan dengan dirinya sendiri.
 */
final class Progress
{
    /** Senarai amalan dijadualkan bagi anak pada tarikh tertentu, bersama log. */
    public static function dayItems(int $childId, string $date): array
    {
        $items = DB::all(
            'SELECT a.id AS activity_id, a.name, a.icon, a.kind, a.points, a.unit_label, a.per_unit, a.verification,
                    a.form_type, a.details_required, a.photo_mode,
                    d.id AS domain_id, d.name AS domain_name, d.icon AS domain_icon, d.color AS domain_color, d.weight,
                    s.target_qty, s.days_mask, s.id AS assignment_id
             FROM activity_assignments s
             JOIN activities a ON a.id = s.activity_id AND a.is_active = 1
             JOIN domains d ON d.id = a.domain_id
             WHERE s.child_id = ? AND s.is_active = 1 AND DATE(s.created_at) <= ?
             ORDER BY d.sort_order, a.sort_order, a.id',
            [$childId, $date]
        );
        $bit = day_bit($date);
        $logs = [];
        foreach (DB::all(
            'SELECT l.*, EXISTS (SELECT 1 FROM activity_approvals p WHERE p.log_id = l.id AND p.decision = "approved") AS approved
             FROM activity_logs l WHERE l.child_id = ? AND l.log_date = ? ORDER BY l.id',
            [$childId, $date]
        ) as $l) {
            $logs[$l['activity_id']][] = $l;
        }
        $boarding = Boarding::days($childId, $date, $date)[$date] ?? null;
        $scheduled = [];
        $repeatable = [];
        foreach ($items as $it) {
            $it['logs'] = $logs[$it['activity_id']] ?? [];
            if ($it['kind'] === 'repeatable') {
                $it['count'] = array_sum(array_map(fn($l) => in_array($l['status'], ['done', 'partial'], true) ? (int) $l['quantity'] : 0, $it['logs']));
                $it['pending'] = count(array_filter($it['logs'], fn($l) => $l['status'] === 'pending'));
                $repeatable[] = $it;
                continue;
            }
            if (!((int) $it['days_mask'] & $bit) || ($boarding !== null && !$it['logs'] && !isset($boarding[$it['activity_id']]))) {
                continue;
            }
            $it['log'] = $it['logs'] ? end($it['logs']) : null;
            $it['status'] = $it['log']['status'] ?? null;
            $scheduled[] = $it;
        }
        return ['scheduled' => $scheduled, 'repeatable' => $repeatable, 'boarding' => $boarding !== null];
    }

    /** Amalan yang dikira pada satu hari: hari di asrama yang belum diisi langsung tidak dikira. */
    private static function counted(array $scheduled, bool $boarding): array
    {
        return $boarding && !array_filter($scheduled, fn ($it) => $it['status'] !== null) ? [] : $scheduled;
    }

    /** Skor satu item (0..1) atau null jika dikecualikan. */
    public static function itemScore(?string $status, int $qty = 1, int $target = 1, bool $perUnit = false): ?float
    {
        return match ($status) {
            'excused', 'na' => null,
            'done' => 1.0,
            'partial' => $perUnit && $target > 0 ? min(1.0, max(0.0, $qty / $target)) : 0.5,
            default => 0.0,
        };
    }

    /** Ringkasan satu hari daripada senarai item dijadualkan. */
    public static function summarize(array $scheduled): array
    {
        $domains = [];
        $done = 0;
        $pending = 0;
        $applicable = 0;
        $recorded = 0;
        foreach ($scheduled as $it) {
            $st = $it['status'] ?? null;
            if ($st !== null) {
                $recorded++;
            }
            $score = self::itemScore($st, (int) ($it['log']['quantity'] ?? 0), (int) $it['target_qty'], (bool) $it['per_unit']);
            if ($score === null) {
                continue;
            }
            $applicable++;
            if ($st === 'done') {
                $done++;
            }
            if ($st === 'pending') {
                $pending++;
            }
            $d = $it['domain_id'];
            $domains[$d] ??= ['name' => $it['domain_name'], 'icon' => $it['domain_icon'], 'color' => $it['domain_color'],
                'weight' => (float) $it['weight'], 'sum' => 0.0, 'n' => 0];
            $domains[$d]['sum'] += $score;
            $domains[$d]['n']++;
        }
        $wSum = 0.0;
        $acc = 0.0;
        foreach ($domains as &$d) {
            $d['pct'] = $d['n'] ? round($d['sum'] / $d['n'] * 100) : 0;
            $w = $d['weight'] > 0 ? $d['weight'] : 1;
            $wSum += $w;
            $acc += $w * ($d['n'] ? $d['sum'] / $d['n'] : 0);
        }
        unset($d);
        return [
            'total' => count($scheduled),
            'applicable' => $applicable,
            'done' => $done,
            'pending' => $pending,
            'recorded' => $recorded,
            'pct' => $wSum > 0 ? (int) round($acc / $wSum * 100) : null, // null = tiada amalan berkenaan
            'domains' => $domains,
        ];
    }

    public static function day(int $childId, string $date): array
    {
        $items = self::dayItems($childId, $date);
        return self::summarize(self::counted($items['scheduled'], $items['boarding'])) + ['items' => $items];
    }

    /**
     * Lawati setiap hari dalam julat dengan amalan yang dijadualkan pada hari itu (dikira secara pukal untuk kecekapan di Raspberry Pi).
     * @param callable(string $date, array $scheduled): void $fn
     */
    public static function eachDay(int $childId, string $from, string $to, callable $fn): void
    {
        $asg = DB::all(
            'SELECT a.id AS activity_id, a.name, a.icon, a.per_unit, a.kind, d.id AS domain_id, d.name AS domain_name, d.icon AS domain_icon,
                    d.color AS domain_color, d.weight, d.sort_order AS domain_order, s.target_qty, s.days_mask, DATE(s.created_at) AS since
             FROM activity_assignments s
             JOIN activities a ON a.id = s.activity_id AND a.is_active = 1 AND a.kind = "scheduled"
             JOIN domains d ON d.id = a.domain_id
             WHERE s.child_id = ? AND s.is_active = 1
             ORDER BY d.sort_order, a.sort_order, a.id',
            [$childId]
        );
        $logs = [];
        foreach (DB::all(
            'SELECT activity_id, log_date, status, quantity FROM activity_logs WHERE child_id = ? AND log_date BETWEEN ? AND ? ORDER BY id',
            [$childId, $from, $to]
        ) as $l) {
            $logs[$l['log_date']][$l['activity_id']] = $l;
        }
        $boarding = Boarding::days($childId, $from, $to);
        for ($t = strtotime($from); $t <= strtotime($to); $t += 86400) {
            $date = date('Y-m-d', $t);
            $bit = day_bit($date);
            $sched = [];
            foreach ($asg as $a) {
                if ($a['since'] > $date || !((int) $a['days_mask'] & $bit)) {
                    continue;
                }
                $l = $logs[$date][$a['activity_id']] ?? null;
                if (!$l && isset($boarding[$date]) && !isset($boarding[$date][$a['activity_id']])) {
                    continue;
                }
                $a['log'] = $l;
                $a['status'] = $l['status'] ?? null;
                $sched[] = $a;
            }
            $fn($date, self::counted($sched, isset($boarding[$date])));
        }
    }

    /**
     * Peratus harian untuk julat tarikh.
     * @return array<string,?int> tarikh => peratus (null jika tiada amalan berkenaan)
     */
    public static function range(int $childId, string $from, string $to): array
    {
        $out = [];
        self::eachDay($childId, $from, $to, function (string $date, array $sched) use (&$out) {
            $out[$date] = self::summarize($sched)['pct'];
        });
        return $out;
    }

    /** Hari berturut-turut mencapai ambang. Hari tanpa amalan berkenaan (cth. uzur) tidak memutuskan rantaian. */
    public static function streak(int $childId, int $familyId, ?string $until = null, int $lookback = 120): int
    {
        $until ??= today_str();
        $threshold = Settings::int($familyId, 'streak_threshold');
        $from = date('Y-m-d', strtotime($until . " -$lookback days"));
        return self::streakIn(self::range($childId, $from, $until), $until, $threshold, $lookback);
    }

    /** Rantaian yang berakhir pada $until, daripada hasil range() yang mungkin lebih panjang. */
    public static function streakIn(array $days, string $until, int $threshold, int $lookback = 120): int
    {
        $from = date('Y-m-d', strtotime($until . " -$lookback days"));
        $days = array_filter($days, fn ($d) => $d >= $from && $d <= $until, ARRAY_FILTER_USE_KEY);
        krsort($days);
        $streak = 0;
        $first = true;
        foreach ($days as $date => $pct) {
            if ($pct === null) {
                $first = false;
                continue;
            }
            if ($pct >= $threshold) {
                $streak++;
            } elseif ($first && $date === today_str()) {
                // hari ini masih berjalan — jangan putuskan rantaian lagi
            } else {
                break;
            }
            $first = false;
        }
        return $streak;
    }

    public static function totals(int $childId): array
    {
        $r = DB::one('SELECT COALESCE(SUM(xp),0) xp, COALESCE(SUM(gp),0) gp FROM point_transactions WHERE child_id = ?', [$childId]);
        return ['xp' => max(0, (int) $r['xp']), 'gp' => max(0, (int) $r['gp'])];
    }

    /** Tahap pokok berdasarkan XP. */
    public static function level(int $xp): array
    {
        static $levels = null;
        $levels ??= DB::all('SELECT * FROM levels ORDER BY min_xp');
        $cur = $levels[0];
        $next = null;
        foreach ($levels as $i => $l) {
            if ($xp >= (int) $l['min_xp']) {
                $cur = $l;
                $next = $levels[$i + 1] ?? null;
            }
        }
        $pct = 100;
        $toNext = 0;
        if ($next) {
            $span = (int) $next['min_xp'] - (int) $cur['min_xp'];
            $pct = (int) floor(($xp - (int) $cur['min_xp']) / max(1, $span) * 100);
            $toNext = (int) $next['min_xp'] - $xp;
        }
        return ['level' => (int) $cur['level'], 'name' => $cur['name'], 'icon' => $cur['icon'],
            'next' => $next, 'pct' => $pct, 'to_next' => $toNext, 'all' => $levels];
    }

    /** Kad ringkasan anak untuk papan pemuka. */
    public static function card(array $child, int $familyId): array
    {
        $cid = (int) $child['id'];
        $today = self::day($cid, today_str());
        $tot = self::totals($cid);
        $lvl = self::level($tot['xp']);
        $threshold = Settings::int($familyId, 'streak_threshold');
        $days = self::range($cid, date('Y-m-d', strtotime('-120 days')), today_str());
        $streak = self::streakIn($days, today_str(), $threshold);
        return $child + [
            'today' => $today,
            'feeling' => Feelings::on($cid, today_str()),
            'xp' => $tot['xp'],
            'gp' => $tot['gp'],
            'lvl' => $lvl,
            'threat' => TreeThreat::from(Recovery::noticesFor($familyId, $cid), $lvl['level']),
            'streak' => $streak,
            'bloom' => Garden::bloom($days, $threshold, $streak),
            'boarding' => Boarding::current($cid),
        ];
    }
}
