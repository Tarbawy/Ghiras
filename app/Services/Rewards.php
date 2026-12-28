<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Audit;
use App\Support\Sql as DB;
use RuntimeException;

/**
 * Thawab: sasaran ganjaran perseorangan dan kumpulan.
 *
 * Prinsip:
 *  - Ganjaran ialah penghargaan atas usaha: GP dan XP tidak ditolak apabila ganjaran diterima.
 *  - GP dikira pada tarikh amalan itu dilakukan (log_date), bukan tarikh ia direkod atau disahkan.
 *  - Secara lalai potongan tidak memadamkan usaha: hanya GP yang diperoleh dikira.
 *  - Pencapaian dikira terus daripada lejar setiap kali dipaparkan; hanya penyerahan disimpan (reward_awards).
 *  - Anak hanya melihat kemajuannya sendiri dan jumlah kumpulan, bukan perbandingan adik-beradik.
 */
final class Rewards
{
    public const PERIODS = ['week' => 'Seminggu', 'month' => 'Sebulan', 'days' => 'Bilangan hari', 'date' => 'Hingga tarikh'];

    /** Tempoh yang tamat lebih lama daripada ini tidak lagi dikira (kecuali yang telah diserahkan). */
    public const HISTORY_DAYS = 180;

    /** Cadangan ganjaran: utamakan masa bersama, pilihan dan pengalaman berbanding barangan. */
    public const IDEAS = [
        'individual' => [
            ['🥰', 'Masa istimewa berdua dengan ayah atau ibu'],
            ['🍽️', 'Pilih menu makan malam keluarga'],
            ['📚', 'Sebuah buku pilihan sendiri'],
            ['🚲', 'Pilih aktiviti petang hujung minggu'],
            ['🎨', 'Set alat hobi yang diminati'],
            ['🌙', 'Tidur lewat 30 minit pada malam cuti'],
        ],
        'group' => [
            ['🧺', 'Berkelah sekeluarga'],
            ['🎬', 'Malam filem keluarga'],
            ['⛺', 'Berkhemah di ruang tamu'],
            ['🗺️', 'Anak-anak pilih destinasi hujung minggu'],
            ['🍕', 'Masak piza bersama-sama'],
            ['🤲', 'Pilih tempat untuk bersedekah bersama'],
        ],
    ];

    // ================== Tempoh ==================

    /** Tempoh ke-$i (bermula 0) bagi sasaran: [mula, tamat]. */
    public static function period(array $g, int $i = 0): array
    {
        $start = \Carbon\CarbonImmutable::parse($g['starts_on']);
        if ($g['period'] === 'date') {
            return [$start->toDateString(), $g['ends_on']];
        }
        // Bulan dikira daripada tarikh mula asal supaya 31 Jan → 28 Feb → 31 Mac tidak teranjak
        $at = fn (int $n) => $g['period'] === 'month'
            ? $start->addMonthsNoOverflow($n)
            : $start->addDays($n * ($g['period'] === 'week' ? 7 : max(1, (int) $g['days'])));
        return [$at($i)->toDateString(), $at($i + 1)->subDay()->toDateString()];
    }

    /** Semua tempoh yang masih relevan, termasuk tempoh akan datang jika sasaran belum bermula. */
    public static function periods(array $g): array
    {
        $last = min(today_str(), $g['stopped_on'] ?? today_str());
        $old = date('Y-m-d', strtotime('-' . self::HISTORY_DAYS . ' days'));
        $out = [];
        for ($i = 0; ; $i++) {
            [$s, $e] = self::period($g, $i);
            if ($i > 0 && $s > $last) {
                break;
            }
            if ($e >= $old) {
                $out[] = [$s, $e];
            }
            if (!$g['is_recurring'] || $g['period'] === 'date') {
                break;
            }
        }
        return $out;
    }

    // ================== GP ==================

    /**
     * GP harian setiap anak mengikut tarikh amalan.
     * @return array<int,array<string,array{earned:int,net:int}>> anak => tarikh => GP
     */
    public static function dailyGp(int $familyId, string $from): array
    {
        // GP daripada permainan bersama tidak dikira: sasaran ganjaran dicapai melalui amalan.
        // Tarikh amalan tidak pernah lewat daripada tarikh transaksi, jadi created_at >= $from sudah memadai.
        // Transaksi bagi log yang telah dipadam atau misi yang dibatalkan berjumlah sifar dan diabaikan (tarikh NULL).
        $rows = DB::all(
            "SELECT child_id, d, SUM(IF(source IN ('deduction','restore'), 0, gp)) AS earned, SUM(gp) AS net
             FROM (
                SELECT t.child_id, t.source, t.gp,
                       CASE
                         WHEN t.ref_key LIKE 'log:%' THEN l.log_date
                         WHEN t.ref_key LIKE 'daily:%' OR t.ref_key LIKE 'streak7:%' OR t.ref_key LIKE 'streak30:%'
                              THEN CAST(SUBSTRING_INDEX(t.ref_key, ':', -1) AS DATE)
                         WHEN t.ref_key LIKE 'mission:%' THEN w.completed_on
                         WHEN t.ref_key LIKE 'restore:%' OR t.ref_key LIKE 'cancel:%' THEN COALESCE(DATE(o.created_at), DATE(t.created_at))
                         ELSE DATE(t.created_at)
                       END AS d
                FROM point_transactions t
                LEFT JOIN activity_logs l ON t.ref_key LIKE 'log:%' AND l.id = CAST(SUBSTRING(t.ref_key, 5) AS UNSIGNED)
                LEFT JOIN point_transactions o ON (t.ref_key LIKE 'restore:%' OR t.ref_key LIKE 'cancel:%') AND o.child_id = t.child_id
                     AND o.id = CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(t.ref_key, ':', 2), ':', -1) AS UNSIGNED)
                LEFT JOIN mission_awards w ON t.ref_key LIKE 'mission:%' AND w.child_id = t.child_id
                     AND w.mission_id = CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(t.ref_key, ':', 2), ':', -1) AS UNSIGNED)
                WHERE t.family_id = ? AND t.created_at >= ? AND t.source NOT IN ('redeem', 'game')
             ) x
             WHERE d IS NOT NULL AND d >= ? GROUP BY child_id, d",
            [$familyId, $from . ' 00:00:00', $from]
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['child_id']][$r['d']] = ['earned' => (int) $r['earned'], 'net' => (int) $r['net']];
        }
        return $out;
    }

    private static function sum(array $days, string $from, string $to, bool $net): int
    {
        $n = 0;
        foreach ($days as $d => $v) {
            if ($d >= $from && $d <= $to) {
                $n += $v[$net ? 'net' : 'earned'];
            }
        }
        return max(0, $n);
    }

    /** Purata GP seminggu setiap anak (4 minggu lengkap terakhir) sebagai panduan menetapkan sasaran. */
    public static function weeklyAverage(int $familyId): array
    {
        $from = date('Y-m-d', strtotime('-28 days'));
        $to = date('Y-m-d', strtotime('-1 day'));
        $out = [];
        foreach (self::dailyGp($familyId, $from) as $cid => $days) {
            // Anak yang baru bermula: bahagi dengan bilangan hari sejak rekod pertama, sekurang-kurangnya seminggu
            $n = max(7, (int) round((strtotime($to) - strtotime(min(array_keys($days)))) / 86400) + 1);
            $out[$cid] = (int) round(self::sum($days, $from, $to, false) / $n * 7);
        }
        return $out;
    }

    // ================== Papan ganjaran ==================

    public static function goal(int $familyId, int $id): ?array
    {
        $g = DB::one('SELECT * FROM reward_goals WHERE id = ? AND family_id = ?', [$id, $familyId]);
        return $g ? self::withMembers([$g])[0] : null;
    }

    private static function withMembers(array $goals): array
    {
        if (!$goals) {
            return [];
        }
        $in = implode(',', array_map(fn ($g) => (int) $g['id'], $goals));
        $by = [];
        foreach (DB::all("SELECT gc.goal_id, gc.child_id, gc.target_gp, u.name, u.avatar, u.is_active
                          FROM reward_goal_children gc JOIN users u ON u.id = gc.child_id
                          JOIN child_profiles cp ON cp.user_id = u.id
                          WHERE gc.goal_id IN ($in) ORDER BY cp.sort_order, cp.birth_date, u.id") as $m) {
            $by[$m['goal_id']][(int) $m['child_id']] = $m;
        }
        return array_map(fn ($g) => $g + ['members' => $by[$g['id']] ?? []], $goals);
    }

    public static function awardKey(int $goalId, ?int $childId, string $start): string
    {
        return $goalId . ':' . ($childId ?? 0) . ':' . $start;
    }

    /**
     * Semua unit ganjaran keluarga mengikut keadaan. Satu unit = satu sasaran × satu tempoh × (seorang anak | kumpulan).
     * @return array{upcoming:array,running:array,waiting:array,missed:array} 'waiting' = tercapai, belum diserahkan
     */
    public static function board(int $familyId, ?int $childId = null): array
    {
        $out = ['upcoming' => [], 'running' => [], 'waiting' => [], 'missed' => []];
        $goals = self::withMembers(DB::all('SELECT * FROM reward_goals WHERE family_id = ? ORDER BY id DESC', [$familyId]));
        $goals = array_filter($goals, fn ($g) => $childId === null || isset($g['members'][$childId]));
        $plan = [];
        $from = today_str();
        foreach ($goals as $g) {
            foreach (self::periods($g) as $p) {
                $plan[] = [$g, $p];
                $from = min($from, $p[0]);
            }
        }
        if (!$plan) {
            return $out;
        }
        $given = array_flip(array_column(DB::all('SELECT award_key FROM reward_awards WHERE family_id = ?', [$familyId]), 'award_key'));
        $gp = self::dailyGp($familyId, $from);
        foreach ($plan as [$g, $p]) {
            $who = $g['scope'] === 'group' ? [null] : ($childId !== null ? [$childId] : array_keys($g['members']));
            foreach ($who as $cid) {
                if ($cid !== null && !$g['members'][$cid]['is_active']) {
                    continue;
                }
                if (isset($given[self::awardKey((int) $g['id'], $cid, $p[0])])) {
                    continue;
                }
                $u = self::unit($g, $p, $cid, $gp);
                $state = match (true) {
                    $p[0] > today_str() => $g['stopped_on'] ? null : 'upcoming',
                    $u['achieved'] => 'waiting',
                    $p[1] < today_str() && (!$g['stopped_on'] || $p[1] < $g['stopped_on']) => 'missed',
                    $g['stopped_on'] !== null => null,
                    default => 'running',
                };
                if ($state) {
                    $out[$state][] = $u;
                }
            }
        }
        usort($out['running'], fn ($a, $b) => $a['end'] <=> $b['end']);
        usort($out['waiting'], fn ($a, $b) => $a['end'] <=> $b['end']);
        usort($out['missed'], fn ($a, $b) => $b['end'] <=> $a['end']);
        return $out;
    }

    /** Kemajuan satu unit. */
    private static function unit(array $g, array $p, ?int $childId, array $gp): array
    {
        $net = (bool) $g['count_deductions'];
        // Sasaran yang dihentikan: kira setakat hari ia dihentikan sahaja
        $to = min($p[1], $g['stopped_on'] ?? $p[1]);
        $each = [];
        foreach ($childId === null ? array_keys($g['members']) : [$childId] as $cid) {
            $each[$cid] = self::sum($gp[$cid] ?? [], $p[0], $to, $net);
        }
        $total = array_sum($each);
        $target = (int) ($childId !== null ? ($g['members'][$childId]['target_gp'] ?? $g['target_gp']) : $g['target_gp']);
        $min = $childId === null ? (int) $g['min_each'] : 0;
        // Anak yang dinyahaktifkan tidak menghalang kumpulan mencapai syarat minimum
        $short = array_keys(array_filter($each, fn ($v, $cid) => $v < $min && $g['members'][$cid]['is_active'], ARRAY_FILTER_USE_BOTH));
        return [
            'goal' => $g, 'child_id' => $childId, 'child' => $childId !== null ? $g['members'][$childId] : null,
            'start' => $p[0], 'end' => $p[1], 'gp' => $total, 'target' => $target, 'each' => $each, 'min' => $min, 'short' => $short,
            'pct' => min(100, (int) floor($total / max(1, $target) * 100)),
            'achieved' => $target > 0 && $total >= $target && !$short,
            'days_left' => (int) round((strtotime($p[1]) - strtotime(today_str())) / 86400),
        ];
    }

    public static function given(int $familyId, ?int $childId = null, int $limit = 30): array
    {
        return DB::all(
            'SELECT w.*, g.title, g.reward, g.icon, g.scope, u.name AS child, u.avatar
             FROM reward_awards w JOIN reward_goals g ON g.id = w.goal_id LEFT JOIN users u ON u.id = w.child_id
             WHERE w.family_id = ?' . ($childId === null ? '' : ' AND (w.child_id = ? OR (w.child_id IS NULL AND EXISTS
                (SELECT 1 FROM reward_goal_children gc WHERE gc.goal_id = w.goal_id AND gc.child_id = ?)))') .
            ' ORDER BY w.id DESC LIMIT ' . $limit,
            $childId === null ? [$familyId] : [$familyId, $childId, $childId]
        );
    }

    // ================== Urus sasaran ==================

    /** Syarat dikunci selepas tempoh pertama tamat atau ada ganjaran diserahkan: janji kepada anak tidak diubah di tengah jalan. */
    public static function locked(array $g): bool
    {
        return self::period($g)[1] < today_str() || DB::value('SELECT id FROM reward_awards WHERE goal_id = ? LIMIT 1', [$g['id']]) !== null;
    }

    /**
     * @param array $d medan borang yang telah disahkan
     * @param array<int,?int> $children anak => sasaran khas (null = sasaran lalai)
     */
    public static function save(int $familyId, int $parentId, array $d, array $children, ?array $goal = null): int
    {
        $text = ['title' => $d['title'], 'reward' => $d['reward'], 'icon' => $d['icon'] ?: '🎁', 'note' => $d['note'] ?? null];
        if ($goal && self::locked($goal)) {
            DB::update('reward_goals', $text, 'id = :id', ['id' => $goal['id']]);
            Audit::log('reward.update', 'reward_goal', (int) $goal['id']);
            return (int) $goal['id'];
        }
        $group = $d['scope'] === 'group';
        foreach (array_keys($children) as $cid) {
            if (!FamilyService::child($familyId, $cid)) {
                throw new RuntimeException('Anak tidak dijumpai.');
            }
        }
        if (count($children) < ($group ? 2 : 1)) {
            throw new RuntimeException($group ? 'Ganjaran kumpulan memerlukan sekurang-kurangnya dua orang anak.' : 'Sila pilih sekurang-kurangnya seorang anak.');
        }
        $min = $group && !empty($d['min_each']) ? (int) $d['min_each'] : null;
        if ($min && $min * count($children) > (int) $d['target_gp']) {
            throw new RuntimeException('Sumbangan minimum setiap anak melebihi jumlah sasaran kumpulan. Kurangkan minimum atau naikkan sasaran.');
        }
        $data = $text + [
            'scope' => $d['scope'], 'target_gp' => (int) $d['target_gp'], 'min_each' => $min,
            'count_deductions' => empty($d['count_deductions']) ? 0 : 1,
            'period' => $d['period'], 'days' => $d['period'] === 'days' ? (int) $d['days'] : null,
            'starts_on' => $d['starts_on'], 'ends_on' => $d['period'] === 'date' ? $d['ends_on'] : null,
            'is_recurring' => $d['period'] !== 'date' && !empty($d['is_recurring']) ? 1 : 0,
        ];
        if (!$data['is_recurring'] && self::period($data)[1] < today_str()) {
            throw new RuntimeException('Tempoh ini telah pun tamat. Pilih tarikh mula atau tarikh akhir yang lebih lewat.');
        }
        return DB::transaction(function () use ($familyId, $parentId, $data, $children, $goal, $group) {
            if ($goal) {
                $id = (int) $goal['id'];
                DB::update('reward_goals', $data, 'id = :id', ['id' => $id]);
                DB::run('DELETE FROM reward_goal_children WHERE goal_id = ?', [$id]);
            } else {
                $id = DB::insert('reward_goals', $data + ['family_id' => $familyId, 'created_by' => $parentId]);
            }
            foreach ($children as $cid => $target) {
                DB::insert('reward_goal_children', ['goal_id' => $id, 'child_id' => $cid, 'target_gp' => $group ? null : $target]);
            }
            Audit::log($goal ? 'reward.update' : 'reward.create', 'reward_goal', $id);
            return $id;
        });
    }

    /** Hentikan sasaran. Ganjaran yang sudah tercapai tetap menunggu untuk diserahkan. */
    public static function stop(array $goal): void
    {
        DB::update('reward_goals', ['stopped_on' => today_str()], 'id = :id AND stopped_on IS NULL', ['id' => $goal['id']]);
        Audit::log('reward.stop', 'reward_goal', (int) $goal['id']);
    }

    public static function delete(array $goal): void
    {
        if (DB::value('SELECT id FROM reward_awards WHERE goal_id = ? LIMIT 1', [$goal['id']]) !== null) {
            throw new RuntimeException('Sasaran ini telah memberi ganjaran, jadi ia hanya boleh dihentikan supaya sejarah anak kekal.');
        }
        DB::run('DELETE FROM reward_goals WHERE id = ?', [$goal['id']]);
        Audit::log('reward.delete', 'reward_goal', (int) $goal['id']);
    }

    // ================== Penyerahan ==================

    /** Ibu bapa menyerahkan ganjaran yang telah tercapai. */
    public static function give(int $familyId, int $parentId, int $goalId, ?int $childId, string $start, ?string $message): int
    {
        return DB::transaction(function () use ($familyId, $parentId, $goalId, $childId, $start, $message) {
            // Kunci baris sasaran supaya dua ibu bapa tidak menyerahkan ganjaran yang sama serentak
            DB::one('SELECT id FROM reward_goals WHERE id = ? AND family_id = ? FOR UPDATE', [$goalId, $familyId]);
            foreach (self::board($familyId)['waiting'] as $u) {
                if ((int) $u['goal']['id'] === $goalId && $u['child_id'] === $childId && $u['start'] === $start) {
                    $id = DB::insert('reward_awards', [
                        'family_id' => $familyId, 'goal_id' => $goalId, 'child_id' => $childId,
                        'award_key' => self::awardKey($goalId, $childId, $start),
                        'period_start' => $u['start'], 'period_end' => $u['end'], 'gp' => $u['gp'], 'target_gp' => $u['target'],
                        'message' => $message ? mb_substr($message, 0, 255) : null, 'given_by' => $parentId,
                    ]);
                    Audit::log('reward.give', 'reward_award', $id);
                    return $id;
                }
            }
            throw new RuntimeException('Ganjaran ini belum tercapai atau telah pun diserahkan.');
        });
    }

    /** Batalkan penyerahan yang tersilap tekan; ganjaran kembali ke senarai menunggu. */
    public static function ungive(int $familyId, int $awardId): void
    {
        if (!DB::run('DELETE FROM reward_awards WHERE id = ? AND family_id = ?', [$awardId, $familyId])) {
            throw new RuntimeException('Rekod ganjaran tidak dijumpai.');
        }
        Audit::log('reward.ungive', 'reward_award', $awardId);
    }
}
