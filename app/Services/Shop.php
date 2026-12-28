<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Audit;
use App\Support\Sql as DB;
use RuntimeException;

/**
 * Kedai GP: anak memohon, ibu bapa meluluskan, barulah GP ditolak.
 *
 * Prinsip:
 *  - Hanya GP digunakan. XP dan tahap pokok tidak berkurang, dan sasaran ganjaran (Rewards) tidak terjejas.
 *  - Permohonan yang menunggu "menempah" GP supaya anak tidak memohon melebihi bakinya.
 *  - Harga dikunci semasa memohon: janji kepada anak tidak diubah di tengah jalan.
 *  - Ganjaran yang diluluskan kekal dalam senarai ibu bapa sehingga ditanda telah diserahkan.
 *  - Item permainan ('game' berisi) tidak dimohon: ia ditebus terus melalui Games::buy().
 *  - Lejar: source 'redeem', ref_key 'redeem:{permohonan}'; pembatalan mengembalikan GP melalui transaksi delta.
 */
final class Shop
{
    public const LIMITS = ['once' => 'Sekali sahaja', 'week' => 'Sekali seminggu', 'month' => 'Sekali sebulan'];

    /** Keadaan permohonan → [label, kelas cip] */
    public const STATES = [
        'pending' => ['⏳ Menunggu kelulusan', 'g-chip-gold'],
        'approved' => ['🎉 Diluluskan, belum diserahkan', 'g-chip-purple'],
        'given' => ['✅ Telah diserahkan', 'g-chip-emerald'],
        'rejected' => ['↩️ Belum diluluskan', ''],
        'cancelled' => ['➖ Dibatalkan', ''],
    ];

    /** Cadangan: [ikon, nama, harga berbanding purata GP seminggu]. Utamakan masa bersama, pilihan dan pengalaman. */
    public const IDEAS = [
        ['🍽️', 'Pilih menu makan malam', 0.5],
        ['📖', 'Cerita tambahan sebelum tidur', 0.25],
        ['🎲', 'Pilih permainan untuk seisi keluarga', 0.5],
        ['🥰', 'Masa istimewa berdua dengan ayah atau ibu', 1],
        ['🌙', 'Tidur lewat 30 minit pada malam cuti', 1],
        ['🍦', 'Keluar makan aiskrim', 1.5],
        ['📚', 'Sebuah buku pilihan sendiri', 3],
        ['🤲', 'Pilih tempat untuk keluarga bersedekah', 0.5],
    ];

    // ================== Ganjaran dalam kedai ==================

    /** @return array<int,array> setiap ganjaran dengan 'children' (id anak; kosong jika untuk semua) */
    public static function items(int $familyId, bool $activeOnly = false): array
    {
        $items = DB::all('SELECT * FROM shop_items WHERE family_id = ?' . ($activeOnly ? ' AND is_active = 1' : '') . ' ORDER BY is_active DESC, price, id', [$familyId]);
        $by = [];
        foreach (DB::all('SELECT c.item_id, c.child_id FROM shop_item_children c JOIN shop_items i ON i.id = c.item_id WHERE i.family_id = ?', [$familyId]) as $r) {
            $by[$r['item_id']][] = (int) $r['child_id'];
        }
        return array_map(fn ($i) => $i + ['children' => $by[$i['id']] ?? []], $items);
    }

    public static function item(int $familyId, int $id): ?array
    {
        return array_column(self::items($familyId), null, 'id')[$id] ?? null;
    }

    /** Harga cadangan mengikut purata GP seminggu keluarga ini. */
    public static function ideas(array $weeklyAverage): array
    {
        $avg = $weeklyAverage ? array_sum($weeklyAverage) / count($weeklyAverage) : 0;
        $base = $avg >= 40 ? $avg : 200;
        return array_map(fn ($i) => [$i[0], $i[1], max(10, (int) round($base * $i[2], -1))], self::IDEAS);
    }

    /** @param int[] $children anak yang dipilih; semua anak aktif dipilih = untuk semua, termasuk anak yang ditambah kemudian */
    public static function save(int $familyId, int $parentId, array $d, array $children, ?array $item = null): int
    {
        $active = array_map(fn ($c) => (int) $c['id'], array_filter(FamilyService::children($familyId), fn ($c) => $c['is_active']));
        $children = array_values(array_unique(array_map('intval', $children)));
        if (!$children) {
            throw new RuntimeException('Sila pilih sekurang-kurangnya seorang anak.');
        }
        foreach ($children as $cid) {
            if (!FamilyService::child($familyId, $cid)) {
                throw new RuntimeException('Anak tidak dijumpai.');
            }
        }
        $all = !array_diff($active, $children);
        $data = (isset($d['game']) ? Games::itemData($d) : ['name' => $d['name'], 'icon' => ($d['icon'] ?? null) ?: '🎁', 'limit_per' => ($d['limit_per'] ?? null) ?: null])
            + ['note' => $d['note'] ?? null, 'price' => (int) $d['price'], 'for_all' => $all ? 1 : 0];
        return DB::transaction(function () use ($familyId, $parentId, $data, $children, $all, $item) {
            if ($item) {
                $id = (int) $item['id'];
                DB::update('shop_items', $data, 'id = :id', ['id' => $id]);
                if (isset($data['game'])) {
                    Games::syncHours($id, $data);
                }
                DB::run('DELETE FROM shop_item_children WHERE item_id = ?', [$id]);
            } else {
                $id = DB::insert('shop_items', $data + ['family_id' => $familyId, 'created_by' => $parentId]);
            }
            foreach ($all ? [] : $children as $cid) {
                DB::insert('shop_item_children', ['item_id' => $id, 'child_id' => $cid]);
            }
            Audit::log($item ? 'shop.update' : 'shop.create', 'shop_item', $id);
            return $id;
        });
    }

    /** Sembunyikan atau paparkan semula. Permohonan yang sedang menunggu tidak terjejas. */
    public static function toggle(array $item): bool
    {
        $on = !$item['is_active'];
        DB::update('shop_items', ['is_active' => $on ? 1 : 0], 'id = :id', ['id' => $item['id']]);
        Audit::log($on ? 'shop.show' : 'shop.hide', 'shop_item', (int) $item['id']);
        return $on;
    }

    public static function delete(array $item): void
    {
        if (DB::value('SELECT id FROM shop_requests WHERE item_id = ? LIMIT 1', [$item['id']]) !== null) {
            throw new RuntimeException('Ganjaran ini pernah dimohon, jadi ia hanya boleh disembunyikan supaya sejarah anak kekal.');
        }
        DB::run('DELETE FROM shop_items WHERE id = ?', [$item['id']]);
        Audit::log('shop.delete', 'shop_item', (int) $item['id']);
    }

    // ================== Kedai anak ==================

    /** @return array{gp:int,held:int,free:int} baki, GP yang ditempah oleh permohonan menunggu, dan GP yang masih boleh digunakan */
    public static function balance(int $childId): array
    {
        $gp = Progress::totals($childId)['gp'];
        $held = (int) DB::value("SELECT COALESCE(SUM(price), 0) FROM shop_requests WHERE child_id = ? AND status = 'pending'", [$childId]);
        return ['gp' => $gp, 'held' => $held, 'free' => max(0, $gp - $held)];
    }

    /** Tarikh had bermula: Isnin minggu ini, 1 hari bulan ini, atau sejak awal. */
    private static function limitFrom(string $per): string
    {
        return match ($per) {
            'week' => date('Y-m-d', strtotime('monday this week')),
            'month' => date('Y-m-01'),
            'once' => '2000-01-01',
        };
    }

    /** Tarikh ganjaran berhad boleh dimohon semula; null = tidak lagi. */
    private static function limitUntil(string $per): ?string
    {
        return match ($per) {
            'week' => date('Y-m-d', strtotime('monday next week')),
            'month' => date('Y-m-d', strtotime('first day of next month')),
            'once' => null,
        };
    }

    /**
     * Ganjaran yang boleh dilihat anak ini. state: open | short (GP belum cukup) | pending (sedang dimohon) | limit (had telah digunakan);
     * keadaan item permainan dalam Games::itemState()
     */
    public static function forChild(int $familyId, int $childId): array
    {
        $bal = self::balance($childId);
        $used = DB::all("SELECT item_id, status, DATE(created_at) AS d FROM shop_requests WHERE child_id = ? AND status IN ('pending','approved')", [$childId]);
        $games = Games::forChild($familyId, $childId);
        $items = [];
        foreach (self::items($familyId, true) as $i) {
            if ((!$i['for_all'] && !in_array($childId, $i['children'], true)) || ($i['game'] && !$games)) {
                continue;
            }
            $mine = array_filter($used, fn ($r) => (int) $r['item_id'] === (int) $i['id']);
            $limit = $i['limit_per'];
            $i['state'] = match (true) {
                $i['game'] !== null => Games::itemState($games, $i, $bal['free']),
                in_array('pending', array_column($mine, 'status'), true) => 'pending',
                $limit && array_filter($mine, fn ($r) => $r['d'] >= self::limitFrom($limit)) !== [] => 'limit',
                $bal['free'] < (int) $i['price'] => 'short',
                default => 'open',
            };
            $i['again_on'] = $i['state'] === 'limit' ? self::limitUntil($limit) : null;
            $i['short'] = max(0, (int) $i['price'] - $bal['free']);
            $i['pct'] = min(100, (int) floor($bal['free'] / max(1, (int) $i['price']) * 100));
            $items[(int) $i['id']] = $i;
        }
        return ['balance' => $bal, 'items' => $items, 'requests' => self::requests($familyId, $childId)];
    }

    /** Ringkasan untuk skrin Utama anak; null jika kedai masih kosong. */
    public static function notice(int $familyId, int $childId): ?array
    {
        $s = self::forChild($familyId, $childId);
        if (!$s['items'] && !$s['requests']) {
            return null;
        }
        $n = array_count_values(array_column($s['requests'], 'state'));
        $recent = date('Y-m-d H:i:s', strtotime('-3 days'));
        return ['owed' => $n['approved'] ?? 0, 'pending' => $n['pending'] ?? 0, 'balance' => $s['balance'],
            'rejected' => count(array_filter($s['requests'], fn ($r) => $r['state'] === 'rejected' && $r['decided_at'] >= $recent)),
            'open' => count(array_filter($s['items'], fn ($i) => $i['state'] === 'open'))];
    }

    // ================== Permohonan ==================

    /** Kunci baris anak supaya dua permohonan atau kelulusan serentak tidak menggunakan GP yang sama. */
    public static function lockChild(int $childId): void
    {
        DB::one('SELECT id FROM users WHERE id = ? FOR UPDATE', [$childId]);
    }

    public static function request(int $familyId, int $childId, int $itemId, ?string $note): int
    {
        return DB::transaction(function () use ($familyId, $childId, $itemId, $note) {
            self::lockChild($childId);
            $i = self::forChild($familyId, $childId)['items'][$itemId] ?? throw new RuntimeException('Ganjaran ini tiada dalam kedai kamu.');
            if ($i['game']) {
                throw new RuntimeException('Permainan ditebus terus, tanpa permohonan.');
            }
            match ($i['state']) {
                'pending' => throw new RuntimeException('Kamu sudah memohon ganjaran ini. Tunggu jawapan ayah atau ibu.'),
                'limit' => throw new RuntimeException('Ganjaran ini sudah kamu tebus. ' . ($i['again_on'] ? 'Boleh dimohon lagi mulai ' . tarikh($i['again_on']) . '.' : 'Ia hanya boleh ditebus sekali.')),
                'short' => throw new RuntimeException('GP kamu belum cukup. Kumpul ' . num($i['short']) . ' GP lagi!'),
                default => null,
            };
            return DB::insert('shop_requests', ['family_id' => $familyId, 'child_id' => $childId, 'item_id' => $itemId,
                'name' => $i['name'], 'icon' => $i['icon'], 'price' => $i['price'], 'child_note' => $note ? mb_substr($note, 0, 255) : null]);
        });
    }

    /** Anak menarik balik permohonan yang belum dijawab. Tiada GP yang terlibat. */
    public static function withdraw(int $familyId, int $childId, int $id): void
    {
        if (!DB::update('shop_requests', ['status' => 'cancelled'], "id = :id AND family_id = :fid AND child_id = :cid AND status = 'pending'",
            ['id' => $id, 'fid' => $familyId, 'cid' => $childId])) {
            throw new RuntimeException('Permohonan ini telah dijawab atau tidak dijumpai.');
        }
    }

    private static function lockRequest(int $familyId, int $id, string $status, string $error): array
    {
        $r = DB::one('SELECT * FROM shop_requests WHERE id = ? AND family_id = ? FOR UPDATE', [$id, $familyId]);
        if (!$r || $r['status'] !== $status) {
            throw new RuntimeException($error);
        }
        return $r;
    }

    /** Luluskan (GP ditolak sekarang) atau kembalikan dengan sebab. */
    public static function decide(int $familyId, int $parentId, int $id, bool $approve, ?string $message): array
    {
        $message = trim((string) $message) ?: null;
        if (!$approve && !$message) {
            throw new RuntimeException('Tulis sebabnya supaya anak faham mengapa permohonan ini belum diluluskan.');
        }
        return DB::transaction(function () use ($familyId, $parentId, $id, $approve, $message) {
            $r = self::lockRequest($familyId, $id, 'pending', 'Permohonan ini telah dijawab atau ditarik balik.');
            $cid = (int) $r['child_id'];
            if ($approve) {
                self::lockChild($cid);
                $gp = Progress::totals($cid)['gp'];
                if ($gp < (int) $r['price']) {
                    throw new RuntimeException('Baki GP anak kini ' . num($gp) . ', tidak cukup untuk ganjaran ini (' . num($r['price']) . ' GP).');
                }
                Tracker::settle($familyId, $cid, "redeem:$id", 0, -(int) $r['price'], 'redeem', 'Tebus: ' . $r['name'], $parentId);
            }
            DB::update('shop_requests', ['status' => $approve ? 'approved' : 'rejected', 'message' => $message ? mb_substr($message, 0, 255) : null,
                'decided_by' => $parentId, 'decided_at' => now()], 'id = :id', ['id' => $id]);
            Audit::log($approve ? 'shop.approve' : 'shop.reject', 'shop_request', $id, ['child' => $cid, 'price' => (int) $r['price']]);
            return $r;
        });
    }

    public static function give(int $familyId, int $id): void
    {
        DB::transaction(function () use ($familyId, $id) {
            $r = self::lockRequest($familyId, $id, 'approved', 'Permohonan ini belum diluluskan.');
            if ($r['given_at']) {
                throw new RuntimeException('Ganjaran ini telah pun diserahkan.');
            }
            DB::update('shop_requests', ['given_at' => now()], 'id = :id', ['id' => $id]);
            Audit::log('shop.give', 'shop_request', $id, ['child' => (int) $r['child_id']]);
        });
    }

    /** Batalkan tebusan yang telah diluluskan: semua GP dikembalikan. */
    public static function refund(int $familyId, int $parentId, int $id): array
    {
        return DB::transaction(function () use ($familyId, $parentId, $id) {
            $r = self::lockRequest($familyId, $id, 'approved', 'Tebusan ini tidak dijumpai atau telah dibatalkan.');
            Tracker::settle($familyId, (int) $r['child_id'], "redeem:$id", 0, 0, 'redeem', 'GP dikembalikan: ' . $r['name'], $parentId);
            DB::update('shop_requests', ['status' => 'cancelled', 'decided_by' => $parentId, 'decided_at' => now()], 'id = :id', ['id' => $id]);
            Audit::log('shop.refund', 'shop_request', $id, ['child' => (int) $r['child_id'], 'price' => (int) $r['price']]);
            return $r;
        });
    }

    // ================== Senarai ==================

    /** Permohonan dengan 'state' daripada STATES. Yang masih terbuka sentiasa disertakan; sejarah dihadkan. */
    public static function requests(int $familyId, ?int $childId = null, int $limit = 30): array
    {
        $sql = "SELECT r.*, u.name AS child, u.avatar, IF(r.status = 'approved' AND r.given_at IS NOT NULL, 'given', r.status) AS state
                FROM shop_requests r JOIN users u ON u.id = r.child_id WHERE r.family_id = ?" . ($childId === null ? '' : ' AND r.child_id = ?');
        $p = $childId === null ? [$familyId] : [$familyId, $childId];
        $open = "(r.status = 'pending' OR (r.status = 'approved' AND r.given_at IS NULL))";
        return array_merge(
            DB::all("$sql AND $open ORDER BY r.id", $p),
            DB::all("$sql AND NOT $open ORDER BY COALESCE(r.given_at, r.decided_at, r.updated_at) DESC, r.id DESC LIMIT $limit", $p)
        );
    }

    /** @return array{pending:int,owed:int} perkara yang menunggu ibu bapa */
    public static function waiting(int $familyId): array
    {
        $r = DB::one("SELECT COALESCE(SUM(status = 'pending'), 0) AS pending, COALESCE(SUM(status = 'approved' AND given_at IS NULL), 0) AS owed
                      FROM shop_requests WHERE family_id = ?", [$familyId]);
        return ['pending' => (int) $r['pending'], 'owed' => (int) $r['owed']];
    }
}
