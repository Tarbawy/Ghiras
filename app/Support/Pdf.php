<?php
declare(strict_types=1);

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;

/** Penjanaan PDF melalui Dompdf (PHP tulen, jadi ia berjalan pada hosting tanpa SSH). */
final class Pdf
{
    public static function render(string $view, array $data): string
    {
        $cache = storage_path('framework/cache/dompdf');
        if (!is_dir($cache)) {
            @mkdir($cache, 0775, true);
        }
        $o = new Options();
        $o->setChroot([resource_path('fonts')]);
        $o->setFontDir($cache);
        $o->setFontCache($cache);
        $o->setTempDir(sys_get_temp_dir());
        $o->setIsRemoteEnabled(false);
        $o->setIsPhpEnabled(false);
        $o->setDefaultFont('DejaVu Sans');
        $pdf = new Dompdf($o);
        $pdf->setPaper('A4');
        $pdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $pdf->render();
        return (string) $pdf->output();
    }

    /**
     * Teks selamat untuk PDF: Dompdf tidak memaparkan emoji berwarna, tidak menyambung huruf Arab dan tidak
     * menyusunnya dari kanan ke kiri, jadi semuanya diuruskan di sini. Hasilnya HTML yang telah dilepaskan (escaped).
     */
    public static function text(?string $s): string
    {
        $s = preg_replace('/[\p{Extended_Pictographic}\p{Emoji_Modifier}\p{Regional_Indicator}\x{200D}\x{FE0F}\x{20E3}\x{E0020}-\x{E007F}]/u', '', (string) $s) ?? '';
        $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');
        $out = '';
        // Fon Nunito merangkumi Latin asas sahaja; selebihnya (cth. ḥ, ṣ, Arab) menggunakan DejaVu Sans
        foreach (preg_split('/([^\x{20}-\x{FF}\x{2013}\x{2014}\x{2018}-\x{201D}\x{2022}\x{2026}]+(?:[ ]+[^\x{20}-\x{FF}\x{2013}\x{2014}\x{2018}-\x{201D}\x{2022}\x{2026}]+)*)/u', $s, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
            $out .= $i % 2 ? '<span class="uni">' . e(Arabic::visual($part)) . '</span>' : e($part);
        }
        return $out;
    }
}
