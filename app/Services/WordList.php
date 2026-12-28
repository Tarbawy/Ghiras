<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Senarai kata Taman Kata (resources/data/kata; sumber dan lesen dalam BACA-SAYA.md di situ).
 *
 * Setiap fail: kata biasa dahulu (paling kerap digunakan di atas; hanya ini untuk petunjuk), baris kosong, kemudian kata lain.
 * Kata Arab disimpan dalam bentuk jubin, diikuti tab dan ejaan sebenarnya jika berbeza: hamzah di atas atau di bawah huruf
 * tidak mempunyai jubin sendiri.
 */
final class WordList
{
    /** kod => [ikon, nama] */
    public const LANGS = ['ms' => ['🌺', 'Bahasa Melayu'], 'en' => ['🌹', 'Bahasa Inggeris'], 'ar' => ['🌴', 'Bahasa Arab']];
    private const FOLD = ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي'];

    private static function text(string $lang): string
    {
        static $files = [];
        return $files[$lang] ??= "\n" . file_get_contents(resource_path("data/kata/$lang.txt"));
    }

    /** Bentuk jubin: tanpa baris, dan hamzah mengikut huruf tempatnya. */
    public static function fold(string $word): string
    {
        return strtr(preg_replace('/[\x{064B}-\x{0652}\x{0670}\x{0640}]/u', '', mb_strtolower($word)), self::FOLD);
    }

    /** Ejaan kata ini, atau null jika ia tiada dalam senarai. */
    public static function find(string $lang, string $tiles): ?string
    {
        $text = self::text($lang);
        if ($tiles !== '' && str_contains($text, "\n$tiles\n")) {
            return $tiles;
        }
        $at = strpos($text, "\n$tiles\t");
        if ($at === false) {
            return null;
        }
        $from = $at + strlen($tiles) + 2;
        return substr($text, $from, strpos($text, "\n", $from) - $from);
    }

    /** @return string[] kata biasa dalam bentuk jubin, paling kerap dahulu */
    public static function common(string $lang, int $limit): array
    {
        $text = self::text($lang);
        $lines = explode("\n", substr($text, 1, strpos($text, "\n\n") - 1));
        return array_map(fn ($l) => explode("\t", $l)[0], array_slice($lines, 0, $limit));
    }

    /** Makna daripada bank perkataan kuiz yang ditulis sendiri; null jika tiada. Makna tidak pernah diteka. */
    public static function meaning(string $lang, string $tiles): ?string
    {
        static $all = null;
        if ($all === null) {
            $all = ['ms' => [], 'en' => [], 'ar' => []];
            foreach (['en' => 'inggeris', 'ar' => 'arab'] as $code => $bank) {
                foreach ([1, 2, 3] as $level) {
                    foreach (QuizBank::words($bank, $level) as $word => $ms) {
                        $all[$code][self::fold($word)] ??= $code === 'ar' ? "$word: $ms" : $ms;
                        $all['ms'][$ms][$code] ??= $word;
                    }
                }
            }
            $all['ms'] = array_map(fn ($m) => implode(' · ', $m), $all['ms']);
        }
        return $all[$lang][$tiles] ?? null;
    }
}
