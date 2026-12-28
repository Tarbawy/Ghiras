<?php
declare(strict_types=1);

namespace App\Services\Boards;

/**
 * Peraturan catur antarabangsa. Tulen: tiada pangkalan data dan tiada jam.
 *
 * Papan ialah rentetan 64 aksara dari a8 (0) hingga h1 (63); '.' kosong, huruf besar putih, huruf kecil hitam (KQRBNP).
 * Kedudukan: b papan, turn w|b, castle hak berkubu (KQkq), ep petak en passant, half langkah separuh tanpa tangkapan atau bidak, seen bilangan ulangan.
 */
final class Chess
{
    private const START = 'rnbqkbnrpppppppp................................PPPPPPPPRNBQKBNR';
    private const STRAIGHT = [[-1, 0], [1, 0], [0, -1], [0, 1]];
    private const DIAGONAL = [[-1, -1], [-1, 1], [1, -1], [1, 1]];
    private const LEAPS = [[-2, -1], [-2, 1], [-1, -2], [-1, 2], [1, -2], [1, 2], [2, -1], [2, 1]];
    /** Benteng yang bergerak atau ditangkap di petak ini menghapuskan hak berkubu. */
    private const CORNERS = [0 => 'q', 7 => 'k', 56 => 'Q', 63 => 'K', 4 => 'kq', 60 => 'KQ'];

    public static function start(): array
    {
        $p = ['b' => self::START, 'turn' => 'w', 'castle' => 'KQkq', 'ep' => null, 'half' => 0];
        return $p + ['seen' => [self::key($p) => 1]];
    }

    private static function key(array $p): string
    {
        // Petak en passant dikira hanya jika tangkapan itu benar-benar boleh dibuat
        $ep = $p['ep'] !== null && array_filter(self::moves($p), fn ($m) => $m[1] === $p['ep'] && strtolower($p['b'][$m[0]]) === 'p' && $m[0] % 8 !== $m[1] % 8) ? $p['ep'] : '';
        return md5("{$p['b']} {$p['turn']} {$p['castle']} $ep");
    }

    private static function side(string $piece): ?string
    {
        return $piece === '.' ? null : (ctype_upper($piece) ? 'w' : 'b');
    }

    public static function other(string $side): string
    {
        return $side === 'w' ? 'b' : 'w';
    }

    /** @return array<int,array{int,int}> langkah sah [dari, ke]; kenaikan pangkat disenaraikan sekali */
    public static function moves(array $p): array
    {
        return array_values(array_filter(self::pseudo($p), fn ($m) => !self::attacked($after = self::shift($p, $m[0], $m[1], 'q'), strpos($after, $p['turn'] === 'w' ? 'K' : 'k'), self::other($p['turn']))));
    }

    /** Petak raja yang sedang diserang, atau null. */
    public static function check(array $p): ?int
    {
        $k = strpos($p['b'], $p['turn'] === 'w' ? 'K' : 'k');
        return self::attacked($p['b'], $k, self::other($p['turn'])) ? $k : null;
    }

    public static function promotes(array $p, int $from, int $to): bool
    {
        return strtolower($p['b'][$from]) === 'p' && ($to < 8 || $to > 55);
    }

    private static function pseudo(array $p): array
    {
        [$b, $me] = [$p['b'], $p['turn']];
        $out = [];
        for ($i = 0; $i < 64; $i++) {
            if (self::side($b[$i]) !== $me) {
                continue;
            }
            [$r, $c] = [intdiv($i, 8), $i % 8];
            $type = strtolower($b[$i]);
            if ($type === 'p') {
                $d = $me === 'w' ? -1 : 1;
                $one = $i + 8 * $d;
                if ($b[$one] === '.') {
                    $out[] = [$i, $one];
                    if ($r === ($me === 'w' ? 6 : 1) && $b[$one + 8 * $d] === '.') {
                        $out[] = [$i, $one + 8 * $d];
                    }
                }
                foreach ([-1, 1] as $dc) {
                    $to = $one + $dc;
                    if ($c + $dc >= 0 && $c + $dc < 8 && (self::side($b[$to]) === self::other($me) || $to === $p['ep'])) {
                        $out[] = [$i, $to];
                    }
                }
                continue;
            }
            $slides = in_array($type, ['r', 'b', 'q'], true);
            foreach (self::directions($type) as [$dr, $dc]) {
                for ($y = $r + $dr, $x = $c + $dc; $y >= 0 && $y < 8 && $x >= 0 && $x < 8; $y += $dr, $x += $dc) {
                    $there = self::side($b[$y * 8 + $x]);
                    if ($there !== $me) {
                        $out[] = [$i, $y * 8 + $x];
                    }
                    if ($there || !$slides) {
                        break;
                    }
                }
            }
            if ($type === 'k') {
                $foe = self::other($me);
                foreach ([['k', [1, 2], [1, 2]], ['q', [-1, -2, -3], [-1, -2]]] as [$wing, $empty, $path]) {
                    if (str_contains($p['castle'], $me === 'w' ? strtoupper($wing) : $wing) && !array_filter($empty, fn ($d) => $b[$i + $d] !== '.')
                        && !array_filter([0, ...$path], fn ($d) => self::attacked($b, $i + $d, $foe))) {
                        $out[] = [$i, $i + $path[1]];
                    }
                }
            }
        }
        return $out;
    }

    private static function directions(string $type): array
    {
        return match ($type) {
            'r' => self::STRAIGHT,
            'b' => self::DIAGONAL,
            'n' => self::LEAPS,
            default => [...self::STRAIGHT, ...self::DIAGONAL],
        };
    }

    private static function attacked(string $b, int $sq, string $by): bool
    {
        [$r, $c] = [intdiv($sq, 8), $sq % 8];
        $is = fn (int $y, int $x, string $types) => $y >= 0 && $y < 8 && $x >= 0 && $x < 8 && self::side($b[$y * 8 + $x]) === $by && str_contains($types, strtolower($b[$y * 8 + $x]));
        $behind = $by === 'w' ? 1 : -1; // bidak putih menyerang ke atas
        if ($is($r + $behind, $c - 1, 'p') || $is($r + $behind, $c + 1, 'p')) {
            return true;
        }
        foreach (self::LEAPS as [$dr, $dc]) {
            if ($is($r + $dr, $c + $dc, 'n')) {
                return true;
            }
        }
        foreach ([[self::STRAIGHT, 'rq'], [self::DIAGONAL, 'bq']] as [$dirs, $types]) {
            foreach ($dirs as [$dr, $dc]) {
                if ($is($r + $dr, $c + $dc, 'k')) {
                    return true;
                }
                for ($y = $r + $dr, $x = $c + $dc; $y >= 0 && $y < 8 && $x >= 0 && $x < 8; $y += $dr, $x += $dc) {
                    if ($b[$y * 8 + $x] !== '.') {
                        if ($is($y, $x, $types)) {
                            return true;
                        }
                        break;
                    }
                }
            }
        }
        return false;
    }

    /** Papan selepas satu langkah, termasuk en passant, berkubu dan kenaikan pangkat. */
    private static function shift(array $p, int $from, int $to, string $promo): string
    {
        $b = $p['b'];
        $piece = $b[$from];
        $type = strtolower($piece);
        if ($type === 'p' && $to === $p['ep']) {
            $b[$to + ($p['turn'] === 'w' ? 8 : -8)] = '.';
        }
        if ($type === 'k' && abs($to - $from) === 2) {
            [$rook, $land] = $to > $from ? [$from + 3, $from + 1] : [$from - 4, $from - 1];
            $b[$land] = $b[$rook];
            $b[$rook] = '.';
        }
        $b[$to] = self::promotes($p, $from, $to) ? ($p['turn'] === 'w' ? strtoupper($promo) : $promo) : $piece;
        $b[$from] = '.';
        return $b;
    }

    /** Langkah mesti sudah disemak dengan moves(). $promo: q | r | b | n */
    public static function play(array $p, int $from, int $to, string $promo = 'q'): array
    {
        $pawn = strtolower($p['b'][$from]) === 'p';
        $lasting = $pawn || $p['b'][$to] !== '.';
        $next = ['b' => self::shift($p, $from, $to, $promo), 'turn' => self::other($p['turn']),
            'castle' => str_replace(str_split((self::CORNERS[$from] ?? '') . (self::CORNERS[$to] ?? '') ?: '-'), '', $p['castle']),
            'ep' => $pawn && abs($to - $from) === 16 ? intdiv($from + $to, 2) : null, 'half' => $lasting ? 0 : $p['half'] + 1];
        $seen = $lasting ? [] : $p['seen'];
        $k = self::key($next);
        $seen[$k] = ($seen[$k] ?? 0) + 1;
        return $next + ['seen' => $seen];
    }

    /** @return array{by:string,win:?string}|null null = permainan diteruskan */
    public static function verdict(array $p): ?array
    {
        if (!self::moves($p)) {
            return self::check($p) !== null ? ['by' => 'mate', 'win' => self::other($p['turn'])] : ['by' => 'stalemate', 'win' => null];
        }
        return match (true) {
            self::bare($p['b']) => ['by' => 'material', 'win' => null],
            max($p['seen']) >= 3 => ['by' => 'repeat', 'win' => null],
            $p['half'] >= 100 => ['by' => 'slow', 'win' => null],
            default => null,
        };
    }

    /** Buah kedua-dua pihak tidak cukup untuk syahmat: raja sahaja, atau dengan satu gajah atau kuda. */
    private static function bare(string $b): bool
    {
        return in_array(strtolower(str_replace(['.', 'K', 'k'], '', $b)), ['', 'b', 'n'], true);
    }

    /** Pihak ini masih boleh menang apabila masa lawan tamat? Tidak jika tinggal raja sahaja. */
    public static function canWin(array $p, string $side): bool
    {
        return (bool) array_filter(str_split($p['b']), fn ($x) => self::side($x) === $side && strtolower($x) !== 'k') && !self::bare($p['b']);
    }
}
