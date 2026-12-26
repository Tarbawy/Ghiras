<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Sql as DB;

/**
 * Laporan perkembangan seorang anak: minggu, bulan atau tahun, dibandingkan dengan tempoh sebelumnya anak itu sendiri.
 *
 * Prinsip:
 *  - Tiada perbandingan antara adik-beradik.
 *  - Kiraan mengikut Progress: uzur dan tidak berkenaan dikeluarkan, dan bilangannya tidak pernah disebut.
 *  - Hari ini belum tamat, jadi ia dipaparkan tetapi tidak masuk purata (kecuali tiada hari lain).
 *  - Perasaan, isi muhasabah, tumbesaran dan baligh tidak dimasukkan. Fail yang dieksport mudah berpindah tangan.
 */
final class Reports
{
    /** jenis => [label, tempoh sebelumnya] */
    public const TYPES = ['minggu' => ['Minggu', 'Minggu lalu'], 'bulan' => ['Bulan', 'Bulan lalu'], 'tahun' => ['Tahun', 'Tahun lalu']];

    /** @return array{0:string,1:string} hari pertama dan terakhir tempoh yang mengandungi $date */
    public static function span(string $type, string $date): array
    {
        $t = strtotime($date);
        return match ($type) {
            'minggu' => [$m = date('Y-m-d', strtotime($date . ' -' . ((int) date('N', $t) - 1) . ' days')), date('Y-m-d', strtotime("$m +6 days"))],
            'tahun' => [date('Y-01-01', $t), date('Y-12-31', $t)],
            default => [date('Y-m-01', $t), date('Y-m-t', $t)],
        };
    }

    public static function label(string $type, string $from, string $to): string
    {
        return match ($type) {
            'minggu' => tarikh($from, false, true) . ' – ' . tarikh($to, false),
            'tahun' => substr($from, 0, 4),
            default => self::month($from),
        };
    }

    private static function month(string $date): string
    {
        return explode(' ', tarikh($date, false), 2)[1];
    }

    /** Kiraan satu tempoh sehingga hari ini. */
    private static function measure(int $childId, string $from, string $to, int $threshold): array
    {
        $today = today_str();
        $days = [];
        $raw = [];
        // Hari sebelum rekod pertama anak tidak dikira: keluarga belum mula menggunakan Ghiras
        $first = DB::value('SELECT MIN(log_date) FROM activity_logs WHERE child_id = ?', [$childId]) ?? $today;
        if ($from <= $today) {
            Progress::eachDay($childId, $from, min($to, $today), function (string $date, array $sched) use (&$days, &$raw, $first) {
                $sched = $date < $first ? [] : $sched;
                $s = Progress::summarize($sched);
                $days[$date] = $s['pct'];
                foreach ($sched as $it) {
                    $score = Progress::itemScore($it['status'], (int) ($it['log']['quantity'] ?? 0), (int) $it['target_qty'], (bool) $it['per_unit']);
                    if ($score !== null) {
                        $raw[$date][] = [$it, $score];
                    }
                }
            });
        }
        $counted = array_filter($days, fn ($p) => $p !== null);
        if (count($counted) > 1) {
            unset($counted[$today]);
        }
        $domains = [];
        $acts = [];
        foreach (array_intersect_key($raw, $counted) as $items) {
            foreach ($items as [$it, $score]) {
                $d = &$domains[(int) $it['domain_id']];
                $d ??= ['name' => $it['domain_name'], 'icon' => $it['domain_icon'], 'order' => (int) $it['domain_order'], 'sum' => 0.0, 'n' => 0];
                $d['sum'] += $score;
                $d['n']++;
                $a = &$acts[(int) $it['activity_id']];
                $a ??= ['name' => $it['name'], 'icon' => $it['icon'] ?: '📌', 'domain' => $it['domain_name'], 'sum' => 0.0, 'n' => 0];
                $a['sum'] += $score;
                $a['n']++;
                unset($d, $a);
            }
        }
        // Susunan tetap, walaupun sesuatu domain dikecualikan pada hari pertama tempoh ini
        uasort($domains, fn ($a, $b) => $a['order'] <=> $b['order']);
        $pct = fn (array $x) => ['pct' => (int) round($x['sum'] / $x['n'] * 100)] + $x;
        $best = $run = 0;
        foreach ($counted as $p) {
            $run = $p >= $threshold ? $run + 1 : 0;
            $best = max($best, $run);
        }
        return ['days' => $days, 'pct' => $counted ? (int) round(array_sum($counted) / count($counted)) : null,
            'hit' => count(array_filter($counted, fn ($p) => $p >= $threshold)), 'best' => $best,
            'domains' => array_map($pct, $domains), 'acts' => array_map($pct, $acts), 'counted' => $counted];
    }

    /** @param array $child daripada FamilyService::child() */
    public static function build(int $familyId, array $child, string $type, string $date): array
    {
        $cid = (int) $child['id'];
        [$from, $to] = self::span($type, $date);
        $before = date('Y-m-d', strtotime("$from -1 day"));
        [$pf, $pt] = self::span($type, $before);
        $after = date('Y-m-d', strtotime("$to +1 day"));
        $threshold = Settings::int($familyId, 'streak_threshold');
        $now = self::measure($cid, $from, $to, $threshold);
        $prev = self::measure($cid, $pf, $pt, $threshold);

        $domains = [];
        foreach ($now['domains'] as $id => $d) {
            $p = $prev['domains'][$id]['pct'] ?? null;
            $domains[$id] = $d + ['prev' => $p, 'delta' => $p === null ? null : $d['pct'] - $p];
        }
        $acts = $now['acts'];
        uasort($acts, fn ($a, $b) => $b['pct'] <=> $a['pct']);
        $gp = 0;
        foreach (Rewards::dailyGp($familyId, $from)[$cid] ?? [] as $d => $v) {
            $gp += $d <= $to ? $v['earned'] : 0;
        }
        return [
            'type' => $type, 'from' => $from, 'to' => $to, 'label' => self::label($type, $from, $to),
            'prev_label' => self::label($type, $pf, $pt), 'before' => $before, 'after' => $after <= today_str() ? $after : null,
            'running' => $to >= today_str(), 'threshold' => $threshold,
            'days' => $now['days'], 'points' => self::points($type, $now), 'pct' => $now['pct'], 'prev' => $prev['pct'],
            'delta' => $now['pct'] === null || $prev['pct'] === null ? null : $now['pct'] - $prev['pct'],
            'hit' => $now['hit'], 'best' => $now['best'], 'gp' => max(0, $gp),
            'domains' => $domains, 'acts' => $acts, 'extra' => self::repeatable($cid, $from, $to),
        ] + self::achievements($familyId, $cid, $from, $to);
    }

    /** Titik carta garis: setiap hari, atau purata setiap bulan bagi laporan tahunan. Tempoh yang belum tiba bernilai null. */
    private static function points(string $type, array $m): array
    {
        $out = [];
        if ($type === 'tahun') {
            $year = substr((string) (array_key_first($m['days']) ?? today_str()), 0, 4);
            for ($i = 1; $i <= 12; $i++) {
                $key = sprintf('%s-%02d', $year, $i);
                $v = array_filter($m['counted'], fn ($d) => str_starts_with($d, $key), ARRAY_FILTER_USE_KEY);
                $name = self::month("$key-01");
                $out[] = ['date' => "$key-01", 'x' => mb_substr($name, 0, 3), 'name' => $name, 'v' => $v ? (int) round(array_sum($v) / count($v)) : null];
            }
            return $out;
        }
        // Hari ini belum tamat, jadi garis tidak menjunam kerananya; ia masih kelihatan dalam kalendar
        foreach (array_keys($m['days']) as $d) {
            $out[] = ['date' => $d, 'x' => $type === 'minggu' ? DAY_NAMES[(int) date('N', strtotime($d)) - 1] : (string) (int) substr($d, 8), 'name' => tarikh($d, true, true), 'v' => $m['counted'][$d] ?? null];
        }
        return $out;
    }

    private static function repeatable(int $childId, string $from, string $to): array
    {
        return DB::all('SELECT a.name, a.icon, a.unit_label, SUM(l.quantity) AS qty FROM activity_logs l JOIN activities a ON a.id = l.activity_id
             WHERE l.child_id = ? AND a.kind = "repeatable" AND l.status IN ("done", "partial") AND l.log_date BETWEEN ? AND ?
             GROUP BY a.id, a.name, a.icon, a.unit_label ORDER BY qty DESC', [$childId, $from, $to]);
    }

    /** Bacaan, hadith, misi dan lencana dalam tempoh ini. */
    private static function achievements(int $familyId, int $childId, string $from, string $to): array
    {
        $args = [$familyId, $childId, $from, $to];
        $q = DB::one('SELECT COUNT(*) AS n, COALESCE(SUM(to_ayah - from_ayah + 1), 0) AS ayat FROM quran_tasks
             WHERE family_id = ? AND child_id = ? AND status = "done" AND DATE(COALESCE(submitted_at, reviewed_at)) BETWEEN ? AND ?', $args);
        $h = DB::all('SELECT s.stage, h.title FROM hadith_steps s JOIN hadith_tasks t ON t.id = s.task_id JOIN hadiths h ON h.id = t.hadith_id
             WHERE s.family_id = ? AND t.child_id = ? AND s.status = "done" AND DATE(COALESCE(s.submitted_at, s.reviewed_at)) BETWEEN ? AND ? ORDER BY s.id', $args);
        $badges = array_filter(Badges::forChild($familyId, $childId), fn ($b) => !$b['dim']
            && array_filter($b['events'], fn ($e) => $e['action'] !== 'dim' && substr($e['created_at'], 0, 10) >= $from && substr($e['created_at'], 0, 10) <= $to));
        return [
            'quran' => ['n' => (int) $q['n'], 'ayat' => (int) $q['ayat']],
            'hadith' => ['n' => count($h), 'memorised' => array_column(array_filter($h, fn ($r) => $r['stage'] === 'memorise'), 'title')],
            'missions' => DB::all('SELECT m.title, m.icon FROM mission_awards w JOIN missions m ON m.id = w.mission_id
                 WHERE w.family_id = ? AND w.child_id = ? AND w.completed_on BETWEEN ? AND ? ORDER BY w.completed_on', $args),
            'badges' => array_values(array_map(fn ($b) => ['icon' => $b['icon'], 'name' => $b['name'], 'level' => Badges::LEVELS[$b['level']] ?? ''], $badges)),
        ];
    }

    /** Rekod mentah untuk Excel. Uzur dan tidak berkenaan sengaja ditinggalkan, begitu juga nota anak. */
    public static function records(int $childId, string $from, string $to): array
    {
        return DB::all('SELECT l.log_date, d.name AS domain, a.name AS activity, l.quantity, a.unit_label, l.status
             FROM activity_logs l JOIN activities a ON a.id = l.activity_id JOIN domains d ON d.id = a.domain_id
             WHERE l.child_id = ? AND l.log_date BETWEEN ? AND ? AND l.status NOT IN ("excused", "na") ORDER BY l.log_date, d.sort_order, a.sort_order, l.id',
            [$childId, $from, $to]);
    }

    /** Kata-kata untuk anak mengikut perubahannya sendiri. */
    public static function cheer(array $r): string
    {
        return match (true) {
            $r['pct'] === null => 'Rekodkan amalan kamu, dan perjalananmu akan muncul di sini.',
            $r['delta'] === null => 'Ini permulaan perjalanan kamu. Sedikit tetapi berterusan.',
            $r['delta'] >= 3 => 'MasyaAllah, kamu lebih baik daripada diri kamu yang dahulu!',
            $r['delta'] > -3 => 'Alhamdulillah, kamu istiqamah. Teruskan!',
            default => 'Kadang-kadang kita penat, dan itu tidak mengapa. Pilih satu amalan dan mulakan semula hari ini.',
        };
    }
}
