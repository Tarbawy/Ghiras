<?php
declare(strict_types=1);

namespace App\Services;

use App\Services\Boards\Checkers;
use App\Services\Boards\Chess;
use RuntimeException;

/**
 * Perlawanan papan dua orang (Dam dan Catur) dalam permainan bersama. Bilik, hadiah dan had masa diurus oleh Together.
 *
 * Pelayan menyemak setiap langkah dan memegang jam. Setiap pemain ada jamnya sendiri yang hanya berjalan pada gilirannya, jadi
 * permainan tidak melebihi dua kali masa seorang (length) dan pemain yang hilang tidak ditunggu lama.
 *
 * Keadaan disimpan dalam party_rooms.board: kedudukan daripada Chess/Checkers, dan
 *  sides {w, b}: id anak; clock {w, b}: baki milisaat pada permulaan giliran; at: masa giliran bermula; n: nombor langkah;
 *  last: [dari, ke]; offer: pihak yang menawarkan seri; over: {by, win}
 */
final class Duel
{
    private const RULES = ['dam' => Checkers::class, 'catur' => Chess::class];
    /** Masa setiap pemain (minit). Disimpan dalam party_rooms.topic sebagai m3, m5 dan m10. */
    public const MINUTES = [3, 5, 10];
    public const DEFAULT = 5;
    /** GP hanya selepas sebanyak ini langkah sendiri, atau EARLY jika permainan benar-benar tamat di papan (cth. syahmat awal). */
    public const EFFORT = 8;
    private const EARLY = 3;

    public static function is(string $game): bool
    {
        return isset(self::RULES[$game]);
    }

    public static function minutes(string $topic): int
    {
        return (int) substr($topic, 1);
    }

    /** Tempoh paling lama satu perlawanan (saat). */
    public static function length(string $topic): int
    {
        return self::minutes($topic) * 120;
    }

    /** @param int[] $children dua orang anak; warna dipilih secara rawak */
    public static function start(string $game, string $topic, array $children, int $at): array
    {
        shuffle($children);
        $ms = self::minutes($topic) * 60000;
        return self::RULES[$game]::start() + ['sides' => ['w' => $children[0], 'b' => $children[1]], 'clock' => ['w' => $ms, 'b' => $ms],
            'at' => $at, 'n' => 0, 'last' => null, 'offer' => null, 'over' => null];
    }

    /** Masa giliran semasa tamat (milisaat). */
    public static function deadline(array $p): int
    {
        return $p['at'] + $p['clock'][$p['turn']];
    }

    /**
     * Satu langkah. null jika ia sudah diterima sebelum ini atau bukan giliran anak ini.
     * @param array $d from, to, promo, n
     */
    public static function move(string $game, array $p, int $childId, array $d, int $now): ?array
    {
        $rules = self::RULES[$game];
        $me = $p['turn'];
        if ($p['over'] || $p['n'] !== (int) ($d['n'] ?? -1) || $p['sides'][$me] !== $childId) {
            return null;
        }
        $move = [(int) ($d['from'] ?? -1), (int) ($d['to'] ?? -1)];
        if (!in_array($move, $rules::moves($p), true)) {
            throw new RuntimeException('Langkah ini tidak dibenarkan.');
        }
        $next = $rules::play($p, $move[0], $move[1], $d['promo'] ?? 'q') + $p;
        $next['clock'][$me] -= $now - $p['at'];
        return ['at' => $now, 'n' => $p['n'] + 1, 'last' => $move, 'offer' => $p['offer'] === $me ? $me : null, 'over' => $rules::verdict($next)] + $next;
    }

    public static function side(array $p, int $childId): string
    {
        return array_search($childId, $p['sides'], true);
    }

    public static function resign(array $p, int $childId): array
    {
        return ['over' => ['by' => 'resign', 'win' => Chess::other(self::side($p, $childId))]] + $p;
    }

    /** Tawarkan seri, atau terima tawaran lawan. Tawaran gugur apabila lawan membuat langkah. */
    public static function draw(array $p, int $childId): array
    {
        $me = self::side($p, $childId);
        return ($p['offer'] === Chess::other($me) ? ['over' => ['by' => 'agreed', 'win' => null]] : ['offer' => $me]) + $p;
    }

    /** Keputusan akhir. Jika papan belum memutuskannya, masa pemain yang mendapat giliran telah tamat. */
    public static function result(string $game, array $p): array
    {
        $foe = Chess::other($p['turn']);
        return $p['over'] ?? ['by' => 'time', 'win' => self::RULES[$game]::canWin($p, $foe) ? $foe : null];
    }

    /** Pemain ini bermain dengan bersungguh-sungguh? */
    public static function effort(array $over, int $moves): bool
    {
        return $moves >= (in_array($over['by'], ['mate', 'stuck'], true) ? self::EARLY : self::EFFORT);
    }

    /** Untuk telefon. Langkah yang sah dihantar hanya kepada peranti yang mendapat giliran. */
    public static function view(string $game, array $p, bool $playing, array $mine, int $now): array
    {
        $rules = self::RULES[$game];
        $clock = $p['clock'];
        if ($playing) {
            $clock[$p['turn']] = max(0, $clock[$p['turn']] - max(0, $now - $p['at']));
        }
        $moves = $playing && !$p['over'] && in_array($p['sides'][$p['turn']], $mine, true) ? $rules::moves($p) : [];
        return ['b' => $p['b'], 'turn' => $p['turn'], 'n' => $p['n'], 'last' => $p['last'], 'clock' => $clock, 'sides' => $p['sides'], 'offer' => $p['offer'], 'over' => $p['over'],
            'check' => $rules::check($p), 'must' => $p['must'] ?? null, 'moves' => array_map(fn ($m) => [...$m, $rules::promotes($p, ...$m)], $moves)];
    }
}
