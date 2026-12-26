<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Surah;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use XMLReader;

/**
 * Teks al-Quran (riwayat Hafs, Rasm Uthmani) daripada Tanzil Project, versi 1.1.
 *
 * Fail resources/data/quran/quran-uthmani.xml ialah salinan asal bait demi bait: JANGAN ubah, format semula atau buang notis hak ciptanya.
 * Teks mesti dipaparkan tanpa ubahan, bersama kredit dan pautan ke tanzil.net (syarat penggunaan Tanzil).
 */
final class QuranText
{
    public const FILE = 'data/quran/quran-uthmani.xml';
    public const SHA256 = '315c6a68c1f8b9f1a05b4ce6a955aef923085fe9859a97511a23cc266c1a341e';

    /** Purata huruf (tanpa baris) bagi satu muka surat mushaf 604 muka surat: 325,386 / 604. */
    private const PAGE_LETTERS = 539;

    /** Had satu sesi: peratus muka surat => label */
    public const LIMITS = [15 => 'Beberapa baris', 25 => 'Suku muka surat', 50 => 'Setengah muka surat', 100 => 'Satu muka surat', 150 => 'Satu setengah muka surat', 200 => 'Dua muka surat'];

    /** Petikan sedia: [ikon, tajuk, surah, dari, hingga] */
    public const PRESETS = [
        'Petikan bertema' => [
            ['👨‍👦', 'Nasihat Luqman kepada anaknya', 31, 12, 19],
            ['🛡️', 'Ayat Kursi', 2, 255, 255],
            ['🌙', 'Dua ayat terakhir al-Baqarah', 2, 285, 286],
            ['💗', 'Berbuat baik kepada ibu bapa', 17, 23, 24],
            ['⛰️', 'Awal al-Kahf', 18, 1, 10],
            ['🏔️', 'Pemuda al-Kahf', 18, 13, 16],
            ['🤲', 'Doa Nabi Musa', 20, 25, 28],
            ['🚶', 'Sifat hamba Tuhan Yang Maha Pengasih', 25, 63, 77],
            ['🤝', 'Adab sesama mukmin', 49, 10, 13],
            ['🚪', 'Adab memasuki rumah orang', 24, 27, 29],
            ['✨', 'Nama-nama Allah di akhir al-Hasyr', 59, 22, 24],
            ['🌌', 'Tanda-tanda pada langit dan bumi', 3, 190, 194],
        ],
        'Surah pendek' => [
            ['📖', 'Al-Fatihah', 1, 1, 7], ['📖', 'Ad-Duha', 93, 1, 11], ['📖', 'Asy-Syarh', 94, 1, 8], ['📖', 'At-Tin', 95, 1, 8],
            ['📖', 'Al-Qadr', 97, 1, 5], ['📖', "Al-'Asr", 103, 1, 3], ['📖', 'Al-Fil', 105, 1, 5], ['📖', 'Quraisy', 106, 1, 4],
            ['📖', "Al-Ma'un", 107, 1, 7], ['📖', 'Al-Kauthar', 108, 1, 3], ['📖', 'Al-Kafirun', 109, 1, 6], ['📖', 'An-Nasr', 110, 1, 3],
            ['📖', 'Al-Ikhlas', 112, 1, 4], ['📖', 'Al-Falaq', 113, 1, 5], ['📖', 'An-Nas', 114, 1, 6],
        ],
    ];

    private static array $surahs = [];

    // ================== Teks ==================

    /** @return array{bismillah:?string,ayat:array<int,string>} */
    public static function surah(int $no): array
    {
        if (isset(self::$surahs[$no])) {
            return self::$surahs[$no];
        }
        if (!isset(Surah::LIST[$no])) {
            throw new RuntimeException('Surah tidak dijumpai.');
        }
        // XMLReader membaca sehingga surah yang diminta sahaja, supaya ringan pada Raspberry Pi
        $x = new XMLReader;
        if (!$x->open(resource_path(self::FILE))) {
            throw new RuntimeException('Fail teks al-Quran tidak dapat dibaca.');
        }
        $out = ['bismillah' => null, 'ayat' => []];
        while ($x->read()) {
            if ($x->nodeType !== XMLReader::ELEMENT || $x->name !== 'sura' || (int) $x->getAttribute('index') !== $no) {
                continue;
            }
            while ($x->read() && !($x->nodeType === XMLReader::END_ELEMENT && $x->name === 'sura')) {
                if ($x->nodeType === XMLReader::ELEMENT && $x->name === 'aya') {
                    $out['ayat'][(int) $x->getAttribute('index')] = (string) $x->getAttribute('text');
                    $out['bismillah'] ??= $x->getAttribute('bismillah');
                }
            }
            break;
        }
        $x->close();
        return self::$surahs[$no] = $out;
    }

    public static function valid(int $surah, int $from, int $to): bool
    {
        return isset(Surah::LIST[$surah]) && $from >= 1 && $from <= $to && $to <= Surah::ayat($surah);
    }

    /** @return array{surah:int,from:int,to:int,bismillah:?string,ayat:array<int,string>} bismillah hanya apabila petikan bermula di awal surah */
    public static function passage(int $surah, int $from, int $to): array
    {
        if (!self::valid($surah, $from, $to)) {
            throw new RuntimeException(isset(Surah::LIST[$surah])
                ? 'Surah ' . Surah::name($surah) . ' mempunyai ' . Surah::ayat($surah) . ' ayat. Semak ayat mula dan ayat akhir.' : 'Surah tidak dijumpai.');
        }
        $s = self::surah($surah);
        return ['surah' => $surah, 'from' => $from, 'to' => $to, 'bismillah' => $from === 1 ? $s['bismillah'] : null,
            'ayat' => array_slice($s['ayat'], $from - 1, $to - $from + 1, true)];
    }

    /** cth. "Luqman 12–19", "Al-Baqarah 255", "Al-Ikhlas (semua)" */
    public static function ref(int $surah, int $from, int $to): string
    {
        return Surah::name($surah) . ' ' . match (true) {
            $from === 1 && $to === Surah::ayat($surah) => '(semua)',
            $from === $to => (string) $from,
            default => "{$from}–{$to}",
        };
    }

    /** Untuk paparan: tanda waqaf dan sajdah tidak terputus daripada perkataannya di hujung baris. Hanya tag ditambah; huruf kekal. */
    public static function html(string $text): string
    {
        return preg_replace('/\S+(?: [\x{06D6}-\x{06DC}\x{06E9}])+(?= |$)/u', '<span class="g-waqf">$0</span>', e($text));
    }

    /** Nombor ayat dalam angka Arab, untuk tanda akhir ayat. */
    public static function digits(int $n): string
    {
        return strtr((string) $n, ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩']);
    }

    // ================== Panjang dan pembahagian ==================

    /** Panjang anggaran dalam peratus muka surat mushaf, dikira daripada bilangan huruf dan bukan bilangan ayat. */
    public static function size(int $surah, int $from, int $to): int
    {
        return (int) max(1, round(array_sum(array_slice(self::letters($surah), $from - 1, $to - $from + 1)) / self::PAGE_LETTERS * 100));
    }

    /** @return array<int,int> bilangan huruf bagi setiap ayat, bermula indeks 0 */
    private static function letters(int $surah): array
    {
        return array_map(fn ($t) => (int) preg_match_all('/\p{Lo}/u', $t), array_values(self::surah($surah)['ayat']));
    }

    public static function sizeLabel(int $size): string
    {
        return match (true) {
            $size < 18 => 'beberapa baris',
            $size < 38 => 'kira-kira suku muka surat',
            $size < 63 => 'kira-kira setengah muka surat',
            $size < 88 => 'kira-kira tiga suku muka surat',
            $size < 113 => 'kira-kira satu muka surat',
            default => 'kira-kira ' . str_replace('.0', '', number_format($size / 100, 1)) . ' muka surat',
        };
    }

    /**
     * Bahagikan petikan kepada sesi yang tidak melebihi had. Sempadan sentiasa di akhir ayat, jadi satu ayat yang panjang boleh melebihi had.
     * Panjang sesi diratakan supaya sesi terakhir tidak terlalu pendek.
     * @return array<int,array{0:int,1:int}> [dari, hingga] setiap sesi
     */
    public static function split(int $surah, int $from, int $to, int $limit): array
    {
        $letters = array_slice(self::letters($surah), $from - 1, $to - $from + 1);
        $pack = function (int $max) use ($letters, $from) {
            $out = [];
            $sum = 0;
            foreach ($letters as $i => $n) {
                if ($out && $sum + $n <= $max) {
                    $out[count($out) - 1][1] = $from + $i;
                    $sum += $n;
                } else {
                    $out[] = [$from + $i, $from + $i];
                    $sum = $n;
                }
            }
            return $out;
        };
        $hi = (int) ceil($limit / 100 * self::PAGE_LETTERS);
        $count = count($pack($hi));
        // Had terkecil yang masih memberi bilangan sesi yang sama
        for ($lo = 1; $lo < $hi;) {
            $mid = intdiv($lo + $hi, 2);
            if (count($pack($mid)) <= $count) {
                $hi = $mid;
            } else {
                $lo = $mid + 1;
            }
        }
        return $pack($hi);
    }

    // ================== Terjemahan (pilihan) ==================

    /**
     * Terjemahan Abdullah Muhammad Basmeih. Ia hak cipta penterjemah dan penerbit serta hanya untuk kegunaan bukan komersial,
     * jadi ia TIDAK disimpan dalam repositori awam ini: pelayan memuat turunnya sendiri melalui `php artisan ghiras:terjemahan`.
     */
    public const TRANSLATION_URL = 'https://tanzil.net/trans/ms.basmeih';

    public static function translationPath(): string
    {
        return storage_path('app/private/quran/ms.basmeih.txt');
    }

    public static function hasTranslation(): bool
    {
        return is_file(self::translationPath());
    }

    /** @return array<int,string> nombor ayat => terjemahan; kosong jika belum dimuat turun */
    public static function translation(int $surah, int $from, int $to): array
    {
        $out = [];
        if (!self::hasTranslation() || !($h = fopen(self::translationPath(), 'r'))) {
            return $out;
        }
        while (($line = fgets($h)) !== false) {
            $p = explode('|', rtrim($line, "\r\n"), 3);
            if (count($p) !== 3 || (int) $p[0] < $surah) {
                continue;
            }
            if ((int) $p[0] > $surah || (int) $p[1] > $to) {
                break;
            }
            if ((int) $p[1] >= $from) {
                $out[(int) $p[1]] = $p[2];
            }
        }
        fclose($h);
        return $out;
    }

    /** Muat turun terjemahan terus daripada Tanzil. Fail hanya disimpan jika lengkap 6236 ayat mengikut susunan. */
    public static function downloadTranslation(): void
    {
        try {
            $body = Http::timeout(40)->get(self::TRANSLATION_URL)->throw()->body();
        } catch (\Throwable $e) {
            throw new RuntimeException('Tidak dapat menghubungi tanzil.net: ' . $e->getMessage());
        }
        self::saveTranslation($body);
    }

    public static function saveTranslation(string $body): void
    {
        $body = preg_replace('/^\xEF\xBB\xBF/', '', $body);
        preg_match_all('/^(\d+)\|(\d+)\|.*$/mu', $body, $m, PREG_SET_ORDER);
        $want = [];
        foreach (Surah::LIST as $no => [, $n]) {
            for ($i = 1; $i <= $n; $i++) {
                $want[] = "$no|$i";
            }
        }
        if (array_map(fn ($r) => "$r[1]|$r[2]", $m) !== $want) {
            throw new RuntimeException('Fail terjemahan tidak lengkap, jadi ia tidak disimpan.');
        }
        $path = self::translationPath();
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        file_put_contents($path . '.tmp', $body);
        rename($path . '.tmp', $path);
    }
}
