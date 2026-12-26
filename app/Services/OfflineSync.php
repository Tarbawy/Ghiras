<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Sql as DB;
use Illuminate\Database\UniqueConstraintViolationException;
use RuntimeException;

/**
 * Rekod amalan luar talian (lihat public/assets/js/segerak.js).
 *
 * Telefon menyimpan rekod dan menghantarnya ke laluan biasa apabila talian pulih, bersama kod rawak, anak yang menandanya
 * dan hari ia ditanda. Rekod yang sama mungkin sampai dua kali (cth. talian putus sebelum jawapan diterima), jadi setiap kod diterima sekali sahaja.
 */
final class OfflineSync
{
    /** Rekod luar talian diterima sehingga sekian hari selepas ditanda. */
    public const KEEP_DAYS = 7;

    /**
     * Hari rekod ini ditanda menurut telefon. Jam atau zon masa telefon boleh berbeza sehari daripada pelayan (cth. semasa di luar negara),
     * jadi rekod tidak dianggap ditanda sebelum tarikh amalannya atau selepas hari ini.
     */
    public static function madeOn(?string $date, string $logDate): string
    {
        $today = today_str();
        $day = fn (int $n) => date('Y-m-d', strtotime("$n days"));
        if ($date !== null && ($date > $day(1) || $date < $day(-self::KEEP_DAYS))) {
            throw new RuntimeException('Rekod ini disimpan dalam telefon terlalu lama, atau tarikh telefon tidak betul.');
        }
        return min($today, max($date ?? $today, $logDate));
    }

    /**
     * Jalankan $fn sekali sahaja bagi setiap kod. Jika $fn gagal, kod itu tidak dikira telah digunakan.
     * @return array hasil $fn, atau ['again' => true] jika rekod ini telah diterima
     */
    public static function once(int $childId, ?string $op, callable $fn): array
    {
        if ($op === null) {
            return $fn();
        }
        try {
            return DB::transaction(function () use ($childId, $op, $fn) {
                DB::insert('sync_ops', ['child_id' => $childId, 'op' => $op]);
                return $fn();
            });
        } catch (UniqueConstraintViolationException $e) {
            if (!str_contains($e->getSql(), 'sync_ops')) {
                throw $e;
            }
            return ['again' => true];
        }
    }

    /**
     * Bekalan untuk skrin rekod luar talian: amalan anak dari had rekod lewat hingga beberapa hari akan datang.
     * Disimpan pada peranti yang mungkin dikongsi, jadi sebab sesuatu amalan dikunci (cth. uzur) tidak disertakan.
     */
    public static function pack(int $familyId, int $childId): array
    {
        $days = [];
        for ($i = -Settings::int($familyId, 'backfill_days'); $i < self::KEEP_DAYS; $i++) {
            $date = date('Y-m-d', strtotime("$i days"));
            $items = Progress::dayItems($childId, $date);
            $rows = [];
            foreach (array_merge($items['scheduled'], $items['repeatable']) as $it) {
                $again = $it['kind'] === 'repeatable';
                $log = $it['log'] ?? null;
                $locked = $it['verification'] === 'parent' || (!$again && $log && Tracker::lockedForChild($log, $childId));
                $written = $log && ($log['details'] || $log['note'] || $log['photo_path']);
                $rows[] = [
                    'id' => (int) $it['activity_id'], 'name' => $it['name'], 'icon' => $it['icon'] ?: '📌', 'domain' => $again ? null : $it['domain_icon'] . ' ' . $it['domain_name'],
                    'again' => $again, 'unit' => $it['per_unit'] ? $it['unit_label'] : null, 'target' => (int) $it['target_qty'],
                    // tick: boleh ditanda di sini; form: perlukan borang, nota atau gambar; lock: tidak boleh diubah anak
                    'mode' => $locked ? 'lock' : (ActivityForms::needsEntry($it) || $written ? 'form' : 'tick'),
                    'status' => $again || !$log ? null : (in_array($log['status'], ['done', 'partial', 'pending', 'rejected'], true) ? $log['status'] : 'locked'),
                    'count' => $again ? count($it['logs']) : 0,
                ];
            }
            $days[$date] = $rows;
        }
        return $days;
    }
}
