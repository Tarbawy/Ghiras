<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Audit;
use App\Support\Sql as DB;
use RuntimeException;

/**
 * Permainan dalam kedai ganjaran: anak menebus GP dengan masa bermain.
 *
 * Prinsip:
 *  - Permainan ialah ganjaran selepas amalan: bermain tidak sekali-kali memberi XP, GP atau lencana.
 *  - Lulus secara automatik, tetapi hanya dalam had ibu bapa: permainan yang dipilih, harga, sesi sehari dan waktu.
 *  - Masa dikira oleh pelayan dan boleh dijeda, supaya anak tidak rugi apabila dipanggil solat atau membantu di rumah.
 *  - Baki masa kekal hingga digunakan. Sesi baharu hanya boleh ditebus selepas sesi lama habis.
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
    public const MAX_PER_DAY = 6;
    /** Telefon melapor setiap BEAT saat. Jika laporan terhenti, hanya sehingga GRACE saat ditolak. */
    public const BEAT = 15;
    public const GRACE = 40;

    // ================== Tetapan ibu bapa ==================

    /** @return array{on:bool,minutes:int,from:string,until:string} */
    public static function settings(int $familyId): array
    {
        return ['on' => (bool) Settings::int($familyId, 'games_on'), 'minutes' => Settings::int($familyId, 'games_minutes'),
            'from' => Settings::get($familyId, 'games_from'), 'until' => Settings::get($familyId, 'games_until')];
    }

    /** Permainan yang dicadangkan mengikut umur; anak 13 tahun ke atas mendapat permainan sekolah menengah. */
    public static function suggested(?int $age): array
    {
        $level = $age !== null && $age >= 13 ? 'menengah' : 'rendah';
        return array_map('strval', array_keys(array_filter(self::LIST, fn ($g) => $g[3] === $level)));
    }

    private static function decode(array $rule): array
    {
        $games = array_map('strval', json_decode($rule['games'], true));
        return ['games' => array_values(array_filter($games, fn ($g) => isset(self::LIST[$g]))), 'price' => (int) $rule['price'], 'per_day' => (int) $rule['per_day']];
    }

    /** Peraturan setiap anak aktif; 'saved' salah bagi cadangan yang belum disimpan. */
    public static function rules(int $familyId): array
    {
        $saved = array_column(DB::all('SELECT * FROM game_rules WHERE family_id = ?', [$familyId]), null, 'child_id');
        $average = Rewards::weeklyAverage($familyId);
        $out = [];
        foreach (FamilyService::children($familyId) as $c) {
            if (!$c['is_active']) {
                continue;
            }
            $avg = $average[$c['id']] ?? 0;
            $rule = isset($saved[$c['id']]) ? self::decode($saved[$c['id']])
                : ['games' => self::suggested(age($c['birth_date'])), 'price' => max(10, (int) round($avg * 0.1, -1)), 'per_day' => 1];
            $out[(int) $c['id']] = $rule + ['child' => $c, 'average' => $avg, 'saved' => isset($saved[$c['id']])];
        }
        return $out;
    }

    /** @param array<int,array{games?:string[],price:int,per_day:int}> $rules id anak => peraturan */
    public static function saveSettings(int $familyId, array $d, array $rules): void
    {
        if ($d['from'] >= $d['until']) {
            throw new RuntimeException('Waktu tamat mesti selepas waktu mula.');
        }
        DB::transaction(function () use ($familyId, $d, $rules) {
            foreach (['on' => $d['on'] ? '1' : '0', 'minutes' => (string) $d['minutes'], 'from' => $d['from'], 'until' => $d['until']] as $k => $v) {
                Settings::set($familyId, "games_$k", $v);
            }
            foreach ($rules as $cid => $r) {
                if (!FamilyService::child($familyId, (int) $cid)) {
                    throw new RuntimeException('Anak tidak dijumpai.');
                }
                $games = array_values(array_intersect(array_map('strval', array_keys(self::LIST)), $r['games'] ?? []));
                $data = ['games' => json_encode($games), 'price' => (int) $r['price'], 'per_day' => (int) $r['per_day']];
                if (DB::value('SELECT id FROM game_rules WHERE child_id = ?', [$cid]) !== null) {
                    DB::update('game_rules', $data, 'child_id = :cid', ['cid' => $cid]);
                } else {
                    DB::insert('game_rules', $data + ['family_id' => $familyId, 'child_id' => (int) $cid]);
                }
            }
            Audit::log('games.settings');
        });
    }

    // ================== Anak ==================

    /** Saat waktu bermain bermula dan tamat pada hari $day. */
    private static function window(array $settings, \DateTimeInterface $day): array
    {
        $at = fn (string $time) => strtotime($day->format('Y-m-d') . ' ' . $time);
        return [$at($settings['from']), $at($settings['until'])];
    }

    /**
     * Keadaan permainan bagi anak ini; null jika ibu bapa menutupnya.
     * state: play (ada masa bermain) | closed (luar waktu) | limit (had hari ini) | short (GP belum cukup) | open (boleh menebus)
     */
    public static function forChild(int $familyId, int $childId): ?array
    {
        $s = self::settings($familyId);
        $rule = $s['on'] ? DB::one('SELECT * FROM game_rules WHERE family_id = ? AND child_id = ?', [$familyId, $childId]) : null;
        $rule = $rule ? self::decode($rule) : null;
        if (!$rule || !$rule['games']) {
            return null;
        }
        $session = DB::one('SELECT * FROM game_sessions WHERE child_id = ? AND left_sec > 0 AND refunded_at IS NULL ORDER BY id DESC LIMIT 1', [$childId]);
        $today = now()->toDateString();
        $used = (int) DB::value('SELECT COUNT(*) FROM game_sessions WHERE child_id = ? AND refunded_at IS NULL AND counted_on = ?', [$childId, $today]);
        [$from, $until] = self::window($s, now());
        $t = now()->getTimestamp();
        $free = Shop::balance($childId)['free'];
        $state = match (true) {
            $t < $from || $t >= $until => 'closed',
            $session !== null => 'play',
            $used >= $rule['per_day'] => 'limit',
            $free < $rule['price'] => 'short',
            default => 'open',
        };
        return $rule + $s + ['state' => $state, 'left' => $session ? self::left($session, $s) : 0, 'used' => $used,
            'remaining' => max(0, $rule['per_day'] - $used), 'free' => $free, 'short' => max(0, $rule['price'] - $free)];
    }

    /** Tebus satu sesi. GP ditolak terus kerana ibu bapa telah menetapkan hadnya. */
    public static function buy(int $familyId, int $childId): int
    {
        return DB::transaction(function () use ($familyId, $childId) {
            Shop::lockChild($childId);
            $g = self::forChild($familyId, $childId) ?? throw new RuntimeException('Permainan belum dibuka untuk kamu.');
            match (true) {
                $g['left'] > 0 => throw new RuntimeException('Kamu masih ada masa bermain. Habiskan dahulu.'),
                $g['state'] === 'closed' => throw new RuntimeException('Sekarang bukan waktu bermain. ' . self::hours($g)),
                $g['state'] === 'limit' => throw new RuntimeException('Cukup untuk hari ini. Jumpa lagi esok, in sya Allah!'),
                $g['state'] === 'short' => throw new RuntimeException('GP kamu belum cukup. Kumpul ' . num($g['short']) . ' GP lagi!'),
                default => null,
            };
            $id = DB::insert('game_sessions', ['family_id' => $familyId, 'child_id' => $childId, 'price' => $g['price'],
                'minutes' => $g['minutes'], 'left_sec' => $g['minutes'] * 60, 'counted_on' => now()->toDateString()]);
            Tracker::settle($familyId, $childId, "play:$id", 0, -$g['price'], 'redeem', "Masa bermain {$g['minutes']} minit", $childId);
            return $id;
        });
    }

    public static function hours(array $settings): string
    {
        return 'Permainan dibuka dari ' . jam($settings['from']) . ' hingga ' . jam($settings['until']) . '.';
    }

    /** Baki saat selepas menolak masa yang berlalu sejak laporan terakhir. */
    private static function left(array $session, array $settings): int
    {
        if (!$session['ticked_at']) {
            return (int) $session['left_sec'];
        }
        $since = new \DateTimeImmutable($session['ticked_at']);
        $end = min(now()->getTimestamp(), self::window($settings, $since)[1]);
        $left = (int) $session['left_sec'] - max(0, min($end - $since->getTimestamp(), self::GRACE));
        return $left > 2 ? $left : 0; // baki sesaat dua akibat pembundaran bukan masa bermain
    }

    /**
     * Jam permainan: 'start' memulakan atau menyambung, 'beat' laporan berkala, 'pause' menjeda.
     * @return array{state:string,left:int} state: run | paused | over (masa habis) | closed (waktu bermain tamat) | off (ditutup ibu bapa)
     */
    public static function clock(int $familyId, int $childId, string $action): array
    {
        return DB::transaction(function () use ($familyId, $childId, $action) {
            $row = DB::one('SELECT * FROM game_sessions WHERE child_id = ? AND family_id = ? AND left_sec > 0 AND refunded_at IS NULL ORDER BY id DESC LIMIT 1 FOR UPDATE', [$childId, $familyId]);
            if (!$row) {
                return ['state' => 'over', 'left' => 0];
            }
            $g = self::forChild($familyId, $childId);
            $left = self::left($row, self::settings($familyId));
            $state = match (true) {
                $left <= 0 => 'over',
                !$g => 'off',
                $g['state'] === 'closed' => 'closed',
                $action === 'start', $action === 'beat' && $row['ticked_at'] !== null => 'run',
                default => 'paused',
            };
            // Baki semalam yang masih separuh atau lebih dikira dalam had hari ini; baki kecil tidak merugikan anak
            $today = now()->toDateString();
            $count = $state === 'run' && $row['counted_on'] < $today && $left >= $row['minutes'] * 30 ? ['counted_on' => $today] : [];
            DB::update('game_sessions', ['left_sec' => $left, 'ticked_at' => $state === 'run' ? now() : null] + $count, 'id = :id', ['id' => $row['id']]);
            // Telefon berhenti sendiri pada waktu tamat, walaupun baki masa lebih panjang
            $close = self::window(self::settings($familyId), now())[1] - now()->getTimestamp();
            return ['state' => $state, 'left' => $left] + ($state === 'run' ? ['closes' => $close] : []);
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
