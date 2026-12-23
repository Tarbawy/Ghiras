<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Sql as DB;

/** Jurnal anak: himpunan butiran amalan (kosa kata, bacaan, ulang kaji, al-Quran) daripada rekod sedia ada. */
final class Journal
{
    public const PER_PAGE = 30;

    public static function types(): array
    {
        return array_filter(ActivityForms::TYPES, fn ($t) => isset($t['journal']));
    }

    /** @return array{entries:array,more:bool} */
    public static function entries(int $childId, string $type, int $page = 1): array
    {
        $rows = DB::all(
            'SELECT l.id, l.log_date, l.status, l.note, l.details, l.photo_path, l.quantity, a.name AS activity, a.icon
             FROM activity_logs l JOIN activities a ON a.id = l.activity_id
             WHERE l.child_id = ? AND l.status IN ("done", "partial", "pending") AND JSON_VALUE(l.details, "$.type") = ?
             ORDER BY l.log_date DESC, l.id DESC LIMIT ' . (self::PER_PAGE + 1) . ' OFFSET ' . ((max(1, $page) - 1) * self::PER_PAGE),
            [$childId, $type]
        );
        $more = count($rows) > self::PER_PAGE;
        $rows = array_slice($rows, 0, self::PER_PAGE);
        foreach ($rows as &$r) {
            $r['details'] = ActivityForms::decode($r['details']);
        }
        return ['entries' => $rows, 'more' => $more];
    }

    /** Bilangan rekod mengikut jenis. */
    public static function counts(int $childId): array
    {
        $out = array_fill_keys(array_keys(self::types()), 0);
        foreach (DB::all('SELECT JSON_VALUE(details, "$.type") AS t, COUNT(*) AS n FROM activity_logs
             WHERE child_id = ? AND details IS NOT NULL AND status IN ("done", "partial", "pending") GROUP BY t', [$childId]) as $r) {
            if (isset($out[$r['t']])) {
                $out[$r['t']] = (int) $r['n'];
            }
        }
        return $out;
    }
}
