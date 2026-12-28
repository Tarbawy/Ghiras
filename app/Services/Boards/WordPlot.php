<?php
declare(strict_types=1);

namespace App\Services\Boards;

/**
 * Petak kebun Taman Kata, 11 x 11. Tulen: tiada jam, pemain atau senarai kata; semakan kata diberi melalui fungsi.
 *
 * Reka bentuk sendiri Ghiras:
 *  - Mata mengikut panjang kata, bukan nilai setiap huruf: 2 huruf 2 mata, 3 huruf 4, 4 huruf 7, 5 huruf 11, dan seterusnya.
 *  - 💧 titisan air pada petak rawak setiap permainan: +3 bagi huruf yang ditanam di atasnya. Huruf emas (yang jarang): +3.
 *  - 🦋 rama-rama berpindah selepas setiap kata. Menanam huruf di petaknya menggandakan mata kata.
 *
 * Petak ialah 0 hingga 120, baris demi baris. Lajur 0 ialah tempat kata bermula: kiri bagi tulisan Rumi, kanan bagi Arab.
 */
final class WordPlot
{
    public const SIZE = 11;
    public const CENTER = 60;
    public const RACK = 8;
    public const BONUS = 3;
    private const DROPS = 12;

    /** Berat setiap huruf semasa mencabut huruf, daripada kekerapan dalam kata biasa. */
    private const LETTERS = [
        'ms' => ['a' => 18, 'n' => 8, 'i' => 8, 'e' => 7, 'u' => 7, 't' => 6, 'r' => 6, 'k' => 6, 's' => 5, 'm' => 5, 'l' => 5, 'g' => 4, 'p' => 4, 'b' => 4, 'h' => 3, 'd' => 3, 'o' => 3, 'j' => 2, 'c' => 1.5, 'y' => 1, 'w' => 1, 'f' => .6, 'z' => .4],
        'en' => ['e' => 12, 's' => 6, 'a' => 8, 'r' => 7, 't' => 7, 'i' => 7, 'o' => 7, 'n' => 6, 'l' => 5, 'd' => 4, 'c' => 3, 'u' => 3, 'g' => 3, 'h' => 3, 'p' => 3, 'm' => 3, 'f' => 2, 'y' => 2, 'w' => 2, 'b' => 2, 'k' => 1.5, 'v' => 1, 'x' => .4, 'j' => .4, 'z' => .3],
        'ar' => ['ا' => 13, 'ي' => 7, 'م' => 7, 'ر' => 7, 'ل' => 6, 'ت' => 5, 'ة' => 5, 'و' => 5, 'ب' => 5, 'ن' => 4, 'د' => 4, 'ع' => 4, 'س' => 3.5, 'ق' => 3, 'ح' => 3, 'ف' => 2.5, 'ج' => 2.5, 'ك' => 2.5, 'ص' => 1.5, 'ط' => 1.5, 'ش' => 1.5, 'ه' => 2, 'خ' => 1.2, 'ز' => 1, 'ض' => .7, 'غ' => .7, 'ث' => .6, 'ء' => .5, 'ذ' => .5, 'ظ' => .3],
    ];
    public const GOLD = ['ms' => ['f', 'z', 'w', 'y'], 'en' => ['x', 'j', 'z', 'v', 'k'], 'ar' => ['ض', 'غ', 'ث', 'ء', 'ذ', 'ظ']];
    /** Huruf vokal (atau huruf mad) dan bilangan paling sedikit dan paling banyak di tangan, supaya kata sentiasa boleh dibina. */
    private const VOWELS = ['ms' => [['a', 'e', 'i', 'o', 'u'], 3, 4], 'en' => [['a', 'e', 'i', 'o', 'u'], 3, 4], 'ar' => [['ا', 'و', 'ي'], 2, 3]];

    public static function start(): array
    {
        $free = array_values(array_filter(range(0, 120), fn ($i) => abs(intdiv($i, 11) - 5) + abs($i % 11 - 5) > 1));
        shuffle($free);
        $drops = array_slice($free, 0, self::DROPS);
        sort($drops);
        return ['grid' => array_fill(0, 121, ''), 'drops' => $drops, 'fly' => null, 'used' => []];
    }

    /** Penuhkan tangan. Huruf yang sama paling banyak dua, atau tiga bagi huruf yang paling kerap. */
    public static function refill(string $lang, array $rack): array
    {
        [$vowels, $min, $max] = self::VOWELS[$lang];
        while (count($rack) < self::RACK) {
            $has = count(array_intersect($rack, $vowels));
            $room = self::RACK - count($rack);
            $seen = array_count_values($rack);
            $pool = array_filter(self::LETTERS[$lang], fn ($w, $l) => ($seen[$l] ?? 0) < ($w >= 12 ? 3 : 2)
                && (in_array($l, $vowels, true) ? $has < $max : $room > $min - $has), ARRAY_FILTER_USE_BOTH);
            $pick = mt_rand(1, 1000000) / 1000000 * array_sum($pool);
            foreach ($pool as $l => $w) {
                if (($pick -= $w) <= 0) {
                    break;
                }
            }
            $rack[] = $l;
        }
        return $rack;
    }

    /**
     * Semak dan kira satu kata yang mahu ditanam.
     * @param array<int,string> $put petak => huruf
     * @param callable(string):bool $known
     * @return array{error:string}|array{word:string,words:string[],points:int,cells:int[]}
     */
    public static function check(array $p, string $lang, array $put, callable $known): array
    {
        $grid = $p['grid'];
        $rows = $cols = [];
        foreach ($put as $i => $l) {
            if ($i < 0 || $i > 120 || $grid[$i] !== '') {
                return ['error' => 'Petak itu sudah berisi.'];
            }
            [$rows[intdiv($i, 11)], $cols[$i % 11]] = [1, 1];
            $grid[$i] = $l;
        }
        if (!$put || (count($rows) > 1 && count($cols) > 1)) {
            return ['error' => 'Susun huruf dalam satu baris, melintang atau menegak.'];
        }
        $empty = implode('', $p['grid']) === '';
        if ($empty && !isset($put[self::CENTER])) {
            return ['error' => 'Kata pertama mesti melalui petak 🌱 di tengah.'];
        }
        $first = array_key_first($put);
        $steps = count($rows) > 1 ? [11] : (count($cols) > 1 ? [1] : [1, 11]);
        $runs = array_map(fn ($s) => self::run($grid, $first, $s), $steps);
        usort($runs, fn ($a, $b) => count($b) <=> count($a)); // satu huruf sahaja: kata yang lebih panjang ialah kata utama
        $main = $runs[0];
        if (array_diff(array_keys($put), $main)) {
            return ['error' => 'Jangan tinggalkan petak kosong di tengah kata.'];
        }
        $across = count($main) > 1 && $main[1] - $main[0] === 1;
        $crosses = array_filter(array_map(fn ($i) => self::run($grid, $i, $across ? 11 : 1), array_keys($put)), fn ($r) => count($r) > 1);
        if (!$empty && count($main) === count($put) && !$crosses) {
            return ['error' => 'Kata baharu mesti bersambung dengan kata di kebun.'];
        }
        if (count($main) < 2) {
            return ['error' => 'Kata mesti sekurang-kurangnya dua huruf.'];
        }
        $read = fn (array $run) => implode('', array_map(fn ($i) => $grid[$i], $run));
        $word = $read($main);
        if (in_array($word, $p['used'], true)) {
            return ['error' => 'Kata itu sudah ditanam. Cari kata yang lain.', 'word' => $word];
        }
        $words = [$word, ...array_map($read, array_values($crosses))];
        foreach ($words as $w) {
            if (!$known($w)) {
                return ['error' => 'unknown', 'word' => $w];
            }
        }
        $points = array_sum(array_map(fn ($w) => self::worth(mb_strlen($w)), $words)) * (isset($put[$p['fly'] ?? -1]) ? 2 : 1);
        foreach ($put as $i => $l) {
            $points += (in_array($i, $p['drops'], true) ? self::BONUS : 0) + (in_array($l, self::GOLD[$lang], true) ? self::BONUS : 0);
        }
        return ['word' => $word, 'words' => $words, 'points' => $points, 'cells' => $main];
    }

    public static function worth(int $length): int
    {
        return intdiv($length * ($length - 1), 2) + 1;
    }

    /** Petak berisi yang bersambung melalui $i, dari awal kata hingga akhir. $step: 1 melintang, 11 menegak. */
    private static function run(array $grid, int $i, int $step): array
    {
        $edge = fn (int $c, int $d) => $step === 1 ? $c % 11 === ($d < 0 ? 0 : 10) : ($d < 0 ? $c < 11 : $c > 109);
        while (!$edge($i, -1) && $grid[$i - $step] !== '') {
            $i -= $step;
        }
        $out = [$i];
        while (!$edge($i, 1) && $grid[$i + $step] !== '') {
            $out[] = $i += $step;
        }
        return $out;
    }

    /** Tanam kata yang sudah disemak, kemudian rama-rama hinggap di petak kosong berhampiran kata. */
    public static function plant(array $p, array $put, string $word): array
    {
        $p['grid'] = array_replace($p['grid'], $put);
        $p['used'][] = $word;
        $near = array_filter(range(0, 120), function ($i) use ($p) {
            if ($p['grid'][$i] !== '') {
                return false;
            }
            foreach ([[0, 1], [0, 2], [1, 0], [2, 0], [0, -1], [0, -2], [-1, 0], [-2, 0]] as [$dy, $dx]) {
                [$y, $x] = [intdiv($i, 11) + $dy, $i % 11 + $dx];
                if ($y >= 0 && $y < 11 && $x >= 0 && $x < 11 && $p['grid'][$y * 11 + $x] !== '') {
                    return true;
                }
            }
            return false;
        });
        $p['fly'] = $near ? $near[array_rand($near)] : null;
        return $p;
    }

    /**
     * Cari kata yang boleh ditanam dengan huruf di tangan.
     * @param string[] $words calon
     * @return array{put:array<int,string>,word:string}|null
     */
    public static function suggest(array $p, string $lang, array $rack, array $words, callable $known): ?array
    {
        $empty = implode('', $p['grid']) === '';
        $lines = [];
        for ($k = 0; $k < 11; $k++) {
            foreach ([range($k * 11, $k * 11 + 10), range($k, $k + 110, 11)] as $line) {
                $text = array_map(fn ($i) => $p['grid'][$i], $line);
                if ($empty ? in_array(self::CENTER, $line, true) : implode('', $text) !== '') {
                    $lines[] = [$line, $text];
                }
            }
        }
        shuffle($words);
        $have = array_count_values($rack);
        [$best, $found] = [null, 0];
        foreach ($words as $word) {
            $letters = mb_str_split($word);
            $n = count($letters);
            foreach ($lines as [$line, $text]) {
                for ($s = 0; $s + $n <= 11; $s++) {
                    if (($text[$s - 1] ?? '') !== '' || ($text[$s + $n] ?? '') !== '') {
                        continue;
                    }
                    [$put, $left] = [[], $have];
                    foreach ($letters as $k => $l) {
                        if ($text[$s + $k] === $l) {
                            continue;
                        }
                        if ($text[$s + $k] !== '' || ($left[$l] ?? 0) < 1) {
                            continue 2;
                        }
                        $left[$l]--;
                        $put[$line[$s + $k]] = $l;
                    }
                    if (!$put || (!$empty && count($put) === $n) || isset(($r = self::check($p, $lang, $put, $known))['error'])) {
                        continue;
                    }
                    if ($r['points'] > ($best['points'] ?? 0)) {
                        $best = ['put' => $put, 'word' => $word, 'points' => $r['points']];
                    }
                    if (++$found >= 6) {
                        return $best;
                    }
                }
            }
        }
        return $best;
    }
}
