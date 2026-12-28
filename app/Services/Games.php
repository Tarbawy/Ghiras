<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Audit;
use App\Support\Sql as DB;
use RuntimeException;

/**
 * Permainan sebagai item dalam Kedai GP: anak menebus GP dengan masa bermain.
 *
 * Prinsip:
 *  - Permainan ialah ganjaran selepas amalan: bermain tidak sekali-kali memberi XP, GP atau lencana.
 *    (Permainan bersama adik-beradik berasingan: ia percuma dan memberi GP dalam had sehari. Lihat Together.)
 *  - Setiap item kedai (shop_items.game) ialah satu permainan dengan harga, tempoh dan waktunya sendiri.
 *  - Lulus secara automatik, tetapi dalam had minit sehari bagi setiap anak, untuk semua permainan.
 *  - Masa dikira oleh pelayan dan boleh dijeda, supaya anak tidak rugi apabila dipanggil solat atau membantu di rumah.
 *  - Baki masa kekal hingga digunakan. Masa baharu hanya boleh ditebus selepas masa lama habis.
 *  - Lejar: source 'redeem', ref_key 'play:{sesi}', xp 0; pemulangan melalui transaksi delta.
 */
final class Games
{
    /** kod => [ikon, nama, penerangan, peringkat] */
    public const LIST = [
        'ular' => ['🐍', 'Ular', 'Makan buah dan jadi panjang', 'rendah'],
        'kad' => ['🧠', 'Padanan kad', 'Jawi, Asmaul Husna dan haiwan', 'rendah'],
        '2048' => ['🔢', '2048', 'Gabungkan nombor yang sama', 'menengah'],
        'sudoku' => ['🧩', 'Sudoku', 'Isi 1 hingga 9 tanpa berulang', 'menengah'],
    ];

    public const LEVELS = ['rendah' => 'Sekolah rendah', 'menengah' => 'Sekolah menengah'];
    public const MINUTES = [5, 10, 15, 20, 30];
    /** Had minit sehari bagi anak yang hadnya belum ditetapkan, dan had paling tinggi yang boleh ditetapkan. */
    public const DAILY = 30;
    public const DAILY_MAX = 180;
    /** Telefon melapor setiap BEAT saat. Jika laporan terhenti, hanya sehingga GRACE saat ditolak. */
    public const BEAT = 15;
    public const GRACE = 40;

    // ================== Tetapan ibu bapa ==================

    public static function isOn(int $familyId): bool
    {
        return (bool) Settings::int($familyId, 'games_on');
    }

    /** @return array<int,int> id anak => minit sehari; 0 = tiada permainan untuk anak ini */
    public static function limits(int $familyId): array
    {
        $saved = array_column(DB::all('SELECT child_id, daily_minutes FROM game_rules WHERE family_id = ?', [$familyId]), 'daily_minutes', 'child_id');
        $out = [];
        foreach (FamilyService::children($familyId) as $c) {
            $out[(int) $c['id']] = (int) ($saved[$c['id']] ?? self::DAILY);
        }
        return $out;
    }

    /** @param array<int,int> $limits id anak => minit sehari */
    public static function saveSettings(int $familyId, bool $on, array $limits): void
    {
        DB::transaction(function () use ($familyId, $on, $limits) {
            Settings::set($familyId, 'games_on', $on ? '1' : '0');
            foreach ($limits as $cid => $minutes) {
                if (!FamilyService::child($familyId, (int) $cid)) {
                    throw new RuntimeException('Anak tidak dijumpai.');
                }
                DB::run('INSERT INTO game_rules (family_id, child_id, daily_minutes, created_at, updated_at) VALUES (?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE daily_minutes = VALUES(daily_minutes), updated_at = VALUES(updated_at)', [$familyId, (int) $cid, (int) $minutes, now(), now()]);
            }
            Audit::log('games.settings');
        });
    }

    /** Data item kedai bagi satu permainan. Nama dan ikon mengikut permainan. */
    public static function itemData(array $d): array
    {
        $g = self::LIST[$d['game']] ?? throw new RuntimeException('Permainan tidak dijumpai.');
        if ($d['opens_at'] >= $d['closes_at']) {
            throw new RuntimeException('Waktu tamat mesti selepas waktu mula.');
        }
        return ['name' => $g[1], 'icon' => $g[0], 'game' => (string) $d['game'], 'minutes' => (int) $d['minutes'],
            'opens_at' => $d['opens_at'], 'closes_at' => $d['closes_at'], 'limit_per' => null];
    }

    /** Waktu baharu turut terpakai pada masa yang sudah ditebus tetapi belum habis. */
    public static function syncHours(int $itemId, array $data): void
    {
        DB::update('game_sessions', ['opens_at' => $data['opens_at'], 'closes_at' => $data['closes_at']], 'item_id = :id AND left_sec > 0', ['id' => $itemId]);
    }

    // ================== Anak ==================

    /** Saat waktu bermain bermula dan tamat pada hari $day. */
    private static function window(array $row, \DateTimeInterface $day): array
    {
        $at = fn (string $time) => strtotime($day->format('Y-m-d') . ' ' . $time);
        return [$at($row['opens_at']), $at($row['closes_at'])];
    }

    private static function within(array $row): bool
    {
        [$from, $until] = self::window($row, now());
        $t = now()->getTimestamp();
        return $t >= $from && $t < $until;
    }

    private static function openSession(int $childId, bool $lock = false): ?array
    {
        return DB::one('SELECT * FROM game_sessions WHERE child_id = ? AND left_sec > 0 AND refunded_at IS NULL ORDER BY id DESC LIMIT 1' . ($lock ? ' FOR UPDATE' : ''), [$childId]);
    }

    /**
     * Masa bermain anak ini; null jika ibu bapa menutup permainan.
     * state: play (ada baki dan dalam waktu) | closed (ada baki, luar waktu) | none (tiada baki)
     * @return array{state:string,left:int,item:?int,games:string[],opens_at:?string,closes_at:?string,daily:int,room:int}|null room: saat yang tinggal dalam had hari ini
     */
    public static function forChild(int $familyId, int $childId): ?array
    {
        $daily = self::isOn($familyId) ? self::limits($familyId)[$childId] ?? 0 : 0;
        if ($daily === 0) {
            return null;
        }
        $s = self::openSession($childId);
        $left = $s ? self::left($s) : 0;
        $s = $left > 0 ? $s : null;
        $played = (int) DB::value('SELECT seconds FROM game_days WHERE child_id = ? AND day = ?', [$childId, now()->toDateString()]);
        return ['state' => $s ? (self::within($s) ? 'play' : 'closed') : 'none', 'left' => $left, 'item' => $s && $s['item_id'] ? (int) $s['item_id'] : null,
            'games' => $s ? self::codes($s) : [], 'opens_at' => $s['opens_at'] ?? null, 'closes_at' => $s['closes_at'] ?? null,
            'daily' => $daily, 'room' => max(0, $daily * 60 - $played)];
    }

    /** @return string[] kod permainan bagi satu sesi */
    public static function codes(array $session): array
    {
        return array_values(array_filter(array_map('strval', json_decode($session['games'] ?? '[]', true)), fn ($g) => isset(self::LIST[$g])));
    }

    /**
     * Keadaan satu item permainan bagi anak: play | saved (ada baki, luar waktu) | busy (baki permainan lain belum habis)
     * | closed (luar waktu) | daily (melebihi had hari ini) | short (GP belum cukup) | open
     */
    public static function itemState(array $g, array $item, int $freeGp): string
    {
        return match (true) {
            $g['left'] > 0 && $g['item'] === (int) $item['id'] => $g['state'] === 'play' ? 'play' : 'saved',
            $g['left'] > 0 => 'busy',
            !self::within($item) => 'closed',
            $g['room'] < $item['minutes'] * 60 => 'daily',
            $freeGp < (int) $item['price'] => 'short',
            default => 'open',
        };
    }

    /** Tebus satu item permainan. GP ditolak terus kerana ibu bapa telah menetapkan hadnya. Memulangkan kod permainan. */
    public static function buy(int $familyId, int $childId, int $itemId): string
    {
        return DB::transaction(function () use ($familyId, $childId, $itemId) {
            Shop::lockChild($childId);
            if ($row = self::openSession($childId, true)) {
                self::tally($row, false); // masa terakhir yang belum dilaporkan turut dikira dalam had hari ini
            }
            $i = Shop::forChild($familyId, $childId)['items'][$itemId] ?? null;
            if (!$i || !$i['game']) {
                throw new RuntimeException('Permainan ini tiada dalam kedai kamu.');
            }
            match ($i['state']) {
                'play', 'saved', 'busy' => throw new RuntimeException('Kamu masih ada masa bermain. Habiskan dahulu.'),
                'closed' => throw new RuntimeException('Sekarang bukan waktu bermain. ' . self::hours($i)),
                'daily' => throw new RuntimeException('Masa bermain kamu hari ini tidak cukup untuk permainan ini. Jumpa lagi esok, in sya Allah!'),
                'short' => throw new RuntimeException('GP kamu belum cukup. Kumpul ' . num($i['short']) . ' GP lagi!'),
                default => null,
            };
            $id = DB::insert('game_sessions', ['family_id' => $familyId, 'child_id' => $childId, 'item_id' => $itemId, 'games' => json_encode([$i['game']]),
                'price' => $i['price'], 'minutes' => $i['minutes'], 'left_sec' => $i['minutes'] * 60, 'opens_at' => $i['opens_at'], 'closes_at' => $i['closes_at']]);
            Tracker::settle($familyId, $childId, "play:$id", 0, -(int) $i['price'], 'redeem', "Bermain {$i['name']} {$i['minutes']} minit", $childId);
            return $i['game'];
        });
    }

    public static function hours(array $row): string
    {
        return 'Dibuka dari ' . jam($row['opens_at']) . ' hingga ' . jam($row['closes_at']) . '.';
    }

    /** Baki saat selepas menolak masa yang berlalu sejak laporan terakhir. */
    private static function left(array $session): int
    {
        if (!$session['ticked_at']) {
            return (int) $session['left_sec'];
        }
        $since = new \DateTimeImmutable($session['ticked_at']);
        $end = min(now()->getTimestamp(), self::window($session, $since)[1]);
        $left = (int) $session['left_sec'] - max(0, min($end - $since->getTimestamp(), self::GRACE));
        return $left > 2 ? $left : 0; // baki sesaat dua akibat pembundaran bukan masa bermain
    }

    /** Tambah masa yang dimainkan pada hari itu; permainan bersama (Together) berkongsi had sehari yang sama. */
    public static function addPlayed(int $childId, string $day, int $seconds): void
    {
        DB::run('INSERT INTO game_days (child_id, day, seconds, created_at, updated_at) VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE seconds = seconds + VALUES(seconds), updated_at = VALUES(updated_at)', [$childId, $day, $seconds, now(), now()]);
    }

    /** Simpan baki terkini dan tambah masa yang dimainkan pada hari itu. */
    private static function tally(array $row, bool $running): int
    {
        $left = self::left($row);
        $spent = (int) $row['left_sec'] - $left;
        if ($spent > 0) {
            self::addPlayed((int) $row['child_id'], substr($row['ticked_at'], 0, 10), $spent);
        }
        DB::update('game_sessions', ['left_sec' => $left, 'ticked_at' => $running && $left > 0 ? now() : null], 'id = :id', ['id' => $row['id']]);
        return $left;
    }

    /**
     * Jam permainan: 'start' memulakan atau menyambung, 'beat' laporan berkala, 'pause' menjeda.
     * @return array{state:string,left:int} state: run | paused | over (masa habis) | closed (waktu bermain tamat) | off (ditutup ibu bapa)
     */
    public static function clock(int $familyId, int $childId, string $action): array
    {
        return DB::transaction(function () use ($familyId, $childId, $action) {
            $row = self::openSession($childId, true);
            if (!$row || (int) $row['family_id'] !== $familyId) {
                return ['state' => 'over', 'left' => 0];
            }
            $g = self::forChild($familyId, $childId);
            $state = match (true) {
                self::left($row) <= 0 => 'over',
                !$g => 'off',
                $g['state'] === 'closed' => 'closed',
                $action === 'start', $action === 'beat' && $row['ticked_at'] !== null => 'run',
                default => 'paused',
            };
            $left = self::tally($row, $state === 'run');
            // Telefon berhenti sendiri pada waktu tamat, walaupun baki masa lebih panjang
            return ['state' => $state, 'left' => $left] + ($state === 'run' ? ['closes' => self::window($row, now())[1] - now()->getTimestamp()] : []);
        });
    }

    // ================== Rekod untuk ibu bapa ==================

    public static function sessions(int $familyId, int $limit = 20): array
    {
        return DB::all("SELECT s.*, u.name AS child, u.avatar FROM game_sessions s JOIN users u ON u.id = s.child_id
                        WHERE s.family_id = ? ORDER BY s.id DESC LIMIT $limit", [$familyId]);
    }

    /** Pulangkan GP bagi satu sesi (cth. telefon rosak). Baki masanya dibatalkan. */
    public static function refund(int $familyId, int $parentId, int $id): array
    {
        return DB::transaction(function () use ($familyId, $parentId, $id) {
            $r = DB::one('SELECT * FROM game_sessions WHERE id = ? AND family_id = ? AND refunded_at IS NULL FOR UPDATE', [$id, $familyId])
                ?? throw new RuntimeException('Sesi ini tidak dijumpai atau GP telah dikembalikan.');
            DB::update('game_sessions', ['refunded_at' => now(), 'ticked_at' => null], 'id = :id', ['id' => $id]);
            Tracker::settle($familyId, (int) $r['child_id'], "play:$id", 0, 0, 'redeem', 'GP dikembalikan: masa bermain', $parentId);
            Audit::log('games.refund', 'game_session', $id, ['child' => (int) $r['child_id'], 'price' => (int) $r['price']]);
            return $r;
        });
    }
}
