<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Audit;
use App\Support\Sql as DB;
use RuntimeException;

/**
 * Lencana: pengiktirafan sahsiah oleh ibu bapa, dan lencana automatik daripada rekod amalan.
 *
 * Prinsip:
 *  - Lencana tidak mengubah XP atau GP, dan adik-beradik tidak dibandingkan.
 *  - Lencana sahsiah tidak ditarik balik: ia dimalapkan, kemudian boleh dihidupkan semula pada tahap yang sama.
 *  - Keadaan semasa = peristiwa terakhir dalam badge_events, jadi "batal" hanya memadam langkah terakhir yang tersilap.
 *  - Lencana automatik ialah pencapaian yang telah berlaku, jadi ia tidak malap.
 */
final class Badges
{
    public const LEVELS = [1 => 'Gangsa', 2 => 'Perak', 3 => 'Emas'];

    public const ACTIONS = ['give' => 'Diberi', 'up' => 'Naik tahap', 'dim' => 'Menjadi malap', 'revive' => 'Bersinar semula', 'auto' => 'Dicapai'];

    /** Lencana sahsiah sedia ada: kod => [ikon, nama, maksud]. Jangan tukar kod yang telah digunakan. */
    public const TRAITS = [
        'berani' => ['🦁', 'Keberanian', 'Berani melakukan perkara yang betul walaupun berasa takut'],
        'jujur' => ['💎', 'Kejujuran', 'Bercakap benar walaupun sukar'],
        'amanah' => ['🗝️', 'Amanah', 'Menjaga kepercayaan dan menunaikan janji'],
        'sabar' => ['⛰️', 'Kesabaran', 'Tenang ketika menunggu, diuji atau marah'],
        'disiplin' => ['⏰', 'Disiplin', 'Melakukan perkara pada masanya tanpa disuruh'],
        'tekun' => ['🧗', 'Tidak Putus Asa', 'Terus mencuba walaupun gagal'],
        'ringan' => ['🫶', 'Ringan Tulang', 'Membantu orang lain tanpa diminta'],
        'pemurah' => ['💝', 'Pemurah', 'Suka berkongsi dan memberi'],
        'pemaaf' => ['🕊️', 'Pemaaf', 'Memaafkan dan mudah berdamai'],
        'santun' => ['🌸', 'Santun', 'Lembut tutur kata dan beradab dengan orang lain'],
        'syukur' => ['🌻', 'Bersyukur', 'Menghargai nikmat dan tidak merungut'],
        'berdikari' => ['🚀', 'Berdikari', 'Mengurus diri sendiri dengan baik'],
    ];

    /** Lencana automatik: kod => [ikon, nama, syarat, unit, [Gangsa, Perak, Emas]]. Pengiraan dalam stats(). */
    public const AUTO = [
        'a_subuh' => ['🌅', 'Pejuang Subuh', 'Solat Subuh setiap hari berturut-turut', 'hari', [7, 30, 100]],
        'a_quran' => ['📖', 'Sahabat al-Quran', 'Bilangan hari bersama al-Quran', 'hari', [30, 100, 300]],
        'a_hafaz' => ['🧠', 'Huffaz Junior', 'Bilangan hari mencapai sasaran hafazan', 'hari', [10, 50, 150]],
        'a_rumah' => ['🏠', 'Pembantu Hebat', 'Tugasan rumah yang diselesaikan', 'tugasan', [50, 150, 400]],
        'a_ilmu' => ['📚', 'Pencinta Ilmu', 'Buku berbeza yang dibaca dan diceritakan', 'buku', [10, 25, 50]],
        'a_mulia' => ['❤️', 'Hati Mulia', 'Aktiviti kebajikan yang dilakukan', 'aktiviti', [20, 60, 150]],
        'a_istiqamah' => ['🔥', 'Istiqamah', 'Mencapai sasaran harian berturut-turut', 'hari', [30, 60, 100]],
        'a_digital' => ['📵', 'Bijak Digital', 'Mematuhi had masa peranti berturut-turut', 'hari', [14, 30, 60]],
        'a_ramadan' => ['🌙', 'Wira Ramadan', 'Menyelesaikan misi Ramadan yang disahkan oleh ayah atau ibu', 'Ramadan', [1, 2, 3]],
        'a_bintang' => ['🏆', 'Bintang Keluarga', 'Purata sebulan mencapai sasaran diri sendiri', 'bulan', [1, 3, 6]],
    ];

    /** Pembetulan rekod boleh menarik semula lencana automatik dalam tempoh ini sahaja; selepas itu ia kekal. */
    private const CORRECTION_DAYS = 7;

    /** Hari ke belakang bagi pengiraan yang memerlukan peratus harian (6 bulan penuh + bulan semasa). */
    private const LOOKBACK = 215;

    // ================== Takrifan ==================

    private static function def(string $code, string $type, string $icon, string $name, ?string $desc): array
    {
        return ['code' => $code, 'type' => $type, 'icon' => $icon, 'name' => $name, 'desc' => $desc];
    }

    /** Lencana yang boleh diberi oleh ibu bapa: set sedia dan ciptaan keluarga. */
    public static function givable(int $familyId): array
    {
        return array_filter(self::defs($familyId), fn ($d) => $d['type'] === 'trait' || ($d['type'] === 'custom' && $d['is_active']));
    }

    /** Semua takrifan mengikut kod, termasuk lencana keluarga yang telah disembunyikan (untuk sejarah). */
    public static function defs(int $familyId): array
    {
        $out = [];
        foreach (self::custom($familyId) as $b) {
            $out['k' . $b['id']] = self::def('k' . $b['id'], 'custom', $b['icon'], $b['name'], $b['description']) + ['is_active' => (bool) $b['is_active']];
        }
        foreach (self::TRAITS as $k => [$icon, $name, $desc]) {
            $out[$k] = self::def($k, 'trait', $icon, $name, $desc);
        }
        foreach (self::AUTO as $k => [$icon, $name, $desc]) {
            $out[$k] = self::def($k, 'auto', $icon, $name, $desc);
        }
        return $out;
    }

    public static function custom(int $familyId): array
    {
        return DB::all('SELECT * FROM badges WHERE family_id = ? ORDER BY is_active DESC, id', [$familyId]);
    }

    public static function saveCustom(int $familyId, int $parentId, array $d, ?int $id = null): int
    {
        $data = ['name' => $d['name'], 'icon' => $d['icon'], 'description' => $d['description'] ?? null];
        if ($id) {
            self::requireCustom($familyId, $id);
            DB::update('badges', $data, 'id = :id', ['id' => $id]);
        } else {
            $id = DB::insert('badges', $data + ['family_id' => $familyId, 'created_by' => $parentId]);
        }
        Audit::log('badge.define', 'badge', $id);
        return $id;
    }

    public static function requireCustom(int $familyId, int $id): array
    {
        return DB::one('SELECT * FROM badges WHERE id = ? AND family_id = ?', [$id, $familyId])
            ?? throw new RuntimeException('Lencana tidak dijumpai.');
    }

    /** Padam lencana ciptaan. Jika pernah diberi, ia hanya disembunyikan supaya anak tidak kehilangan lencananya. */
    public static function removeCustom(int $familyId, int $id): bool
    {
        self::requireCustom($familyId, $id);
        $used = DB::value('SELECT id FROM badge_events WHERE family_id = ? AND code = ? LIMIT 1', [$familyId, 'k' . $id]) !== null;
        if ($used) {
            DB::update('badges', ['is_active' => 0], 'id = :id', ['id' => $id]);
        } else {
            DB::run('DELETE FROM badges WHERE id = ?', [$id]);
        }
        Audit::log($used ? 'badge.hide' : 'badge.delete', 'badge', $id);
        return !$used;
    }

    public static function restoreCustom(int $familyId, int $id): void
    {
        self::requireCustom($familyId, $id);
        DB::update('badges', ['is_active' => 1], 'id = :id', ['id' => $id]);
        Audit::log('badge.unhide', 'badge', $id);
    }

    // ================== Lencana anak ==================

    /**
     * Lencana yang dimiliki, mengikut anak kemudian kod. Setiap satu: takrifan + level, dim, events (lama → baharu).
     * @return array<int,array<string,array>>
     */
    public static function owned(int $familyId, ?int $childId = null): array
    {
        $defs = self::defs($familyId);
        $out = [];
        foreach (DB::all(
            'SELECT e.*, u.name AS by_name FROM badge_events e LEFT JOIN users u ON u.id = e.created_by
             WHERE e.family_id = ?' . ($childId === null ? '' : ' AND e.child_id = ?') . ' ORDER BY e.id',
            $childId === null ? [$familyId] : [$familyId, $childId]
        ) as $e) {
            if (!isset($defs[$e['code']])) {
                continue;
            }
            $b = &$out[(int) $e['child_id']][$e['code']];
            $b ??= $defs[$e['code']] + ['events' => []];
            $b['events'][] = $e;
            $b['level'] = (int) $e['level'];
            $b['dim'] = $e['action'] === 'dim';
            $b['at'] = $e['created_at'];
            unset($b);
        }
        // Terbaharu dahulu; lencana malap di belakang
        foreach ($out as &$list) {
            uasort($list, fn ($a, $b) => [$a['dim'], end($b['events'])['id']] <=> [$b['dim'], end($a['events'])['id']]);
        }
        return $out;
    }

    public static function forChild(int $familyId, int $childId): array
    {
        return self::owned($familyId, $childId)[$childId] ?? [];
    }

    /** Berita baik beberapa hari terakhir untuk halaman utama anak. Lencana malap tidak disebut di sini kerana skrin mungkin dilihat adik-beradik. */
    public static function news(int $familyId, int $childId, int $days = 3): array
    {
        $since = date('Y-m-d H:i:s', strtotime("-$days days"));
        return array_filter(self::forChild($familyId, $childId), fn ($b) => !$b['dim'] && $b['at'] >= $since);
    }

    private static function lock(int $childId): void
    {
        DB::one('SELECT user_id FROM child_profiles WHERE user_id = ? FOR UPDATE', [$childId]);
    }

    private static function last(int $childId, string $code): ?array
    {
        return DB::one('SELECT * FROM badge_events WHERE child_id = ? AND code = ? ORDER BY id DESC LIMIT 1', [$childId, $code]);
    }

    private static function add(int $familyId, int $childId, string $code, string $action, int $level, ?string $note, ?int $by): int
    {
        return DB::insert('badge_events', [
            'family_id' => $familyId, 'child_id' => $childId, 'code' => $code, 'action' => $action, 'level' => $level,
            'note' => $note ? mb_substr($note, 0, 255) : null, 'created_by' => $by,
        ]);
    }

    /** Beri lencana baharu (bermula pada Gangsa) kepada seorang anak atau lebih. */
    public static function give(int $familyId, int $parentId, array $childIds, string $code, string $story): void
    {
        if (!isset(self::givable($familyId)[$code])) {
            throw new RuntimeException('Sila pilih lencana daripada senarai.');
        }
        DB::transaction(function () use ($familyId, $parentId, $childIds, $code, $story) {
            $childIds = array_unique(array_map('intval', $childIds));
            sort($childIds);
            foreach ($childIds as $cid) {
                $child = FamilyService::child($familyId, $cid) ?? throw new RuntimeException('Anak tidak dijumpai.');
                self::lock($cid);
                if (self::last($cid, $code)) {
                    throw new RuntimeException("{$child['name']} sudah memiliki lencana ini. Buka lencananya untuk menaikkan tahap atau menghidupkannya semula.");
                }
                $id = self::add($familyId, $cid, $code, 'give', 1, $story, $parentId);
                Audit::log('badge.give', 'badge_event', $id, ['child' => $cid, 'code' => $code]);
            }
        });
    }

    /** Ubah lencana sahsiah: 'up' (naik tahap), 'dim' (malapkan) atau 'revive' (hidupkan semula pada tahap yang sama). */
    public static function change(int $familyId, int $parentId, int $childId, string $code, string $action, string $note): void
    {
        DB::transaction(function () use ($familyId, $parentId, $childId, $code, $action, $note) {
            $e = self::lockedLast($familyId, $childId, $code);
            $dim = $e['action'] === 'dim';
            $level = (int) $e['level'];
            $ok = match ($action) {
                'up' => !$dim && $level < 3,
                'dim' => !$dim,
                'revive' => $dim,
                default => false,
            };
            if (!$ok) {
                throw new RuntimeException('Keadaan lencana ini telah berubah. Sila semak semula.');
            }
            $id = self::add($familyId, $childId, $code, $action, $action === 'up' ? $level + 1 : $level, $note, $parentId);
            Audit::log('badge.' . $action, 'badge_event', $id, ['child' => $childId, 'code' => $code]);
        });
    }

    /**
     * Batalkan langkah terakhir yang tersilap. Jika itu pemberian pertama, lencana hilang sepenuhnya.
     * @param int $eventId langkah yang dilihat oleh ibu bapa, supaya dua kali tekan tidak membatalkan dua langkah
     * @return bool benar jika anak masih memiliki lencana ini
     */
    public static function undo(int $familyId, int $childId, string $code, int $eventId): bool
    {
        return DB::transaction(function () use ($familyId, $childId, $code, $eventId) {
            $e = self::lockedLast($familyId, $childId, $code);
            if ((int) $e['id'] !== $eventId) {
                throw new RuntimeException('Keadaan lencana ini telah berubah. Sila semak semula.');
            }
            DB::run('DELETE FROM badge_events WHERE id = ?', [$eventId]);
            Audit::log('badge.undo', 'badge_event', $eventId, ['child' => $childId, 'code' => $code, 'action' => $e['action']]);
            return self::last($childId, $code) !== null;
        });
    }

    private static function lockedLast(int $familyId, int $childId, string $code): array
    {
        if (!FamilyService::child($familyId, $childId) || isset(self::AUTO[$code])) {
            throw new RuntimeException('Lencana tidak dijumpai.');
        }
        self::lock($childId);
        return self::last($childId, $code) ?? throw new RuntimeException('Lencana tidak dijumpai.');
    }

    // ================== Lencana automatik ==================

    /** Tahap (0 = belum) bagi nilai tertentu. */
    public static function autoLevel(string $code, int $value): int
    {
        return count(array_filter(self::AUTO[$code][4], fn ($min) => $value >= $min));
    }

    /** Kemajuan setiap lencana automatik daripada rekod amalan yang telah diterima. Baca sahaja. */
    public static function stats(int $familyId, int $childId): array
    {
        // Rantaian harian: Subuh dan disiplin digital
        $runs = [];
        foreach (DB::all(
            "SELECT IF(d.code = 'digital', 'a_digital', 'a_subuh') AS k, l.log_date,
                    MAX(l.status = 'done') AS done, MAX(l.status IN ('excused', 'na')) AS skip
             FROM activity_logs l JOIN activities a ON a.id = l.activity_id JOIN domains d ON d.id = a.domain_id
             WHERE l.child_id = ? AND a.kind = 'scheduled' AND (d.code = 'digital' OR (d.code = 'ibadah' AND a.name LIKE '%subuh%'))
             GROUP BY k, l.log_date ORDER BY l.log_date",
            [$childId]
        ) as $r) {
            $runs[$r['k']][$r['log_date']] = $r['done'] ? true : ($r['skip'] ? null : false);
        }
        // Hari yang amalan itu tidak dijadualkan tidak memutuskan rantaian
        $masks = [];
        foreach (DB::all(
            "SELECT IF(d.code = 'digital', 'a_digital', 'a_subuh') AS k, BIT_OR(s.days_mask) AS mask
             FROM activity_assignments s JOIN activities a ON a.id = s.activity_id JOIN domains d ON d.id = a.domain_id
             WHERE s.child_id = ? AND s.is_active = 1 AND a.is_active = 1 AND a.kind = 'scheduled'
               AND (d.code = 'digital' OR (d.code = 'ibadah' AND a.name LIKE '%subuh%')) GROUP BY k",
            [$childId]
        ) as $r) {
            $masks[$r['k']] = (int) $r['mask'];
        }

        $sum = DB::one(
            "SELECT COUNT(DISTINCT IF(d.code = 'quran', l.log_date, NULL)) AS quran,
                    COUNT(DISTINCT IF(d.code = 'quran' AND l.status = 'done' AND a.name LIKE '%hafaz%' AND a.name NOT LIKE '%murajaah%', l.log_date, NULL)) AS hafaz,
                    COALESCE(SUM(IF(d.code = 'tanggungjawab' AND l.status = 'done', IF(a.kind = 'repeatable', l.quantity, 1), 0)), 0) AS rumah,
                    COALESCE(SUM(d.code = 'kebajikan' AND l.status = 'done'), 0) AS mulia,
                    COUNT(DISTINCT IF(a.form_type = 'reading', NULLIF(LOWER(TRIM(JSON_VALUE(l.details, '$.fields.tajuk'))), ''), NULL)) AS ilmu
             FROM activity_logs l JOIN activities a ON a.id = l.activity_id JOIN domains d ON d.id = a.domain_id
             WHERE l.child_id = ? AND l.status IN ('done', 'partial')",
            [$childId]
        );

        $threshold = Settings::int($familyId, 'streak_threshold');
        $days = Progress::range($childId, date('Y-m-d', strtotime('-' . self::LOOKBACK . ' days')), today_str());
        $months = [];
        foreach ($days as $date => $pct) {
            if ($pct !== null && substr($date, 0, 7) < date('Y-m')) {
                $months[substr($date, 0, 7)][] = $pct;
            }
        }
        // Sebulan dikira hanya jika sekurang-kurangnya 20 hari mempunyai amalan berkenaan
        $good = array_filter($months, fn ($m) => count($m) >= 20 && array_sum($m) / count($m) >= $threshold);

        return [
            'a_subuh' => self::longestRun($runs['a_subuh'] ?? [], $masks['a_subuh'] ?? 127),
            'a_quran' => (int) $sum['quran'],
            'a_hafaz' => (int) $sum['hafaz'],
            'a_rumah' => (int) $sum['rumah'],
            'a_ilmu' => (int) $sum['ilmu'],
            'a_mulia' => (int) $sum['mulia'],
            'a_istiqamah' => self::longestRun(array_map(fn ($p) => $p === null ? null : $p >= $threshold, $days), 127),
            'a_digital' => self::longestRun($runs['a_digital'] ?? [], $masks['a_digital'] ?? 127),
            'a_ramadan' => Missions::ramadanCount($childId),
            'a_bintang' => count($good),
        ];
    }

    /** Rantaian terpanjang. true = berjaya, null = dikecualikan (tidak memutuskan), false atau tiada rekod = putus. */
    private static function longestRun(array $days, int $mask): int
    {
        $best = $run = 0;
        $prev = null;
        foreach ($days as $date => $ok) {
            for ($t = $prev === null ? null : strtotime($prev . ' +1 day'); $t !== null && date('Y-m-d', $t) < $date; $t = strtotime('+1 day', $t)) {
                if ($mask & day_bit(date('Y-m-d', $t))) {
                    $run = 0;
                    break;
                }
            }
            $run = $ok === null ? $run : ($ok ? $run + 1 : 0);
            $best = max($best, $run);
            $prev = $date;
        }
        return $best;
    }

    /**
     * Selaraskan lencana automatik dengan rekod amalan. Dipanggil setiap kali rekod berubah (Tracker::refreshDay)
     * dan apabila ibu bapa membuka halaman lencana, supaya rekod lama turut dikira.
     */
    public static function sync(int $familyId, int $childId): void
    {
        $have = array_column(DB::all(
            "SELECT code, MAX(level) AS level FROM badge_events WHERE child_id = ? AND action = 'auto' GROUP BY code", [$childId]
        ), 'level', 'code');
        foreach (self::stats($familyId, $childId) as $code => $value) {
            $level = self::autoLevel($code, $value);
            $cur = (int) ($have[$code] ?? 0);
            if ($level > $cur) {
                DB::transaction(function () use ($familyId, $childId, $code, $level) {
                    self::lock($childId);
                    if ((int) (self::last($childId, $code)['level'] ?? 0) < $level) {
                        self::add($familyId, $childId, $code, 'auto', $level, null, null);
                    }
                });
            } elseif ($level < $cur) {
                DB::run("DELETE FROM badge_events WHERE child_id = ? AND code = ? AND action = 'auto' AND level > ? AND created_at >= ?",
                    [$childId, $code, $level, date('Y-m-d H:i:s', strtotime('-' . self::CORRECTION_DAYS . ' days'))]);
            }
        }
    }

    /** Lencana automatik untuk halaman anak: tahap dimiliki, nilai semasa dan sasaran seterusnya (null jika Emas). */
    public static function autoProgress(int $familyId, int $childId, array $owned): array
    {
        $out = [];
        foreach (self::stats($familyId, $childId) as $code => $value) {
            [$icon, $name, $desc, $unit, $steps] = self::AUTO[$code];
            $level = $owned[$code]['level'] ?? 0;
            $next = $steps[$level] ?? null;
            $out[$code] = self::def($code, 'auto', $icon, $name, $desc) + [
                'unit' => $unit, 'level' => $level, 'dim' => false, 'value' => $value, 'next' => $next,
                'pct' => $next ? min(100, (int) floor($value / $next * 100)) : 100, 'at' => $owned[$code]['at'] ?? null,
            ];
        }
        return $out;
    }
}
