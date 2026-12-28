<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Dam Ular Ilmu: dam ular tanpa dadu. Pergerakan buah hanya ditentukan oleh jawapan kuiz, bukan nasib.
 * Papan dan pusingan di sini; soalan, bilik dan hadiah dalam Together.
 *
 * Semua pemain menjawab soalan masing-masing pada pusingan yang sama, kemudian semua buah bergerak serentak, jadi tiada siapa
 * menunggu giliran dan setiap anak mendapat bilangan soalan yang sama. Sampai ke petak tamat dalam pusingan yang sama dikira seri.
 *
 *  - Jawapan betul: maju 3 hingga 6 petak mengikut kepantasan. Salah atau kehabisan masa: tidak bergerak.
 *  - Berhenti di kaki tangga: soalan seterusnya ialah soalan tangga. Betul = naik; salah = kekal di situ.
 *  - Berhenti di kepala ular: soalan seterusnya ialah soalan ular. Betul = terlepas dan terus maju; salah = turun ke ekor.
 *
 * Keadaan dalam party_rooms.board: jumps: [dari, ke][]; pos, wait (up | down | null) dan idle mengikut id anak; n: nombor pusingan;
 *  at: masa soalan dibuka; stop: had masa permainan; moves: pergerakan pusingan lepas; over: home | time | quiet
 */
final class SnakeQuiz
{
    public const GAME = 'damular';
    public const HOME = 64;
    /** Tempoh paling lama satu permainan (saat). */
    public const LENGTH = 480;
    private const MIN_STEPS = 3;
    /** Rehat antara pusingan, supaya sempat melihat buah bergerak. */
    public const REVEAL = 3000;
    /** Masa bagi telefon mengambil soalan sebelum jam soalan bermula juga. */
    private const FETCH = 3000;
    private const LAG = 2000;
    /** Pemain yang sudah melepaskan dua soalan berturut-turut hanya ditunggu selama ini. */
    private const IDLE_WAIT = 10000;
    /** Pusingan paling lama: 20 saat, 8 saat masa membaca, dan kelonggaran talian. */
    private const LONGEST = 28000 + self::FETCH + self::LAG;

    /**
     * Papan 8 x 8; petak 1 di kiri bawah dan berselang-seli arah. Kecil ke besar = tangga, besar ke kecil = ular.
     * Tiada petak yang digunakan dua kali, supaya tangga tidak berakhir di kepala ular.
     */
    public const LAYOUTS = [
        [[5, 30], [8, 24], [22, 40], [38, 54], [47, 61], [18, 4], [32, 16], [48, 31], [57, 42], [60, 28]],
        [[3, 31], [7, 24], [12, 29], [22, 38], [42, 61], [23, 6], [30, 13], [50, 35], [57, 41], [62, 28]],
        [[5, 23], [8, 24], [14, 35], [17, 48], [26, 53], [27, 13], [34, 18], [45, 29], [58, 41], [60, 47]],
    ];

    public static function is(string $game): bool
    {
        return $game === self::GAME;
    }

    /** @param int[] $children */
    public static function start(array $children, int $at): array
    {
        $each = fn ($v) => array_fill_keys($children, $v);
        return ['jumps' => self::LAYOUTS[random_int(0, count(self::LAYOUTS) - 1)], 'pos' => $each(1), 'wait' => $each(null), 'idle' => $each(0),
            'n' => 0, 'at' => $at, 'stop' => $at + self::LENGTH * 1000, 'moves' => [], 'over' => null];
    }

    /** Petak hujung tangga atau ekor ular yang bermula di petak ini. */
    public static function jump(array $b, int $square): ?int
    {
        return array_column($b['jumps'], 1, 0)[$square] ?? null;
    }

    /**
     * Bilangan langkah bagi jawapan betul: 6 dalam suku pertama masa, kemudian 5, 4 dan 3.
     * Saat pertama tidak dikira supaya talian yang perlahan tidak merugikan. Had masa adik lebih panjang, jadi setiap sukunya juga.
     */
    public static function steps(int $spent, int $limit): int
    {
        return self::MIN_STEPS + 3 - min(3, intdiv(4 * max(0, $spent - 1000), $limit * 1000));
    }

    /** Masa soalan mula dikira bagi telefon yang mengambilnya pada $now. */
    public static function clock(array $b, int $now): int
    {
        return min($now, $b['at'] + self::FETCH);
    }

    /** Soalan pusingan ini sudah dijawab (atau masanya tamat di telefon). */
    private static function replied(array $b, array $q): bool
    {
        return ($q['n'] ?? -1) === $b['n'] && isset($q['picked']);
    }

    /**
     * Bolehkah pusingan ini ditutup?
     * @param array<int,array> $questions id anak => soalan semasa
     * @param int[] $away anak yang telefonnya terputus
     */
    public static function due(array $b, array $questions, array $away, int $now): bool
    {
        if ($b['over'] || $now < $b['at']) {
            return (bool) $b['over'];
        }
        foreach ($questions as $id => $q) {
            $until = $b['at'] + ($b['idle'][$id] >= 2 ? self::IDLE_WAIT : self::FETCH + $q['limit'] * 1000 + self::LAG);
            if (!self::replied($b, $q) && !in_array($id, $away, true) && $now < $until) {
                return false;
            }
        }
        return true;
    }

    /** Gerakkan semua buah dan buka pusingan seterusnya. @param array<int,array> $questions id anak => soalan semasa */
    public static function close(array $b, array $questions, int $now): array
    {
        $b['moves'] = [];
        foreach ($questions as $id => $q) {
            $b['idle'][$id] = self::replied($b, $q) && $q['picked'] >= 0 ? 0 : $b['idle'][$id] + 1;
            if (self::replied($b, $q)) { // telefon yang terputus tidak digelongsorkan oleh ular
                [$b['pos'][$id], $b['wait'][$id], $b['moves'][$id]] = self::move($b, $b['pos'][$id], $b['wait'][$id], $q['ok'], $q['steps'] ?? 0);
            }
        }
        $b['n']++;
        $b['at'] = $now + self::REVEAL;
        $b['over'] = match (true) {
            max($b['pos']) >= self::HOME => 'home',
            count(array_filter($b['idle'], fn ($n) => $n < 3)) < 2 => 'quiet',
            // Pusingan baharu hanya dibuka jika semua sempat menjawabnya
            $b['at'] + self::LONGEST > $b['stop'] => 'time',
            default => null,
        };
        return $b;
    }

    /** @return array{0:int,1:?string,2:array} petak, soalan khas seterusnya, dan pergerakan untuk paparan */
    private static function move(array $b, int $from, ?string $wait, bool $ok, int $steps): array
    {
        [$kind, $to] = match (true) {
            $wait === 'up' && $ok => ['climb', self::jump($b, $from)],
            $wait === 'down' && !$ok => ['slide', self::jump($b, $from)],
            $wait !== 'up' && $ok => ['walk', min(self::HOME, $from + $steps)],
            default => ['stay', $from],
        };
        $next = $kind === 'walk' ? self::jump($b, $to) : null;
        return [$to, $next === null ? null : ($next > $to ? 'up' : 'down'), ['kind' => $kind, 'from' => $from, 'to' => $to]];
    }

    /** @param array<int,array> $questions id anak => soalan semasa */
    public static function view(array $b, array $questions, int $now): array
    {
        return ['jumps' => $b['jumps'], 'pos' => (object) $b['pos'], 'wait' => (object) $b['wait'], 'n' => $b['n'], 'moves' => (object) $b['moves'], 'over' => $b['over'],
            'opens_in' => max(0, $b['at'] - $now), 'ready' => array_keys(array_filter($questions, fn ($q) => self::replied($b, $q)))];
    }
}
