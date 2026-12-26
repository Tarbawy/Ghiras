<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Audit;
use App\Support\Sql as DB;
use RuntimeException;

/**
 * Mod Asrama: anak yang tiada peranti menanda borang OMR bercetak, kemudian borang itu diimbas atau diisi semasa pulang.
 *
 * Prinsip:
 *  - Dalam tempoh asrama hanya amalan yang dipilih dikira, dan hari yang belum diisi langsung tidak dikira tertinggal (Progress).
 *  - Kod QR hanya mengandungi kod rawak. Gambar borang dibaca dalam telefon (omr.js) dan tidak dihantar ke pelayan.
 *  - Imbasan tidak pernah disimpan terus: hanya save(), selepas skrin semakan, yang menulis rekod.
 *  - save() menyelaraskan rekod dengan grid, jadi borang yang sama boleh disimpan berulang kali tanpa rekod atau mata berganda.
 */
final class Boarding
{
    public const MAX_DAYS = 150;
    /** Anak boleh mengisi borang sehingga sekian hari selepas tempoh tamat. Ibu bapa tiada had. */
    public const GRACE = 14;
    /** Cara menanda → bulatan yang dicetak bagi setiap hari */
    public const MAX_COUNT = 5;

    // ================== Kiraan (digunakan oleh Progress) ==================

    /**
     * Hari di asrama dalam julat ini, bersama amalan yang dikira pada hari itu.
     * Minggu yang telah disimpan mengikut borangnya, supaya perubahan senarai amalan kemudian tidak mengubah rekod lama.
     * @return array<string,array<int,true>> tarikh => [activity_id => true]
     */
    public static function days(int $childId, string $from, string $to): array
    {
        $out = [];
        $periods = DB::all('SELECT id, starts_on, ends_on, activities FROM boarding_periods WHERE child_id = ? AND starts_on <= ? AND ends_on >= ?', [$childId, $to, $from]);
        if (!$periods) {
            return [];
        }
        $saved = [];
        foreach (DB::all('SELECT week_on, layout FROM boarding_sheets WHERE child_id = ? AND saved_at IS NOT NULL AND week_on BETWEEN ? AND ? ORDER BY saved_at, id',
            [$childId, self::monday($from), $to]) as $s) {
            $saved[$s['week_on']] = array_fill_keys(array_column(json_decode($s['layout'], true)['rows'], 'id'), true);
        }
        foreach ($periods as $p) {
            $ids = array_fill_keys(array_column(json_decode($p['activities'], true), 'id'), true);
            for ($d = max($from, $p['starts_on']); $d <= min($to, $p['ends_on']); $d = self::add($d, 1)) {
                $out[$d] = $saved[self::monday($d)] ?? $ids;
            }
        }
        return $out;
    }

    public static function monday(string $date): string
    {
        return self::add($date, 1 - (int) date('N', strtotime($date)));
    }

    private static function add(string $date, int $days): string
    {
        return date('Y-m-d', strtotime("$date $days days"));
    }

    // ================== Bacaan ==================

    private static function decorate(array $p): array
    {
        $p['activities'] = array_column(json_decode($p['activities'], true), 'max', 'id');
        $p['state'] = match (true) {
            $p['starts_on'] > today_str() => 'soon',
            $p['ends_on'] >= today_str() => 'now',
            default => 'past',
        };
        return $p;
    }

    /** Tempoh asrama yang sedang berjalan bagi anak ini. */
    public static function current(int $childId): ?array
    {
        $p = DB::one('SELECT * FROM boarding_periods WHERE child_id = ? AND ? BETWEEN starts_on AND ends_on', [$childId, today_str()]);
        return $p ? self::decorate($p) : null;
    }

    public static function find(int $familyId, int $id): ?array
    {
        $p = DB::one('SELECT * FROM boarding_periods WHERE id = ? AND family_id = ?', [$id, $familyId]);
        return $p ? self::decorate($p) : null;
    }

    public static function forChild(int $familyId, int $childId): array
    {
        return array_map(self::decorate(...), DB::all('SELECT * FROM boarding_periods WHERE family_id = ? AND child_id = ? ORDER BY starts_on DESC', [$familyId, $childId]));
    }

    private static function sheet(array $s): array
    {
        $s['layout'] = json_decode($s['layout'], true);
        $s['starred'] = json_decode($s['starred'] ?? '[]', true) ?: [];
        $s['days'] = array_values(array_filter(array_map(fn ($i) => $s['layout']['days'] & (1 << $i) ? self::add($s['week_on'], $i) : null, range(0, 6))));
        $s['label'] = tarikh($s['days'][0], false, true) . ' – ' . tarikh(end($s['days']), false);
        return $s;
    }

    /** Satu borang setiap minggu dalam tempoh ini: susun atur terkini, dan sama ada minggu itu telah disimpan. */
    public static function sheets(array $period): array
    {
        $out = [];
        $done = [];
        foreach (DB::all('SELECT s.*, u.name AS saver, fm.role AS saver_role FROM boarding_sheets s LEFT JOIN users u ON u.id = s.saved_by
             LEFT JOIN family_members fm ON fm.user_id = s.saved_by AND fm.family_id = s.family_id
             WHERE s.period_id = ? AND s.week_on BETWEEN ? AND ? ORDER BY s.week_on, s.id', [$period['id'], self::monday($period['starts_on']), $period['ends_on']]) as $s) {
            if ($s['saved_at']) {
                $done[$s['week_on']] = $s;
            }
            $out[$s['week_on']] = $s;
        }
        foreach ($out as $w => &$s) {
            $s = self::sheet($s);
            $s['done'] = isset($done[$w]) ? ['at' => $done[$w]['saved_at'], 'by' => $done[$w]['saver'], 'parent' => $done[$w]['saver_role'] === 'parent', 'id' => (int) $done[$w]['id']] : null;
            $s['open'] = $s['days'][0] <= today_str();
        }
        return array_values($out);
    }

    /** Borang milik keluarga ini; untuk anak ($childId diberi), miliknya sendiri dan masih dalam tempoh mengisi. */
    public static function findSheet(int $familyId, string $column, int|string $value, ?int $childId = null): ?array
    {
        $column = $column === 'code' ? 'code' : 'id';
        $s = DB::one("SELECT s.*, p.ends_on, u.name AS child, u.avatar, b.name AS saver, fm.role AS saver_role FROM boarding_sheets s
             JOIN boarding_periods p ON p.id = s.period_id JOIN users u ON u.id = s.child_id LEFT JOIN users b ON b.id = s.saved_by
             LEFT JOIN family_members fm ON fm.user_id = s.saved_by AND fm.family_id = s.family_id
             WHERE s.family_id = ? AND s.$column = ?" . ($childId ? ' AND s.child_id = ? AND p.ends_on >= ?' : ''),
            [$familyId, $value, ...($childId ? [$childId, self::add(today_str(), -self::GRACE)] : [])]);
        return $s ? self::sheet($s) : null;
    }

    /** Borang anak yang boleh diisi sekarang. */
    public static function openSheets(int $familyId, int $childId): array
    {
        $out = [];
        foreach (array_reverse(self::forChild($familyId, $childId)) as $p) {
            if ($p['ends_on'] >= self::add(today_str(), -self::GRACE)) {
                array_push($out, ...array_filter(self::sheets($p), fn ($s) => $s['open']));
            }
        }
        return $out;
    }

    /**
     * Notis di papan pemuka dan halaman utama anak: sedang di asrama, atau sudah pulang dan ada borang belum diisi.
     * @return array{period:?array,waiting:int}|null
     */
    public static function notice(int $familyId, int $childId): ?array
    {
        $now = self::current($childId);
        // Semasa di asrama, minggu yang belum tamat tidak dikira menunggu
        $waiting = count(array_filter(self::openSheets($familyId, $childId), fn ($s) => !$s['done'] && end($s['days']) <= today_str()));
        return $now || $waiting ? ['period' => $now, 'waiting' => $waiting] : null;
    }

    // ================== Tempoh ==================

    /** Amalan anak yang boleh dicetak pada borang (bukan yang direkod oleh ibu bapa sahaja), bersama cadangan cara menanda. */
    public static function choices(int $childId): array
    {
        $rows = DB::all('SELECT a.id, a.name, a.icon, a.kind, a.per_unit, a.unit_label, s.target_qty, s.days_mask, d.name AS domain_name, d.icon AS domain_icon
             FROM activity_assignments s JOIN activities a ON a.id = s.activity_id AND a.is_active = 1 JOIN domains d ON d.id = a.domain_id
             WHERE s.child_id = ? AND s.is_active = 1 AND a.verification <> "parent" ORDER BY d.sort_order, a.sort_order, a.id', [$childId]);
        $out = [];
        foreach ($rows as $a) {
            $target = max(1, (int) $a['target_qty']);
            $counts = (bool) $a['per_unit'] || $a['kind'] === 'repeatable';
            $a['modes'] = [1 => $a['kind'] === 'scheduled' && $a['per_unit'] && $target > 1 ? "Satu bulatan ($target {$a['unit_label']})" : 'Satu bulatan'];
            if ($counts && $target <= self::MAX_COUNT) {
                $a['modes'] += [3 => 'Kiraan 1 hingga 3', 5 => 'Kiraan 1 hingga 5'];
            } elseif ($counts) {
                $a['modes'][2] = 'Separuh atau cukup (' . (int) ceil($target / 2) . " atau $target)";
            }
            $a['suggest'] = match (true) {
                !$counts => 1,
                $target > self::MAX_COUNT => 2,
                str_contains(mb_strtolower($a['name']), 'berjemaah'), $target > 3 => 5,
                (bool) $a['per_unit'] => 3,
                default => 1,
            };
            $out[(int) $a['id']] = $a;
        }
        return $out;
    }

    private static function options(array $a, int $mode): array
    {
        $target = max(1, (int) $a['target_qty']);
        return match ($mode) {
            3, 5 => range(1, $mode),
            2 => [(int) ceil($target / 2), $target],
            default => [$a['per_unit'] && $a['kind'] === 'scheduled' ? $target : 1],
        };
    }

    /**
     * Cipta atau ubah tempoh asrama, kemudian sediakan borang setiap minggu.
     * @param array $d starts_on, ends_on, show_name, with_lines
     * @param array<int,int> $activities activity_id => cara menanda
     */
    public static function savePeriod(int $familyId, int $parentId, int $childId, array $d, array $activities, ?int $id = null): int
    {
        $child = FamilyService::child($familyId, $childId) ?? throw new RuntimeException('Anak tidak dijumpai.');
        if ($d['ends_on'] < $d['starts_on']) {
            throw new RuntimeException('Tarikh pulang mesti pada atau selepas tarikh masuk.');
        }
        if (self::add($d['starts_on'], self::MAX_DAYS) <= $d['ends_on']) {
            throw new RuntimeException('Satu tempoh tidak boleh melebihi ' . self::MAX_DAYS . ' hari. Bahagikan kepada beberapa tempoh.');
        }
        $choices = self::choices($childId);
        $picked = [];
        foreach ($choices as $aid => $a) {
            if (isset($activities[$aid])) {
                $picked[] = ['id' => $aid, 'max' => isset($a['modes'][(int) $activities[$aid]]) ? (int) $activities[$aid] : $a['suggest']];
            }
        }
        if (!$picked) {
            throw new RuntimeException('Pilih sekurang-kurangnya satu amalan untuk borang ini.');
        }
        if (count($picked) > OmrSheet::MAX_ROWS) {
            throw new RuntimeException('Borang hanya memuatkan ' . OmrSheet::MAX_ROWS . ' amalan. Pilih yang paling penting sahaja.');
        }
        return DB::transaction(function () use ($familyId, $parentId, $child, $childId, $d, $picked, $choices, $id) {
            DB::one('SELECT user_id FROM child_profiles WHERE user_id = ? FOR UPDATE', [$childId]);
            if ($id && !DB::value('SELECT id FROM boarding_periods WHERE id = ? AND family_id = ? AND child_id = ?', [$id, $familyId, $childId])) {
                throw new RuntimeException('Tempoh asrama tidak dijumpai.');
            }
            $clash = DB::one('SELECT starts_on, ends_on FROM boarding_periods WHERE child_id = ? AND id <> ? AND starts_on <= ? AND ends_on >= ?', [$childId, $id ?? 0, $d['ends_on'], $d['starts_on']]);
            if ($clash) {
                throw new RuntimeException('Tarikh ini bertindih dengan tempoh asrama ' . tarikh($clash['starts_on'], false) . ' hingga ' . tarikh($clash['ends_on'], false) . '.');
            }
            $data = ['starts_on' => $d['starts_on'], 'ends_on' => $d['ends_on'], 'activities' => json_encode($picked),
                'show_name' => empty($d['show_name']) ? 0 : 1, 'with_lines' => empty($d['with_lines']) ? 0 : 1];
            if ($id) {
                DB::update('boarding_periods', $data, 'id = :id', ['id' => $id]);
            } else {
                $id = DB::insert('boarding_periods', $data + ['family_id' => $familyId, 'child_id' => $childId, 'created_by' => $parentId]);
            }
            self::prepare($familyId, $id, $child, $data, $picked, $choices);
            Audit::log('boarding.period', 'boarding_period', $id, ['child' => $childId]);
            return $id;
        });
    }

    /** Sediakan borang setiap minggu. Borang yang telah dicetak atau disimpan tidak diubah: susun atur baharu mendapat kod baharu. */
    private static function prepare(int $familyId, int $periodId, array $child, array $p, array $picked, array $choices): void
    {
        $rows = array_map(fn ($x) => ['id' => $x['id'], 'name' => $choices[$x['id']]['name'], 'unit' => $choices[$x['id']]['per_unit'] ? $choices[$x['id']]['unit_label'] : null,
            'opts' => self::options($choices[$x['id']], $x['max']), 'mask' => $choices[$x['id']]['kind'] === 'scheduled' ? (int) $choices[$x['id']]['days_mask'] : 127], $picked);
        $weeks = [];
        for ($w = self::monday($p['starts_on']); $w <= $p['ends_on']; $w = self::add($w, 7)) {
            $mask = 0;
            for ($i = 0; $i < 7; $i++) {
                $day = self::add($w, $i);
                $mask |= $day >= $p['starts_on'] && $day <= $p['ends_on'] ? 1 << $i : 0;
            }
            $weeks[] = $w;
            $layout = json_encode(['v' => OmrSheet::VERSION, 'from' => $w, 'days' => $mask, 'name' => $p['show_name'] ? $child['name'] : null,
                'lines' => (bool) $p['with_lines'], 'rows' => $rows], JSON_UNESCAPED_UNICODE);
            $last = DB::one('SELECT * FROM boarding_sheets WHERE period_id = ? AND week_on = ? ORDER BY id DESC LIMIT 1', [$periodId, $w]);
            if ($last && $last['layout'] === $layout) {
                continue;
            }
            if ($last && !$last['printed_at'] && !$last['saved_at']) {
                DB::update('boarding_sheets', ['layout' => $layout], 'id = :id', ['id' => $last['id']]);
                continue;
            }
            DB::insert('boarding_sheets', ['family_id' => $familyId, 'child_id' => $child['id'], 'period_id' => $periodId, 'code' => self::code(), 'week_on' => $w, 'layout' => $layout]);
        }
        DB::run('DELETE FROM boarding_sheets WHERE period_id = ? AND printed_at IS NULL AND saved_at IS NULL AND week_on NOT IN (' . implode(',', array_fill(0, count($weeks), '?')) . ')', [$periodId, ...$weeks]);
    }

    private static function code(): string
    {
        $chars = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        do {
            $code = '';
            for ($i = 0; $i < 12; $i++) {
                $code .= $chars[random_int(0, strlen($chars) - 1)];
            }
        } while (DB::value('SELECT id FROM boarding_sheets WHERE code = ?', [$code]));
        return $code;
    }

    public static function markPrinted(array $ids): void
    {
        foreach ($ids as $id) {
            DB::run('UPDATE boarding_sheets SET printed_at = COALESCE(printed_at, ?) WHERE id = ?', [now(), $id]);
        }
    }

    public static function deletePeriod(int $familyId, int $id): void
    {
        DB::transaction(function () use ($familyId, $id) {
            $p = DB::one('SELECT * FROM boarding_periods WHERE id = ? AND family_id = ? FOR UPDATE', [$id, $familyId]) ?? throw new RuntimeException('Tempoh asrama tidak dijumpai.');
            if (DB::value('SELECT id FROM boarding_sheets WHERE period_id = ? AND saved_at IS NOT NULL LIMIT 1', [$id])) {
                throw new RuntimeException('Tempoh ini sudah mempunyai borang yang disimpan, jadi ia tidak boleh dipadam. Ubah tarikh pulang jika anak pulang lebih awal.');
            }
            DB::run('DELETE FROM boarding_periods WHERE id = ?', [$id]);
            Audit::log('boarding.delete', 'boarding_period', $id, ['child' => (int) $p['child_id']]);
        });
    }

    // ================== Isi dan simpan ==================

    /**
     * Rekod sedia ada dalam susunan borang.
     * @return array<int,array<int,array{value:int,status:?string,locked:bool,logs:array}>> [baris][hari]
     */
    public static function cells(array $sheet, bool $isParent): array
    {
        $childId = (int) $sheet['child_id'];
        $logs = [];
        foreach (DB::all('SELECT l.*, EXISTS (SELECT 1 FROM activity_approvals p WHERE p.log_id = l.id AND p.decision = "approved") AS approved
             FROM activity_logs l WHERE l.child_id = ? AND l.log_date BETWEEN ? AND ? ORDER BY l.id', [$childId, $sheet['week_on'], self::add($sheet['week_on'], 6)]) as $l) {
            $logs[(int) $l['activity_id']][$l['log_date']][] = $l;
        }
        $acts = self::activities($sheet);
        $out = [];
        foreach ($sheet['layout']['rows'] as $r => $row) {
            $a = $acts[$row['id']] ?? null;
            for ($d = 0; $d < 7; $d++) {
                $date = self::add($sheet['week_on'], $d);
                if (!$a || !($sheet['layout']['days'] & $row['mask'] & (1 << $d)) || $date > today_str()) {
                    continue;
                }
                $list = $logs[$row['id']][$date] ?? [];
                if ($a['kind'] === 'scheduled') {
                    $list = $list ? [end($list)] : [];
                } else {
                    // Rekod yang dibuat dalam aplikasi berasingan daripada kiraan borang
                    $list = array_values(array_filter($list, fn ($l) => $l['boarding_sheet_id'] !== null));
                }
                $counted = array_filter($list, fn ($l) => in_array($l['status'], ['done', 'partial', 'pending'], true));
                $locked = array_filter($list, fn ($l) => $isParent ? $l['status'] === 'na' : Tracker::lockedForChild($l, $childId));
                $out[$r][$d] = [
                    'value' => self::perLog($a) ? count($counted) : (int) array_sum(array_column($counted, 'quantity')),
                    'status' => $list ? end($list)['status'] : null, 'locked' => (bool) $locked, 'logs' => $list,
                ];
            }
        }
        return $out;
    }

    /** Amalan tambahan tanpa unit memberi mata setiap kali direkod, jadi "5" pada borang bermaksud lima rekod. */
    private static function perLog(array $a): bool
    {
        return $a['kind'] === 'repeatable' && !$a['per_unit'];
    }

    private static function activities(array $sheet): array
    {
        $rows = DB::all('SELECT a.*, s.target_qty FROM activities a JOIN activity_assignments s ON s.activity_id = a.id AND s.child_id = ? WHERE a.family_id = ?', [$sheet['child_id'], $sheet['family_id']]);
        return array_column($rows, null, 'id');
    }

    /**
     * Selaraskan rekod minggu ini dengan grid yang telah disemak.
     * Sel yang tidak berubah tidak disentuh. Rekod yang telah disahkan atau dibuat oleh ibu bapa tidak boleh diubah oleh anak.
     *
     * @param array $values [baris][hari] => nilai (0 = kosong)
     * @param array $stars indeks hari yang ditanda bintang
     * @param ?array $excused indeks hari uzur (ibu bapa sahaja; null = jangan ubah)
     * @return array{changed:int,pending:int}
     */
    public static function save(array $sheet, int $actorId, bool $isParent, array $values, array $stars, ?array $excused, string $method): array
    {
        $photos = [];
        $res = DB::transaction(function () use ($sheet, $actorId, $isParent, $values, $stars, $excused, $method, &$photos) {
            // Kunci setiap borang minggu ini supaya dua simpanan serentak tidak menggandakan rekod
            DB::all('SELECT id FROM boarding_sheets WHERE child_id = ? AND week_on = ? ORDER BY id FOR UPDATE', [$sheet['child_id'], $sheet['week_on']]);
            [$fid, $cid] = [(int) $sheet['family_id'], (int) $sheet['child_id']];
            $acts = self::activities($sheet);
            $touched = [];
            $changed = $pending = 0;
            foreach (self::cells($sheet, $isParent) as $r => $days) {
                $a = $acts[$sheet['layout']['rows'][$r]['id']];
                foreach ($days as $d => $cell) {
                    $date = self::add($sheet['week_on'], $d);
                    $v = (int) ($values[$r][$d] ?? 0);
                    if ($v !== $cell['value'] && $v !== 0 && !in_array($v, $sheet['layout']['rows'][$r]['opts'], true)) {
                        throw new RuntimeException('Nilai pada grid tidak sah. Muat semula halaman ini dan cuba lagi.');
                    }
                    $before = $changed;
                    if (!$cell['locked']) {
                        if ($isParent && $excused !== null && $a['kind'] === 'scheduled') {
                            $want = $v === 0 && in_array($d, $excused, true);
                            if ($cell['status'] === 'excused' && !$want) {
                                self::remove($cell['logs'], $a, $actorId, $photos);
                                $cell = ['logs' => [], 'status' => null, 'value' => 0] + $cell;
                                $changed++;
                            } elseif ($want && $cell['status'] !== 'excused') {
                                self::put($sheet, $cell['logs'][0] ?? null, $a, $date, ['status' => 'excused', 'quantity' => 1, 'requested_status' => null], $actorId);
                                $changed++;
                                $touched[$date] = true;
                                continue;
                            }
                        }
                        if ($v !== $cell['value']) {
                            self::set($sheet, $cell, $a, $date, $v, $actorId, $isParent, $photos);
                            $changed++;
                        } elseif ($isParent && $v > 0) {
                            $changed += self::approve($cell['logs'], $actorId);
                        }
                    }
                    if ($changed !== $before) {
                        $touched[$date] = true;
                    }
                }
            }
            ksort($touched);
            foreach (array_keys($touched) as $date) {
                Tracker::refreshDay($fid, $cid, $date, $actorId, false);
            }
            if ($touched) {
                Tracker::raiseStreaks($fid, $cid, array_key_last($touched), $actorId);
                Badges::sync($fid, $cid);
            }
            $marks = array_values(array_filter($sheet['days'], fn ($d) => in_array((int) date('N', strtotime($d)) - 1, $stars, true)));
            // Menyimpan semula tanpa perubahan tidak menukar catatan tentang siapa yang mengisi borang
            $by = $changed || !$sheet['saved_at'] ? ['saved_at' => now(), 'saved_by' => $actorId, 'method' => $method] : [];
            DB::update('boarding_sheets', $by + ['starred' => json_encode($marks)], 'id = :id', ['id' => $sheet['id']]);
            $pending = (int) DB::value('SELECT COUNT(*) FROM activity_logs WHERE child_id = ? AND status = "pending" AND boarding_sheet_id IS NOT NULL AND log_date BETWEEN ? AND ?',
                [$cid, $sheet['week_on'], self::add($sheet['week_on'], 6)]);
            Audit::log('boarding.save', 'boarding_sheet', (int) $sheet['id'], ['child' => $cid, 'method' => $method, 'changed' => $changed]);
            return ['changed' => $changed, 'pending' => $pending];
        });
        array_map(ProofPhotos::delete(...), $photos);
        return $res;
    }

    private static function set(array $sheet, array $cell, array $a, string $date, int $v, int $by, bool $isParent, array &$photos): void
    {
        $status = $a['kind'] === 'scheduled' && $a['per_unit'] && $v < (int) $a['target_qty'] ? 'partial' : 'done';
        $data = $isParent || $a['verification'] !== 'approval' ? ['status' => $status, 'requested_status' => null] : ['status' => 'pending', 'requested_status' => $status];
        if (self::perLog($a)) {
            $logs = array_values(array_filter($cell['logs'], fn ($l) => in_array($l['status'], ['done', 'partial', 'pending'], true)));
            self::remove(array_slice($logs, $v), $a, $by, $photos);
            if ($isParent) {
                self::approve(array_slice($logs, 0, $v), $by);
            }
            for ($i = count($logs); $i < $v; $i++) {
                self::put($sheet, null, $a, $date, $data + ['quantity' => 1], $by);
            }
            return;
        }
        if ($v === 0) {
            self::remove($cell['logs'], $a, $by, $photos);
            return;
        }
        self::put($sheet, $cell['logs'][0] ?? null, $a, $date, $data + ['quantity' => $v], $by);
    }

    private static function put(array $sheet, ?array $log, array $a, string $date, array $data, int $by): void
    {
        $data += ['logged_by' => $by, 'boarding_sheet_id' => $sheet['id']];
        if ($log) {
            DB::update('activity_logs', $data, 'id = :id', ['id' => $log['id']]);
        } else {
            $log = ['id' => DB::insert('activity_logs', $data + ['family_id' => $sheet['family_id'], 'child_id' => $sheet['child_id'], 'activity_id' => $a['id'], 'log_date' => $date])];
        }
        Tracker::awardLog((int) $log['id'], $by);
    }

    private static function remove(array $logs, array $a, int $by, array &$photos): void
    {
        foreach ($logs as $l) {
            Tracker::settle((int) $l['family_id'], (int) $l['child_id'], 'log:' . $l['id'], 0, 0, 'activity', $a['name'], $by);
            DB::run('DELETE FROM activity_logs WHERE id = ?', [$l['id']]);
            if ($l['photo_path']) {
                $photos[] = $l['photo_path'];
            }
        }
    }

    /** Ibu bapa yang menyimpan grid telah menyemaknya, jadi rekod anak yang menunggu pengesahan turut disahkan. */
    private static function approve(array $logs, int $by): int
    {
        $n = 0;
        foreach ($logs as $l) {
            if ($l['status'] === 'pending') {
                DB::update('activity_logs', ['status' => $l['requested_status'] ?: 'done'], 'id = :id', ['id' => $l['id']]);
                DB::insert('activity_approvals', ['log_id' => $l['id'], 'approver_id' => $by, 'decision' => 'approved']);
                Tracker::awardLog((int) $l['id'], $by);
                $n++;
            }
        }
        return $n;
    }
}
