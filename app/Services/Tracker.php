<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Audit;
use App\Support\Sql as DB;
use RuntimeException;

/**
 * Rekod amalan, pengesahan dan pemarkahan.
 * Lejar mata bersifat tambah-sahaja: setiap perubahan status menghasilkan transaksi delta
 * supaya sejarah sentiasa boleh diaudit.
 */
final class Tracker
{
    public const PARENT_STATUSES = ['done', 'partial', 'not_done', 'excused', 'na'];

    // ================== Mata ==================

    /** Selaraskan jumlah mata bagi ref_key kepada nilai sasaran dengan transaksi delta. */
    public static function settle(int $familyId, int $childId, string $refKey, int $xp, int $gp, string $source, string $reason, ?int $by): void
    {
        $cur = DB::one(
            'SELECT COALESCE(SUM(xp),0) xp, COALESCE(SUM(gp),0) gp FROM point_transactions WHERE child_id = ? AND ref_key = ?',
            [$childId, $refKey]
        );
        $dx = $xp - (int) $cur['xp'];
        $dg = $gp - (int) $cur['gp'];
        if ($dx === 0 && $dg === 0) {
            return;
        }
        DB::insert('point_transactions', [
            'family_id' => $familyId, 'child_id' => $childId, 'xp' => $dx, 'gp' => $dg,
            'source' => $source, 'ref_key' => $refKey,
            'reason' => ($dx < 0 || $dg < 0) && ($xp === 0 && $gp === 0) ? 'Pembetulan: ' . $reason : $reason,
            'created_by' => $by,
        ]);
    }

    public static function logPoints(array $log, array $activity, int $targetQty): int
    {
        $base = (int) $activity['points'];
        $qty = max(1, (int) $log['quantity']);
        return match ($log['status']) {
            'done' => $activity['per_unit'] ? $base * $qty : $base,
            'partial' => $activity['per_unit'] ? $base * $qty : (int) round($base / 2),
            default => 0,
        };
    }

    public static function awardLog(int $logId, ?int $by): void
    {
        $log = DB::one('SELECT * FROM activity_logs WHERE id = ?', [$logId]);
        if (!$log) {
            return;
        }
        $act = DB::one('SELECT * FROM activities WHERE id = ?', [$log['activity_id']]);
        $target = (int) (DB::value('SELECT target_qty FROM activity_assignments WHERE activity_id = ? AND child_id = ?', [$log['activity_id'], $log['child_id']]) ?? 1);
        $pts = self::logPoints($log, $act, $target);
        $reason = $act['name'] . ($act['per_unit'] && $act['unit_label'] ? " ({$log['quantity']} {$act['unit_label']})" : '');
        self::settle((int) $log['family_id'], (int) $log['child_id'], 'log:' . $logId, $pts, $pts, 'activity', $reason, $by);
    }

    /** Bonus automatik: semua amalan sasaran harian selesai, dan konsisten 7/30 hari. */
    public static function refreshDay(int $familyId, int $childId, string $date, ?int $by, bool $badges = true): void
    {
        $sum = Progress::day($childId, $date);
        $full = $sum['applicable'] > 0 && $sum['done'] === $sum['applicable'];
        $b = $full ? Settings::int($familyId, 'daily_bonus') : 0;
        self::settle($familyId, $childId, "daily:$childId:$date", $b, $b, 'bonus', 'Bonus: semua amalan sasaran hari ini selesai', $by);

        $threshold = Settings::int($familyId, 'streak_threshold');
        $streak = ($sum['pct'] !== null && $sum['pct'] >= $threshold) ? Progress::streak($childId, $familyId, $date) : 0;
        $b7 = ($streak > 0 && $streak % 7 === 0) ? Settings::int($familyId, 'streak7_bonus') : 0;
        $b30 = ($streak > 0 && $streak % 30 === 0) ? Settings::int($familyId, 'streak30_bonus') : 0;
        self::settle($familyId, $childId, "streak7:$childId:$date", $b7, $b7, 'bonus', "Bonus istiqamah $streak hari", $by);
        self::settle($familyId, $childId, "streak30:$childId:$date", $b30, $b30, 'bonus', "Bonus istiqamah $streak hari", $by);
        if ($badges) {
            Badges::sync($familyId, $childId);
        }
    }

    /**
     * Rekod lama baru dimasukkan (cth. borang asrama), jadi rantaian hari selepasnya mungkin memanjang.
     * Beri bonus istiqamah yang kini layak. Bonus yang telah diberi tidak ditarik balik: anak yang jujur mengisi rekod lama tidak dihukum.
     */
    public static function raiseStreaks(int $familyId, int $childId, string $after, ?int $by): void
    {
        $threshold = Settings::int($familyId, 'streak_threshold');
        $days = Progress::range($childId, date('Y-m-d', strtotime("$after -120 days")), today_str());
        foreach ($days as $date => $pct) {
            if ($date <= $after || $pct === null || $pct < $threshold) {
                continue;
            }
            $n = Progress::streakIn($days, $date, $threshold);
            foreach ([7, 30] as $len) {
                $bonus = Settings::int($familyId, "streak{$len}_bonus");
                if ($n && $n % $len === 0 && $bonus > (int) DB::value('SELECT COALESCE(SUM(gp),0) FROM point_transactions WHERE child_id = ? AND ref_key = ?', [$childId, "streak$len:$childId:$date"])) {
                    self::settle($familyId, $childId, "streak$len:$childId:$date", $bonus, $bonus, 'bonus', "Bonus istiqamah $n hari", $by);
                }
            }
        }
    }

    // ================== Rekod amalan ==================

    private static function assignment(int $childId, int $activityId): array
    {
        $row = DB::one(
            'SELECT a.*, s.target_qty, s.days_mask FROM activity_assignments s
             JOIN activities a ON a.id = s.activity_id
             WHERE s.child_id = ? AND s.activity_id = ? AND s.is_active = 1 AND a.is_active = 1',
            [$childId, $activityId]
        );
        if (!$row) {
            throw new RuntimeException('Amalan ini tidak ditetapkan untuk anak ini.');
        }
        return $row;
    }

    /** Rekod yang telah disemak atau dibuat oleh ibu bapa tidak boleh diubah atau dibatalkan anak. $log daripada Progress::dayItems. */
    public static function lockedForChild(array $log, int $childId): bool
    {
        return $log['status'] !== 'rejected'
            && ($log['approved'] || (int) $log['logged_by'] !== $childId || in_array($log['status'], ['excused', 'na', 'not_done'], true));
    }

    /**
     * Anak merekod amalan.
     * @param string $mode 'done' | 'partial' | 'undo'
     * @param array $extra 'details' => butiran borang yang telah disahkan (ActivityForms::validate), 'photo' => laluan gambar baharu
     * @param ?string $madeOn hari anak menandanya, bagi rekod luar talian yang baru sampai (OfflineSync); had rekod lewat dikira dari hari itu
     */
    public static function childRecord(int $familyId, int $childId, int $activityId, string $date, string $mode, int $qty = 1, ?string $note = null, ?int $logId = null, array $extra = [], ?string $madeOn = null): array
    {
        $act = self::assignment($childId, $activityId);
        $back = Settings::int($familyId, 'backfill_days');
        $madeOn ??= today_str();
        if ($date > $madeOn || $date < date('Y-m-d', strtotime("$madeOn -$back days"))) {
            throw new RuntimeException('Tarikh ini tidak boleh direkod lagi.');
        }
        if ($act['verification'] === 'parent') {
            throw new RuntimeException('Amalan ini direkodkan oleh ibu bapa.');
        }
        if ($act['kind'] === 'scheduled' && !((int) $act['days_mask'] & day_bit($date))) {
            throw new RuntimeException('Amalan ini tidak dijadualkan pada hari tersebut.');
        }

        $oldPhoto = null;
        $result = DB::transaction(function () use ($familyId, $childId, $activityId, $date, $mode, $qty, $note, $act, $logId, $extra, &$oldPhoto) {
            $qty = max(1, min(999, $qty));
            if ($act['kind'] === 'scheduled') {
                $existing = DB::one('SELECT * FROM activity_logs WHERE child_id = ? AND activity_id = ? AND log_date = ? ORDER BY id DESC LIMIT 1', [$childId, $activityId, $date]);
            } else {
                $existing = $logId ? DB::one('SELECT * FROM activity_logs WHERE id = ? AND child_id = ? AND activity_id = ? AND log_date = ?', [$logId, $childId, $activityId, $date]) : null;
            }

            if ($mode === 'undo') {
                if (!$existing) {
                    return ['status' => null];
                }
                $approved = DB::value('SELECT 1 FROM activity_approvals WHERE log_id = ? AND decision = "approved"', [$existing['id']]);
                if ($existing['logged_by'] != $childId || $approved || in_array($existing['status'], ['excused', 'na', 'not_done'], true)) {
                    throw new RuntimeException('Rekod ini telah disahkan oleh ibu bapa dan tidak boleh dibatalkan.');
                }
                $oldPhoto = $existing['photo_path'];
                self::settle($familyId, $childId, 'log:' . $existing['id'], 0, 0, 'activity', $act['name'], $childId);
                DB::run('DELETE FROM activity_logs WHERE id = ?', [$existing['id']]);
                self::refreshDay($familyId, $childId, $date, $childId);
                return ['status' => null];
            }

            if ($existing && $existing['status'] !== 'rejected'
                && DB::value('SELECT decision FROM activity_approvals WHERE log_id = ? ORDER BY id DESC LIMIT 1', [$existing['id']]) === 'approved') {
                throw new RuntimeException('Rekod ini telah disahkan oleh ibu bapa dan tidak boleh diubah.');
            }

            // Borang khas dan gambar bukti
            $details = array_key_exists('details', $extra) ? $extra['details'] : ActivityForms::decode($existing['details'] ?? null);
            if (ActivityForms::hasForm($act) && $act['details_required'] && ($details['type'] ?? null) !== $act['form_type']) {
                throw new RuntimeException('Isi butiran amalan ini dahulu.');
            }
            $photo = $extra['photo'] ?? $existing['photo_path'] ?? null;
            if ($act['photo_mode'] === 'required' && !$photo) {
                throw new RuntimeException('Amalan ini memerlukan gambar.');
            }
            if ($existing && $existing['photo_path'] !== $photo) {
                $oldPhoto = $existing['photo_path'];
            }
            $qty = min(999, ActivityForms::quantity($act, $details) ?? $qty);

            // Status ditentukan daripada kuantiti bagi amalan berunit yang dijadualkan
            if ($act['per_unit'] && $act['kind'] === 'scheduled') {
                $mode = $qty >= (int) $act['target_qty'] ? 'done' : 'partial';
            }
            if (!in_array($mode, ['done', 'partial'], true)) {
                throw new RuntimeException('Status tidak sah.');
            }
            if ($existing && $existing['logged_by'] != $childId && !in_array($existing['status'], ['rejected', 'not_done'], true)) {
                throw new RuntimeException('Amalan ini telah direkodkan oleh ibu bapa.');
            }

            $status = $act['verification'] === 'approval' ? 'pending' : $mode;
            $data = [
                'quantity' => $qty, 'status' => $status,
                'requested_status' => $act['verification'] === 'approval' ? $mode : null,
                'note' => $note ? mb_substr($note, 0, 255) : null, 'logged_by' => $childId,
                'details' => $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null, 'photo_path' => $photo,
            ];
            if ($existing) {
                DB::update('activity_logs', $data, 'id = :id', ['id' => $existing['id']]);
                $id = (int) $existing['id'];
            } else {
                $id = DB::insert('activity_logs', $data + [
                    'family_id' => $familyId, 'child_id' => $childId, 'activity_id' => $activityId, 'log_date' => $date,
                ]);
            }
            self::awardLog($id, $childId);
            self::refreshDay($familyId, $childId, $date, $childId);
            return ['status' => $status, 'log_id' => $id];
        });
        ProofPhotos::delete($oldPhoto);
        return $result;
    }

    /** Ibu bapa menetapkan status secara langsung (termasuk uzur / tidak berkenaan / kosongkan). */
    public static function parentSet(int $familyId, int $parentId, int $childId, int $activityId, string $date, string $status, int $qty = 1, ?string $note = null, ?int $logId = null): ?string
    {
        $act = self::assignment($childId, $activityId);
        if ($date > today_str()) {
            throw new RuntimeException('Tidak boleh merekod untuk tarikh akan datang.');
        }
        if ($status !== 'clear' && !in_array($status, self::PARENT_STATUSES, true)) {
            throw new RuntimeException('Status tidak sah.');
        }
        $oldPhoto = null;
        $result = DB::transaction(function () use ($familyId, $parentId, $childId, $activityId, $date, $status, $qty, $note, $act, $logId, &$oldPhoto) {
            $qty = max(1, min(999, $qty));
            if ($act['kind'] === 'scheduled') {
                $existing = DB::one('SELECT * FROM activity_logs WHERE child_id = ? AND activity_id = ? AND log_date = ? ORDER BY id DESC LIMIT 1', [$childId, $activityId, $date]);
            } else {
                $existing = $logId ? DB::one('SELECT * FROM activity_logs WHERE id = ? AND child_id = ?', [$logId, $childId]) : null;
            }
            if ($status === 'clear') {
                if ($existing) {
                    $oldPhoto = $existing['photo_path'];
                    self::settle($familyId, $childId, 'log:' . $existing['id'], 0, 0, 'activity', $act['name'], $parentId);
                    DB::run('DELETE FROM activity_logs WHERE id = ?', [$existing['id']]);
                }
                self::refreshDay($familyId, $childId, $date, $parentId);
                Audit::log('log.clear', 'activity', $activityId, ['child' => $childId, 'date' => $date]);
                return null;
            }
            if ($act['per_unit'] && $act['kind'] === 'scheduled' && in_array($status, ['done', 'partial'], true)) {
                $status = $qty >= (int) $act['target_qty'] ? 'done' : 'partial';
            }
            $data = ['quantity' => $qty, 'status' => $status, 'requested_status' => null, 'logged_by' => $parentId];
            if ($note !== null) {
                $data['note'] = mb_substr($note, 0, 255);
            }
            if ($existing) {
                $prev = $existing['status'];
                DB::update('activity_logs', $data, 'id = :id', ['id' => $existing['id']]);
                $id = (int) $existing['id'];
                if ($prev === 'pending' && in_array($status, ['done', 'partial'], true)) {
                    DB::insert('activity_approvals', ['log_id' => $id, 'approver_id' => $parentId, 'decision' => 'approved']);
                }
            } else {
                $id = DB::insert('activity_logs', $data + [
                    'family_id' => $familyId, 'child_id' => $childId, 'activity_id' => $activityId, 'log_date' => $date,
                ]);
            }
            self::awardLog($id, $parentId);
            self::refreshDay($familyId, $childId, $date, $parentId);
            Audit::log('log.set', 'activity_log', $id, ['status' => $status, 'qty' => $qty]);
            return $status;
        });
        ProofPhotos::delete($oldPhoto);
        return $result;
    }

    /** Uzur sepanjang hari: semua amalan dijadualkan yang belum direkod (atau ditapis domain) ditanda dikecualikan. */
    public static function excuseDay(int $familyId, int $parentId, int $childId, string $date, array $domainIds = []): int
    {
        $n = 0;
        foreach (Progress::dayItems($childId, $date)['scheduled'] as $it) {
            if ($domainIds && !in_array((int) $it['domain_id'], $domainIds, true)) {
                continue;
            }
            if (in_array($it['status'], [null, 'not_done', 'rejected'], true)) {
                self::parentSet($familyId, $parentId, $childId, (int) $it['activity_id'], $date, 'excused');
                $n++;
            }
        }
        return $n;
    }

    // ================== Pengesahan ==================

    public static function decide(int $familyId, int $parentId, int $logId, bool $approve, ?string $comment = null): void
    {
        DB::transaction(function () use ($familyId, $parentId, $logId, $approve, $comment) {
            $log = DB::one('SELECT * FROM activity_logs WHERE id = ? AND family_id = ? AND status = "pending" FOR UPDATE', [$logId, $familyId]);
            if (!$log) {
                throw new RuntimeException('Rekod tidak dijumpai atau telah disahkan.');
            }
            $status = $approve ? ($log['requested_status'] ?: 'done') : 'rejected';
            DB::update('activity_logs', ['status' => $status], 'id = :id', ['id' => $logId]);
            DB::insert('activity_approvals', [
                'log_id' => $logId, 'approver_id' => $parentId,
                'decision' => $approve ? 'approved' : 'rejected',
                'comment' => $comment ? mb_substr($comment, 0, 255) : null,
            ]);
            self::awardLog($logId, $parentId);
            self::refreshDay($familyId, (int) $log['child_id'], $log['log_date'], $parentId);
            Audit::log($approve ? 'log.approve' : 'log.reject', 'activity_log', $logId);
        });
    }

    public static function pendingCount(int $familyId): int
    {
        return (int) DB::value('SELECT COUNT(*) FROM activity_logs WHERE family_id = ? AND status = "pending"', [$familyId]);
    }

    // ================== Markah spontan ==================

    /**
     * Bonus spontan (XP + GP) atau potongan (GP sahaja, tidak melebihi baki — mata tidak menjadi negatif).
     */
    public static function spontaneous(int $familyId, int $parentId, int $childId, int $points, string $reason, bool $deduct): int
    {
        $points = abs($points);
        if ($points === 0 || $points > 1000) {
            throw new RuntimeException('Nilai mata mesti antara 1 dan 1000.');
        }
        if ($deduct) {
            if (!Settings::int($familyId, 'deductions_enabled')) {
                throw new RuntimeException('Fungsi potongan tidak diaktifkan dalam tetapan keluarga.');
            }
            $gp = Progress::totals($childId)['gp'];
            $amount = min($points, $gp);
            $id = DB::insert('point_transactions', [
                'family_id' => $familyId, 'child_id' => $childId, 'xp' => 0, 'gp' => -$amount,
                'source' => 'deduction', 'reason' => $reason, 'created_by' => $parentId,
            ]);
        } else {
            $id = DB::insert('point_transactions', [
                'family_id' => $familyId, 'child_id' => $childId, 'xp' => $points, 'gp' => $points,
                'source' => 'spontaneous', 'reason' => $reason, 'created_by' => $parentId,
            ]);
        }
        Audit::log($deduct ? 'points.deduct' : 'points.bonus', 'point_transaction', $id, ['child' => $childId, 'points' => $points]);
        return $id;
    }

    /**
     * Batalkan markah spontan yang tersilap diberi, sekali sahaja: XP dan GP ditarik balik melalui transaksi delta.
     * Ini pembetulan rekod, bukan potongan, jadi XP turut ditarik. Rekod asal kekal dalam lejar.
     */
    public static function cancelBonus(int $familyId, int $parentId, int $txId): array
    {
        return DB::transaction(function () use ($familyId, $parentId, $txId) {
            // Kunci baris asal supaya dua tindakan serentak tidak menarik balik mata dua kali
            $tx = DB::one('SELECT * FROM point_transactions WHERE id = ? AND family_id = ? AND source = "spontaneous" FOR UPDATE', [$txId, $familyId]);
            if (!$tx) {
                throw new RuntimeException('Rekod markah tidak dijumpai.');
            }
            if (DB::value('SELECT id FROM point_transactions WHERE child_id = ? AND ref_key = ?', [$tx['child_id'], 'cancel:' . $txId])) {
                throw new RuntimeException('Markah ini telah dibatalkan.');
            }
            DB::insert('point_transactions', [
                'family_id' => $familyId, 'child_id' => $tx['child_id'], 'xp' => -(int) $tx['xp'], 'gp' => -(int) $tx['gp'],
                'source' => 'adjust', 'ref_key' => 'cancel:' . $txId,
                'reason' => mb_substr('Dibatalkan: ' . $tx['reason'], 0, 190), 'created_by' => $parentId,
            ]);
            Audit::log('points.cancel', 'point_transaction', $txId, ['child' => (int) $tx['child_id'], 'points' => (int) $tx['gp']]);
            return $tx;
        });
    }

    /**
     * Pulangkan GP bagi satu potongan, sekali sahaja. Dipanggil oleh Recovery (tugasan disahkan atau potongan tersilap)
     * dalam transaksi yang telah mengunci baris potongan.
     */
    public static function restore(int $familyId, int $parentId, int $txId, string $label): void
    {
        $tx = DB::one('SELECT * FROM point_transactions WHERE id = ? AND family_id = ? AND source = "deduction"', [$txId, $familyId]);
        if (!$tx) {
            throw new RuntimeException('Transaksi tidak dijumpai.');
        }
        if (DB::value('SELECT id FROM point_transactions WHERE child_id = ? AND ref_key = ?', [$tx['child_id'], 'restore:' . $txId])) {
            throw new RuntimeException('Potongan ini telah dipulihkan.');
        }
        DB::insert('point_transactions', [
            'family_id' => $familyId, 'child_id' => $tx['child_id'], 'xp' => 0, 'gp' => -(int) $tx['gp'],
            'source' => 'restore', 'ref_key' => 'restore:' . $txId,
            'reason' => mb_substr($label . ': ' . $tx['reason'], 0, 190), 'created_by' => $parentId,
        ]);
        Audit::log('points.restore', 'point_transaction', $txId);
    }
}
