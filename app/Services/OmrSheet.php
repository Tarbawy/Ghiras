<?php
declare(strict_types=1);

namespace App\Services;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/**
 * Susun atur borang OMR mingguan (A4, ukuran dalam mm dari penjuru kiri atas).
 *
 * Ini satu-satunya sumber kedudukan: PDF melukis daripadanya dan pengimbas (public/assets/js/omr.js) membaca daripadanya.
 * Borang yang telah dicetak kekal di tangan anak, jadi JANGAN ubah ukuran bagi VERSION yang sedia ada.
 * Jika susun atur perlu berubah, tambah versi baharu dan kekalkan kiraan versi lama.
 *
 * layout = ['v', 'from' (Isnin), 'days' (bit hari di asrama), 'name', 'lines', 'rows' => [['id', 'name', 'unit', 'opts', 'mask']]]
 */
final class OmrSheet
{
    public const VERSION = 1;
    public const W = 210;
    public const H = 297;

    /** Pusat empat penanda penjuru: kiri atas, kanan atas, kanan bawah, kiri bawah. */
    public const MARKS = [[14, 14], [196, 14], [196, 283], [14, 283]];
    public const MARK = 8;

    public const QR = ['x' => 158, 'y' => 21, 's' => 25];
    public const QR_PREFIX = 'GHA';

    public const TOP = 60;       // tepi atas jadual (baris nama hari)
    public const HEAD = 9;
    public const LEFT = 12;
    public const LABEL = 58;     // lebar lajur nama amalan
    public const DAY = 18.2;     // lebar satu hari
    public const R = 2.2;        // jejari bulatan
    public const PITCH = 5.7;
    private const ROW = 9;
    private const ROW_TALL = 14.4;

    public const MAX_ROWS = 10;

    public static function dayX(int $day): float
    {
        return self::LEFT + self::LABEL + $day * self::DAY;
    }

    /**
     * Baris dan bulatan. Indeks baris terakhir ialah baris bintang (perkara untuk dibincangkan).
     * @return array{rows:array<int,array{y:float,h:float}>,bubbles:array<int,array{r:int,d:int,v:int,x:float,y:float}>,bottom:float}
     */
    public static function geometry(array $layout): array
    {
        $rows = [];
        $bubbles = [];
        $y = self::TOP + self::HEAD;
        $all = [...$layout['rows'], ['opts' => [1], 'mask' => 127]];
        foreach ($all as $r => $row) {
            $lines = array_chunk($row['opts'], 3);
            $h = count($lines) > 1 ? self::ROW_TALL : self::ROW;
            $rows[$r] = ['y' => $y, 'h' => $h];
            for ($d = 0; $d < 7; $d++) {
                if (!($layout['days'] & $row['mask'] & (1 << $d))) {
                    continue;
                }
                foreach ($lines as $i => $line) {
                    $cy = $y + $h / 2 + ($i - (count($lines) - 1) / 2) * self::PITCH;
                    foreach ($line as $j => $v) {
                        $cx = self::dayX($d) + self::DAY / 2 + ($j - (count($line) - 1) / 2) * self::PITCH;
                        $bubbles[] = ['r' => $r, 'd' => $d, 'v' => $v, 'x' => round($cx, 2), 'y' => round($cy, 2)];
                    }
                }
            }
            $y += $h;
        }
        return ['rows' => $rows, 'bubbles' => $bubbles, 'bottom' => $y];
    }

    /** Maklumat yang diperlukan oleh pengimbas. */
    public static function reader(array $layout): array
    {
        return ['v' => $layout['v'], 'r' => self::R, 'star' => count($layout['rows']),
            'bubbles' => array_map(fn ($b) => [$b['r'], $b['d'], $b['v'], $b['x'], $b['y']], self::geometry($layout)['bubbles'])];
    }

    /** Lapisan bentuk borang sebagai SVG: penanda, kod QR, garis jadual dan bulatan. Teks ditulis oleh paparan PDF. */
    public static function svg(array $layout, string $code): string
    {
        $g = self::geometry($layout);
        $n = fn (float $v) => rtrim(rtrim(sprintf('%.3f', $v), '0'), '.');
        $rect = fn (float $x, float $y, float $w, float $h, string $fill) => "<rect x=\"{$n($x)}\" y=\"{$n($y)}\" width=\"{$n($w)}\" height=\"{$n($h)}\" fill=\"$fill\"/>";
        $s = '';
        foreach (self::MARKS as [$x, $y]) {
            foreach ([[self::MARK, '#000000'], [5.4, '#ffffff'], [3, '#000000']] as [$w, $c]) {
                $s .= $rect($x - $w / 2, $y - $w / 2, $w, $w, $c);
            }
        }
        $s .= self::qr($code, $rect);

        $right = self::dayX(7);
        $s .= $rect(self::LEFT, self::TOP, $right - self::LEFT, self::HEAD, '#e7f3ee');
        foreach ($g['rows'] as $r => $row) {
            $mask = $layout['rows'][$r]['mask'] ?? 127;
            for ($d = 0; $d < 7; $d++) {
                if (!($layout['days'] & $mask & (1 << $d))) {
                    $s .= $rect(self::dayX($d), $row['y'], self::DAY, $row['h'], '#eeeeee');
                }
            }
        }
        $line = fn (float $x1, float $y1, float $x2, float $y2, string $c = '#b5bfba') => "<line x1=\"{$n($x1)}\" y1=\"{$n($y1)}\" x2=\"{$n($x2)}\" y2=\"{$n($y2)}\" stroke=\"$c\" stroke-width=\"0.2\"/>";
        foreach ([self::TOP, ...array_column($g['rows'], 'y'), $g['bottom']] as $y) {
            $s .= $line(self::LEFT, $y, $right, $y);
        }
        foreach ([self::LEFT, ...array_map(self::dayX(...), range(0, 7))] as $x) {
            $s .= $line($x, self::TOP, $x, $g['bottom']);
        }
        foreach ($g['bubbles'] as $b) {
            $s .= "<circle cx=\"{$n($b['x'])}\" cy=\"{$n($b['y'])}\" r=\"" . self::R . '" fill="#ffffff" stroke="#333333" stroke-width="0.25"/>';
        }
        if ($layout['lines']) {
            foreach (range(0, 5) as $i) {
                $y = $g['bottom'] + 17 + $i * 7 + intdiv($i, 2) * 2;
                if ($y < 275) {
                    $s .= $line(self::LEFT + 40, $y, $right, $y);
                }
            }
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" width="210" height="297" viewBox="0 0 210 297">' . $s . '</svg>';
    }

    private static function qr(string $code, callable $rect): string
    {
        $m = Encoder::encode(self::QR_PREFIX . $code, ErrorCorrectionLevel::Q())->getMatrix();
        $u = self::QR['s'] / $m->getWidth();
        $s = '';
        for ($y = 0; $y < $m->getHeight(); $y++) {
            // Modul bersebelahan dicantumkan supaya tiada garis halus antaranya semasa dicetak
            for ($x = 0; $x < $m->getWidth(); $x++) {
                $from = $x;
                while ($x < $m->getWidth() && $m->get($x, $y) === 1) {
                    $x++;
                }
                if ($x > $from) {
                    $s .= $rect(self::QR['x'] + $from * $u, self::QR['y'] + $y * $u, ($x - $from) * $u, $u + .02, '#000000');
                }
            }
        }
        return $s;
    }
}
