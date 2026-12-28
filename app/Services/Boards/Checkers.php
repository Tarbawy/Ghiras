<?php
declare(strict_types=1);

namespace App\Services\Boards;

/**
 * Peraturan dam 8 x 8 dengan haji yang bergerak jauh seperti dam haji. Tulen: tiada pangkalan data dan tiada jam.
 *
 *  - Buah biasa bergerak dan memakan ke hadapan sahaja. Haji bergerak dan memakan ke semua arah pepenjuru, sejauh mana pun.
 *  - Wajib makan jika boleh, dan wajib terus makan dengan buah yang sama. Pemain bebas memilih buah dan arahnya.
 *  - Buah yang sampai ke baris akhir menjadi haji dan gilirannya tamat.
 *
 * Papan ialah rentetan 64 aksara seperti Chess: M buah putih, H haji putih, m buah hitam, h haji hitam. Putih di bawah.
 * must: petak buah yang wajib terus makan dalam giliran yang sama.
 */
final class Checkers
{
    public static function start(): array
    {
        $b = '';
        for ($i = 0; $i < 64; $i++) {
            $r = intdiv($i, 8);
            $b .= ($r + $i % 8) % 2 === 0 ? '.' : ($r < 3 ? 'm' : ($r > 4 ? 'M' : '.'));
        }
        return ['b' => $b, 'turn' => 'w', 'must' => null, 'half' => 0, 'seen' => [md5("$b w") => 1]];
    }

    private static function side(string $piece): ?string
    {
        return $piece === '.' ? null : (ctype_upper($piece) ? 'w' : 'b');
    }

    /** @return array<int,array{int,int}> langkah sah [dari, ke] */
    public static function moves(array $p): array
    {
        $from = $p['must'] !== null ? [$p['must']] : array_filter(range(0, 63), fn ($i) => self::side($p['b'][$i]) === $p['turn']);
        [$walks, $jumps] = [[], []];
        foreach ($from as $i) {
            foreach (self::reach($p['b'], $i) as [$to, $eaten]) {
                $eaten === null ? $walks[] = [$i, $to] : $jumps[] = [$i, $to];
            }
        }
        return $jumps ?: ($p['must'] !== null ? [] : $walks);
    }

    /** @return array<int,array{int,?int}> [petak tujuan, petak buah yang dimakan] */
    private static function reach(string $b, int $i): array
    {
        $me = self::side($b[$i]);
        $king = strtolower($b[$i]) === 'h';
        $out = [];
        foreach ($king ? [-1, 1] : [$me === 'w' ? -1 : 1] as $dr) {
            foreach ([-1, 1] as $dc) {
                $eaten = null;
                for ($y = intdiv($i, 8) + $dr, $x = $i % 8 + $dc; $y >= 0 && $y < 8 && $x >= 0 && $x < 8; $y += $dr, $x += $dc) {
                    $sq = $y * 8 + $x;
                    if ($b[$sq] === '.') {
                        $out[] = [$sq, $eaten];
                        if (!$king) {
                            break;
                        }
                    } elseif ($eaten !== null || self::side($b[$sq]) === $me) {
                        break;
                    } else {
                        $eaten = $sq;
                    }
                }
            }
        }
        return $out;
    }

    /** Langkah mesti sudah disemak dengan moves(). Giliran kekal jika buah itu masih boleh makan. */
    public static function play(array $p, int $from, int $to, string $promo = ''): array
    {
        $b = $p['b'];
        $eaten = array_column(self::reach($b, $from), 1, 0)[$to];
        $man = strtolower($b[$from]) === 'm';
        $crown = $man && ($to < 8 || $to > 55);
        $b[$to] = $crown ? ($p['turn'] === 'w' ? 'H' : 'h') : $b[$from];
        $b[$from] = '.';
        if ($eaten !== null) {
            $b[$eaten] = '.';
        }
        $lasting = $man || $eaten !== null;
        $next = ['b' => $b, 'turn' => $p['turn'], 'must' => $to, 'half' => $lasting ? 0 : $p['half'] + 1, 'seen' => $lasting ? [] : $p['seen']];
        if ($eaten !== null && !$crown && self::moves($next)) {
            return $next;
        }
        $next = ['turn' => $p['turn'] === 'w' ? 'b' : 'w', 'must' => null] + $next;
        $k = md5("$b {$next['turn']}");
        $next['seen'][$k] = ($next['seen'][$k] ?? 0) + 1;
        return $next;
    }

    /** @return array{by:string,win:?string}|null null = permainan diteruskan */
    public static function verdict(array $p): ?array
    {
        return match (true) {
            !self::moves($p) => ['by' => 'stuck', 'win' => $p['turn'] === 'w' ? 'b' : 'w'],
            ($p['seen'] ? max($p['seen']) : 0) >= 3 => ['by' => 'repeat', 'win' => null],
            $p['half'] >= 40 => ['by' => 'slow', 'win' => null], // 20 langkah haji setiap pihak tanpa makan
            default => null,
        };
    }

    public static function check(array $p): ?int
    {
        return null;
    }

    public static function promotes(array $p, int $from, int $to): bool
    {
        return false;
    }

    public static function canWin(array $p, string $side): bool
    {
        return true;
    }
}
