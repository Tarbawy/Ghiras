<?php
declare(strict_types=1);

namespace App\Services;

use App\Services\Boards\Checkers;
use App\Services\Boards\Chess;
use App\Services\Boards\WordPlot;
use App\Support\Sql as DB;

/**
 * Robot yang menemani ibu bapa mencuba permainan bersama (Together::trial). Ia tidak pernah bermain dengan anak.
 * Hanya memilih langkah; peraturan dan simpanan kekal dalam Together. Sengaja tidak terlalu handal.
 */
final class TrialBot
{
    private const USERNAME = '*robot*';
    private const WORTH = ['p' => 1, 'n' => 3, 'b' => 3, 'r' => 5, 'q' => 9, 'k' => 0, 'm' => 1, 'h' => 3];
    /** Masa "berfikir" (milisaat). */
    public const MOVE = 1500;
    public const WORD = 4000;

    /** Baris pengguna yang dikongsi semua keluarga: tidak aktif, tiada keluarga dan tidak boleh log masuk. */
    public static function id(): int
    {
        return (int) (DB::value('SELECT id FROM users WHERE username = ? AND is_active = 0 ORDER BY id LIMIT 1', [self::USERNAME])
            ?? DB::insert('users', ['name' => 'Robot', 'username' => self::USERNAME, 'avatar' => '🤖', 'is_active' => 0]));
    }

    /** Masa menjawab satu soalan: 4 hingga 8 saat, tetap bagi soalan yang sama. */
    public static function thinking(array $question): int
    {
        return 4000 + $question['at'] % 4000;
    }

    /** Betul tiga daripada empat soalan. */
    public static function choice(array $question): int
    {
        return random_int(1, 4) < 4 ? $question['a'] : ($question['a'] + 1) % count($question['o']);
    }

    /** Langkah dam atau catur: pilih yang terbaik selepas mengambil kira satu balasan lawan. @return array{from:int,to:int} */
    public static function move(string $game, array $p): array
    {
        /** @var class-string<Chess|Checkers> $rules */
        $rules = $game === 'catur' ? Chess::class : Checkers::class;
        $me = $p['turn'];
        $best = null;
        $moves = $rules::moves($p);
        shuffle($moves);
        foreach ($moves as [$from, $to]) {
            $next = $rules::play($p, $from, $to, 'q') + $p;
            $over = $rules::verdict($next);
            $score = $over ? ($over['win'] === $me ? 1000 : 0) : self::balance($next['b'], $me);
            if (!$over && $next['turn'] !== $me) {
                foreach ($rules::moves($next) as [$f, $t]) {
                    $score = min($score, self::balance(($rules::play($next, $f, $t, 'q') + $next)['b'], $me));
                }
            }
            if ($best === null || $score > $best[0]) {
                $best = [$score, $from, $to];
            }
        }
        return ['from' => $best[1], 'to' => $best[2]];
    }

    private static function balance(string $board, string $me): int
    {
        $sum = 0;
        foreach (count_chars($board, 1) as $c => $n) {
            $piece = chr($c);
            $sum += (self::WORTH[strtolower($piece)] ?? 0) * $n * (ctype_upper($piece) === ($me === 'w') ? 1 : -1);
        }
        return $sum;
    }

    /** Tanam kata yang mudah, atau tukar huruf jika tiada. */
    public static function word(array $board, int $id): array
    {
        $rack = $board['racks'][$id];
        $s = WordPlot::suggest($board, $board['lang'], $rack, WordList::common($board['lang'], 1000), fn (string $w) => WordList::find($board['lang'], $w) !== null);
        if (!$s) {
            return ['action' => 'swap', 'tiles' => [0, 1, 2]];
        }
        $cells = [];
        foreach ($s['put'] as $cell => $letter) {
            $cells[] = [$cell, $i = array_search($letter, $rack, true)];
            unset($rack[$i]);
        }
        return ['action' => 'plant', 'cells' => $cells];
    }
}
