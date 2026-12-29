<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Audit;
use App\Support\Sql as DB;
use RuntimeException;

/**
 * Masa Main bersama yang dianugerahkan oleh ibu bapa atas sesuatu kerja.
 *
 *  - Ia di luar had minit sehari (Games): had harian digunakan dahulu, kemudian masa anugerah, jadi anugerah tidak hangus.
 *  - Hanya untuk permainan bersama (Together), bukan permainan dalam kedai. Waktu bermain dan had GP sehari tetap terpakai.
 *  - Anak yang had hariannya 0 pun boleh bermain dengan masa ini. Tiada XP atau GP terlibat.
 */
final class PlayGifts
{
    public const MIN = 5;
    public const MAX = 120;

    /** Baki masa anugerah (saat). */
    public static function left(int $childId): int
    {
        return (int) DB::value('SELECT COALESCE(SUM(left_sec), 0) FROM play_gifts WHERE child_id = ? AND cancelled_at IS NULL', [$childId]);
    }

    /** Anugerah terbaharu yang belum digunakan langsung, untuk skrin Utama anak. */
    public static function news(int $childId): ?array
    {
        return DB::one('SELECT * FROM play_gifts WHERE child_id = ? AND cancelled_at IS NULL AND left_sec = minutes * 60 ORDER BY id DESC LIMIT 1', [$childId]);
    }

    /** @param int[] $childIds */
    public static function give(int $familyId, int $parentId, array $childIds, int $minutes, string $reason): void
    {
        DB::transaction(function () use ($familyId, $parentId, $childIds, $minutes, $reason) {
            foreach (array_unique($childIds) as $cid) {
                if (!(FamilyService::child($familyId, $cid)['is_active'] ?? false)) {
                    throw new RuntimeException('Anak tidak dijumpai.');
                }
                $id = DB::insert('play_gifts', ['family_id' => $familyId, 'child_id' => $cid, 'given_by' => $parentId, 'reason' => $reason, 'minutes' => $minutes, 'left_sec' => $minutes * 60]);
                Audit::log('playtime.give', 'play_gift', $id, ['child' => $cid, 'minutes' => $minutes]);
            }
        });
    }

    /** Batalkan baki yang belum digunakan. */
    public static function cancel(int $familyId, int $id): void
    {
        $n = DB::run('UPDATE play_gifts SET cancelled_at = ? WHERE id = ? AND family_id = ? AND cancelled_at IS NULL AND left_sec > 0', [now(), $id, $familyId]);
        if (!$n) {
            throw new RuntimeException('Masa ini tidak dijumpai atau sudah habis digunakan.');
        }
        Audit::log('playtime.cancel', 'play_gift', $id);
    }

    /** Tolak masa yang dimainkan, anugerah paling lama dahulu. Dipanggil dalam transaksi. @return int saat yang tidak dapat ditolak */
    public static function spend(int $childId, int $seconds): int
    {
        if ($seconds <= 0) {
            return 0;
        }
        foreach (DB::all('SELECT id, left_sec FROM play_gifts WHERE child_id = ? AND left_sec > 0 AND cancelled_at IS NULL ORDER BY id FOR UPDATE', [$childId]) as $g) {
            $use = min($seconds, (int) $g['left_sec']);
            DB::update('play_gifts', ['left_sec' => $g['left_sec'] - $use], 'id = :id', ['id' => $g['id']]);
            $seconds -= $use;
        }
        return $seconds;
    }

    public static function history(int $familyId, int $limit = 30): array
    {
        return DB::all("SELECT g.*, u.name AS child, u.avatar FROM play_gifts g JOIN users u ON u.id = g.child_id WHERE g.family_id = ? ORDER BY g.id DESC LIMIT $limit", [$familyId]);
    }
}
