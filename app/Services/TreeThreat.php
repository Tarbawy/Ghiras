<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Haiwan yang mengganggu pokok anak selepas potongan markah, mengikut tahap pokok.
 *
 * Prinsip:
 *  - Hanya paparan, dikira daripada Recovery::noticesFor(); tahap pokok dan XP tidak berubah.
 *  - Haiwan pergi apabila tugasan pemulihan disahkan atau potongan dibatalkan. Potongan tanpa tugasan berhenti dipaparkan selepas 7 hari.
 *  - Sebab potongan tidak disebut, supaya adik-beradik yang melihat skrin tidak mengetahuinya.
 */
final class TreeThreat
{
    /** Tahap => [ikon, nama, perbuatan, bahagian pokok] */
    public const BY_LEVEL = [
        1 => ['🐛', 'ulat', 'menggigit', 'benihmu'],
        2 => ['🐌', 'siput', 'memakan', 'tunas kecilmu'],
        3 => ['🦗', 'belalang', 'mengunyah', 'daun tunasmu'],
        4 => ['🐐', 'kambing', 'meragut', 'anak pokokmu'],
        5 => ['🪲', 'kumbang', 'menebuk', 'batang pokokmu'],
        6 => ['🐇', 'arnab', 'memakan', 'bunga pokokmu'],
        7 => ['🐿️', 'tupai', 'mengambil', 'buah pokokmu'],
        8 => ['🐒', 'monyet', 'mengusik', 'kebunmu'],
    ];

    /** Bilangan haiwan paling banyak pada satu pokok, supaya paparan tidak menakutkan. */
    public const MAX = 3;

    /**
     * @param array<int,array> $notices hasil Recovery::noticesFor()
     * @return ?array{state:string,count:int,icon:string,name:string,text:string}
     *         state: near (ada potongan belum dibaiki), leaving (menunggu semakan), safe (baru dipulihkan)
     */
    public static function from(array $notices, int $level): ?array
    {
        if (!$notices) {
            return null;
        }
        $n = array_count_values(array_column($notices, 'state'));
        $near = ($n['none'] ?? 0) + ($n['assigned'] ?? 0) + ($n['returned'] ?? 0);
        $state = $near ? 'near' : (isset($n['submitted']) ? 'leaving' : 'safe');
        $count = min(self::MAX, $near ?: ($n['submitted'] ?? 0));
        [$icon, $name, $act, $part] = self::BY_LEVEL[max(1, min(8, $level))];
        return ['state' => $state, 'count' => $count, 'icon' => $icon, 'name' => $name, 'text' => match ($state) {
            'near' => ($count > 1 ? "Ada $count ekor $name" : "Seekor $name") . " sedang $act $part!",
            'leaving' => ucfirst($name) . ' sudah mula beredar.',
            'safe' => ucfirst($name) . ' sudah pergi. Pokokmu selamat!',
        }];
    }
}
