<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Sql as DB;

/**
 * Bank soalan bagi permainan bersama (Together). Setiap soalan mengikut umur anak supaya adik ada peluang yang sama.
 *
 * Soalan: ['k' => kunci, 'ask' => arahan, 'q' => soalan, 'ar' => soalan dalam tulisan Arab, 'oar' => pilihan dalam tulisan Arab,
 *          'o' => pilihan (dua hingga lima), 'a' => indeks jawapan]. 'a' tidak boleh dihantar ke telefon sebelum anak menjawab.
 */
final class QuizBank
{
    /** kod => [ikon, nama] */
    public const TOPICS = [
        'campur' => ['🎲', 'Campur'],
        'sifir' => ['✖️', 'Sifir dan kira'],
        'arab' => ['🌙', 'Bahasa Arab'],
        'inggeris' => ['🔤', 'Bahasa Inggeris'],
        'sirah' => ['🕌', 'Sirah'],
        'quran' => ['📖', 'Al-Quran'],
        'fiqah' => ['🕋', 'Fiqah dan ibadah'],
        'sains' => ['🔬', 'Sains'],
        'umum' => ['💡', 'Pengetahuan am'],
    ];

    /** Topik yang hanya mengandungi soalan keluarga (QuizQuestions); dibuka kepada anak apabila cukup MIN_TOPIC soalan untuk umurnya. */
    public const OWN_TOPICS = ['quran', 'fiqah', 'sains', 'umum'];
    public const MIN_TOPIC = 5;

    /** Giliran topik bagi "Campur". */
    private const MIX = ['sifir', 'arab', 'sirah', 'inggeris', 'sifir', 'inggeris', 'arab', 'sifir', 'sirah', 'sifir'];

    /** @return array<string,array{0:int,1:string,2:string,3:string[]}> */
    public static function sirah(): array
    {
        static $data = null;
        return $data ??= require resource_path('data/kuiz/sirah.php');
    }

    /** @return array<string,string> perkataan => makna */
    public static function words(string $language, int $level): array
    {
        static $data = null;
        $data ??= require resource_path('data/kuiz/perkataan.php');
        return $data[$language][$level];
    }

    public static function level(?int $age): int
    {
        return match (true) {
            $age === null => 2,
            $age <= 9 => 1,
            $age <= 12 => 2,
            default => 3,
        };
    }

    /** @return string[] kod soalan sirah yang ditutup oleh ibu bapa */
    public static function closedSirah(int $familyId): array
    {
        return array_values(array_filter(explode(',', (string) Settings::get($familyId, 'quiz_sirah_off'))));
    }

    /**
     * Soalan seterusnya bagi seorang anak.
     * @param int $n nombor giliran (0, 1, 2 …), menentukan topik bagi "Campur"
     * @param string[] $used kunci soalan yang sudah ditanya dalam permainan ini
     */
    public static function make(int $familyId, int $childId, ?int $age, string $topic, int $n, array $used): array
    {
        $level = self::level($age);
        $kind = $topic === 'campur' ? self::MIX[$n % count(self::MIX)] : $topic;
        if ($topic === 'campur' && $n % 3 === 2 && ($q = self::poolQuestion(self::ownPool($familyId, self::OWN_TOPICS, $level), $used, true))) {
            return $q;
        }
        // Topik yang ada soalan terbina: separuh daripadanya soalan keluarga, selagi masih ada yang belum ditanya
        if (in_array($kind, ['sifir', 'arab', 'inggeris'], true) && random_int(0, 1) && ($q = self::poolQuestion(self::ownPool($familyId, [$kind], $level), $used, true))) {
            return $q;
        }
        return match ($kind) {
            'sirah' => self::poolQuestion(self::sirahPool($familyId, $level) + self::ownPool($familyId, ['sirah'], $level), $used),
            'arab', 'inggeris' => self::wordQuestion($childId, $kind, $level, $used),
            'sifir' => null,
            default => self::poolQuestion($pool = self::ownPool($familyId, [$kind], $level), $used, count($pool) < self::MIN_TOPIC),
        } ?? self::sum($age, $used);
    }

    /** Topik yang boleh dipilih oleh anak seumur ini. @return array<string,array{string,string}> */
    public static function topicsFor(int $familyId, ?int $age): array
    {
        $level = self::level($age);
        return array_filter(self::TOPICS, fn ($t) => match (true) {
            $t === 'sirah' => self::sirahPool($familyId, $level) || self::ownPool($familyId, ['sirah'], $level),
            in_array($t, self::OWN_TOPICS, true) => count(self::ownPool($familyId, [$t], $level)) >= self::MIN_TOPIC,
            default => true,
        }, ARRAY_FILTER_USE_KEY);
    }

    /** Tahap sebelumnya turut disertakan supaya soalan tidak cepat berulang; 0 = semua umur. */
    private static function fits(int $questionLevel, int $level): bool
    {
        return $questionLevel === 0 || ($questionLevel <= $level && $questionLevel >= $level - 1);
    }

    /** @return array<string,array{string,string,string,string[]}> kunci => [topik, soalan, jawapan, pilihan lain] */
    private static function ownPool(int $familyId, array $topics, int $level): array
    {
        $out = [];
        foreach (QuizQuestions::active($familyId) as $q) {
            if (in_array($q['topic'], $topics, true) && self::fits($q['level'], $level)) {
                $out["q:{$q['id']}"] = [$q['topic'], $q['question'], $q['answer'], $q['others']];
            }
        }
        return $out;
    }

    private static function sirahPool(int $familyId, int $level): array
    {
        $off = self::closedSirah($familyId);
        $out = [];
        foreach (self::sirah() as $k => [$l, $q, $right, $others]) {
            if (self::fits($l, $level) && !in_array($k, $off, true)) {
                $out["s:$k"] = ['sirah', $q, $right, $others];
            }
        }
        return $out;
    }

    /** @param bool $freshOnly null jika semua soalan sudah ditanya, supaya kumpulan yang kecil tidak berulang-ulang */
    private static function poolQuestion(array $pool, array $used, bool $freshOnly = false): ?array
    {
        if (!$pool || ($freshOnly && !array_diff(array_keys($pool), $used))) {
            return null;
        }
        $k = self::pick(array_keys($pool), $used);
        [$topic, $q, $right, $others] = $pool[$k];
        return self::build($k, self::TOPICS[$topic][1], $q, $right, $others, self::isArabic($q), !array_filter([$right, ...$others], fn ($o) => !self::isArabic($o)));
    }

    /** Tulisan Arab sepenuhnya (dipaparkan dengan fon Arab dari kanan ke kiri). */
    public static function isArabic(string $s): bool
    {
        return preg_match('/\p{Arabic}/u', $s) && !preg_match('/\p{Latin}/u', $s);
    }

    /** Pilih kunci yang belum digunakan; jika semuanya sudah, ulang yang paling lama. */
    private static function pick(array $keys, array $used): string
    {
        $fresh = array_values(array_diff($keys, $used));
        return $fresh ? $fresh[random_int(0, count($fresh) - 1)] : array_values(array_intersect($used, $keys))[0];
    }

    private static function build(string $key, string $ask, string $q, string $right, array $others, bool $ar = false, bool $oar = false): array
    {
        $o = [$right, ...array_values($others)];
        shuffle($o);
        return ['k' => $key, 'ask' => $ask, 'q' => $q, 'ar' => $ar, 'oar' => $oar, 'o' => $o, 'a' => array_search($right, $o, true)];
    }

    /** Perkataan yang anak ini sendiri catat dalam borang kosa kata dan telah diterima. */
    public static function ownWords(int $childId, string $language): array
    {
        $out = [];
        foreach (DB::all("SELECT details FROM activity_logs WHERE child_id = ? AND status IN ('done', 'partial') AND JSON_VALUE(details, '$.type') = 'vocab'
                          ORDER BY id DESC LIMIT 60", [$childId]) as $r) {
            $d = ActivityForms::decode($r['details']);
            if (mb_strtolower($d['fields']['bahasa'] ?? '') !== $language) {
                continue;
            }
            foreach ($d['rows'] ?? [] as $w) {
                [$word, $meaning] = [trim((string) ($w['perkataan'] ?? '')), trim((string) ($w['makna'] ?? ''))];
                if ($word !== '' && $meaning !== '' && mb_strlen($word) <= 40 && mb_strlen($meaning) <= 40) {
                    $out[$word] ??= $meaning;
                }
            }
        }
        return $out;
    }

    private static function wordQuestion(int $childId, string $language, int $level, array $used): array
    {
        $bank = self::words($language, $level);
        $own = self::ownWords($childId, $language);
        $keys = array_map(fn ($w) => 'w:' . $w, array_keys($bank));
        $mine = array_map(fn ($w) => 'w:' . $w, array_keys($own));
        // Separuh daripada soalan ialah perkataan anak sendiri, selagi masih ada yang belum ditanya
        $fresh = array_diff($mine, $used);
        $k = $fresh && random_int(0, 1) ? self::pick($mine, $used) : self::pick($keys, $used);
        $word = substr($k, 2);
        $isOwn = in_array($k, $mine, true);
        $right = $own[$word] ?? $bank[$word];

        $same = fn (string $a, string $b) => mb_strtolower($a) === mb_strtolower($b);
        $others = array_filter($bank, fn ($m, $w) => !$same((string) $w, $word) && !$same($m, $right), ARRAY_FILTER_USE_BOTH);
        $picked = array_map('strval', (array) array_rand($others, 3));
        $ar = $language === 'arab';
        $name = self::TOPICS[$language][1];
        // Tahap 2 dan 3: kadangkala makna diberi dan anak memilih perkataannya
        if ($level > 1 && !$isOwn && random_int(0, 1)) {
            return self::build($k, "Yang manakah perkataan $name bagi", $right, $word, $picked, false, $ar);
        }
        return self::build($k, $isOwn ? 'Perkataan yang kamu catat. Apakah maknanya?' : 'Apakah maknanya?', $word, $right, array_map(fn ($w) => $others[$w], $picked), $ar);
    }

    /** Soalan kira-kira yang dijana mengikut umur. */
    private static function sum(?int $age, array $used): array
    {
        $r = fn (int $a, int $b) => random_int($a, $b);
        for ($try = 0; ; $try++) {
            [$q, $ans, $step] = match (true) {
                $age !== null && $age <= 7 => $r(0, 1) ? self::plus($r(2, 10), $r(1, 10)) : self::minus($r(6, 20), $r(1, 6)),
                $age !== null && $age <= 9 => $r(0, 3) ? self::times($r(2, 6), $r(2, 9)) : ($r(0, 1) ? self::plus($r(11, 60), $r(5, 39)) : self::minus($r(30, 99), $r(5, 29))),
                $age === null || $age <= 12 => $r(0, 2) ? self::times($r(3, 12), $r(3, 12)) : self::divide($r(3, 12), $r(3, 12)),
                default => match ($r(0, 3)) {
                    0 => self::times($r(6, 15), $r(6, 15)),
                    1 => self::divide($r(6, 15), $r(6, 12)),
                    2 => self::percent($r(1, 9) * 10, $r(2, 20) * 10),
                    3 => self::unknown($r(2, 9), $r(2, 12), $r(1, 20)),
                },
            };
            if (!in_array("m:$q", $used, true) || $try > 30) {
                break;
            }
        }
        // Pilihan lain yang munasabah: hampir dengan jawapan, tidak negatif dan tidak berulang
        $others = [];
        foreach (self::shuffled([$step, -$step, 1, -1, 2, -2, 3, 4]) as $d) {
            if ($d && $ans + $d >= 0 && !in_array((string) ($ans + $d), $others, true)) {
                $others[] = (string) ($ans + $d);
            }
            if (count($others) === 3) {
                break;
            }
        }
        return self::build("m:$q", str_contains($q, 'y') ? 'Berapakah nilai y?' : 'Berapakah jawapannya?', $q, (string) $ans, $others);
    }

    private static function shuffled(array $a): array
    {
        shuffle($a);
        return $a;
    }

    private static function plus(int $a, int $b): array { return ["$a + $b", $a + $b, 10]; }
    private static function minus(int $a, int $b): array { return ["$a − $b", $a - $b, 10]; }
    private static function times(int $a, int $b): array { return ["$a × $b", $a * $b, $a]; }
    private static function divide(int $a, int $b): array { return [$a * $b . " ÷ $a", $b, 1]; }
    private static function percent(int $p, int $n): array { return ["$p% daripada $n", intdiv($p * $n, 100), 10]; }
    private static function unknown(int $a, int $y, int $c): array { return ["{$a}y + $c = " . ($a * $y + $c), $y, 1]; }
}
