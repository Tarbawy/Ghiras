<?php

namespace Tests\Unit;

use App\Services\Boards\Checkers;
use App\Services\Boards\Chess;
use PHPUnit\Framework\TestCase;

/** Peraturan catur dan dam, tanpa pangkalan data. */
class BoardRulesTest extends TestCase
{
    /** Kedudukan daripada FEN. */
    private function fen(string $fen): array
    {
        [$b, $turn, $castle, $ep] = explode(' ', $fen);
        $b = preg_replace_callback('/\d/', fn ($m) => str_repeat('.', (int) $m[0]), str_replace('/', '', $b));
        return ['b' => $b, 'turn' => $turn, 'castle' => trim($castle, '-'), 'ep' => $ep === '-' ? null : $this->sq($ep), 'half' => 0, 'seen' => []];
    }

    private function sq(string $name): int
    {
        return (8 - (int) $name[1]) * 8 + ord($name[0]) - 97;
    }

    private function perft(array $p, int $depth): int
    {
        $n = 0;
        foreach (Chess::moves($p) as [$from, $to]) {
            foreach (Chess::promotes($p, $from, $to) ? ['q', 'r', 'b', 'n'] : ['q'] as $promo) {
                $n += $depth === 1 ? 1 : $this->perft(Chess::play($p, $from, $to, $promo), $depth - 1);
            }
        }
        return $n;
    }

    private function line(array $p, string $moves): array
    {
        foreach (explode(' ', $moves) as $m) {
            $move = [$this->sq(substr($m, 0, 2)), $this->sq(substr($m, 2, 2))];
            $this->assertContains($move, Chess::moves($p), $m);
            $p = Chess::play($p, ...$move);
        }
        return $p;
    }

    /** Bilangan langkah yang diketahui umum (perft) meliputi berkubu, en passant, kenaikan pangkat dan sematan. */
    public function test_chess_move_counts_match_published_values(): void
    {
        $this->assertSame(8902, $this->perft(Chess::start(), 3));
        $this->assertSame(2039, $this->perft($this->fen('r3k2r/p1ppqpb1/bn2pnp1/3PN3/1p2P3/2N2Q1p/PPPBBPPP/R3K2R w KQkq -'), 2));
        $this->assertSame(2812, $this->perft($this->fen('8/2p5/3p4/KP5r/1R3p1k/8/4P1P1/8 w - -'), 3));
        $this->assertSame(9467, $this->perft($this->fen('r3k2r/Pppp1ppp/1b3nbN/nP6/BBP1P3/q4N2/Pp1P2PP/R2Q1RK1 w kq -'), 3));
        $this->assertSame(1486, $this->perft($this->fen('rnbq1k1r/pp1Pbppp/2p5/8/2B5/8/PPP1NnPP/RNBQK2R w KQ -'), 2));
    }

    public function test_chess_endings(): void
    {
        $this->assertSame(['by' => 'mate', 'win' => 'b'], Chess::verdict($this->line(Chess::start(), 'f2f3 e7e5 g2g4 d8h4')));
        $this->assertSame(['by' => 'repeat', 'win' => null], Chess::verdict($this->line(Chess::start(), 'g1f3 g8f6 f3g1 f6g8 g1f3 g8f6 f3g1 f6g8')));
        $this->assertSame('stalemate', Chess::verdict($this->fen('7k/5Q2/6K1/8/8/8/8/8 b - -'))['by']);
        $this->assertSame('material', Chess::verdict($this->fen('7k/8/6K1/8/8/8/8/5B2 b - -'))['by']);
        $rook = $this->fen('7k/8/5K2/8/8/8/8/R7 w - -');
        $this->assertNull(Chess::verdict(['seen' => ['x' => 1]] + $rook));
        $this->assertSame('slow', Chess::verdict(['half' => 100, 'seen' => ['x' => 1]] + $rook)['by']);
        $this->assertSame([true, false], [Chess::canWin($rook, 'w'), Chess::canWin($rook, 'b')]);
    }

    /** Papan dam kosong dengan buah tertentu. */
    private function dam(array $pieces, string $turn = 'w'): array
    {
        $b = str_repeat('.', 64);
        foreach ($pieces as $sq => $piece) {
            $b[$this->sq($sq)] = $piece;
        }
        return ['b' => $b, 'turn' => $turn, 'must' => null, 'half' => 0, 'seen' => []];
    }

    private function named(array $moves): array
    {
        $out = array_map(fn ($m) => implode('', array_map(fn ($s) => chr(97 + $s % 8) . (8 - intdiv($s, 8)), $m)), $moves);
        sort($out);
        return $out;
    }

    public function test_checkers_moves_and_forced_captures(): void
    {
        $p = Checkers::start();
        $this->assertSame([12, 12], [substr_count($p['b'], 'M'), substr_count($p['b'], 'm')]);
        $this->assertCount(7, Checkers::moves($p));
        // Wajib makan, dan terus makan dengan buah yang sama; buah biasa tidak makan ke belakang
        $p = $this->dam(['c3' => 'M', 'h2' => 'M', 'd4' => 'm', 'f6' => 'm', 'b2' => 'm', 'a7' => 'm']);
        $this->assertSame(['c3e5'], $this->named(Checkers::moves($p)));
        $p = Checkers::play($p, $this->sq('c3'), $this->sq('e5'));
        $this->assertSame(['w', ['e5g7']], [$p['turn'], $this->named(Checkers::moves($p))]);
        $p = Checkers::play($p, $this->sq('e5'), $this->sq('g7'));
        $this->assertSame(['b', null], [$p['turn'], $p['must']]);
        $this->assertSame(2, substr_count($p['b'], 'm'));
    }

    public function test_checkers_haji_moves_far(): void
    {
        $p = $this->dam(['a1' => 'H', 'd4' => 'm', 'h8' => 'm']);
        $this->assertSame(['a1e5', 'a1f6', 'a1g7'], $this->named(Checkers::moves($p)));
        // Dua buah serapat tidak boleh dilompat
        $this->assertSame(['a1b2', 'a1c3'], $this->named(Checkers::moves($this->dam(['a1' => 'H', 'd4' => 'm', 'e5' => 'm']))));
        // Menjadi haji menamatkan giliran walaupun masih ada yang boleh dimakan
        $p = Checkers::play($this->dam(['b6' => 'M', 'c7' => 'm', 'f6' => 'm']), $this->sq('b6'), $this->sq('d8'));
        $this->assertSame(['H', 'b'], [$p['b'][$this->sq('d8')], $p['turn']]);
        $this->assertSame(['by' => 'stuck', 'win' => 'w'], Checkers::verdict($this->dam(['a1' => 'H'], 'b')));
        $this->assertSame(['by' => 'stuck', 'win' => 'w'], Checkers::verdict($this->dam(['a5' => 'm', 'b4' => 'M', 'c3' => 'M'], 'b')));
        $this->assertSame('slow', Checkers::verdict(['half' => 40] + $this->dam(['a1' => 'H', 'h2' => 'h']))['by']);
    }
}
