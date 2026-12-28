<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Xlsx;
use RuntimeException;

/**
 * Import dan eksport soalan kuiz. Membaca dan menulis teks sahaja; penyimpanan melalui QuizQuestions.
 *
 *  - Aiken: soalan, pilihan "A. ...", kemudian "ANSWER: A". Tiada topik atau umur, jadi pilihan pada borang import digunakan.
 *  - GIFT (Moodle): {=betul ~salah} dan {T}/{F}; topik dan umur dibaca daripada $CATEGORY.
 *  - Jadual (Excel, CSV, atau sel yang ditampal): lihat HEAD.
 */
final class QuizFiles
{
    public const FORMATS = ['aiken' => 'Aiken (.txt)', 'gift' => 'GIFT untuk Moodle (.txt)', 'xlsx' => 'Excel (.xlsx)'];
    public const MAX_ITEMS = 200;
    private const HEAD = ['Topik', 'Umur', 'Soalan', 'Jawapan betul', 'Pilihan lain 1', 'Pilihan lain 2', 'Pilihan lain 3', 'Pilihan lain 4'];
    /** Nama topik lain yang biasa digunakan. */
    private const ALIASES = ['matematik' => 'sifir', 'sifir' => 'sifir', 'arab' => 'arab', 'inggeris' => 'inggeris', 'english' => 'inggeris', 'fiqah' => 'fiqah', 'fikah' => 'fiqah', 'ibadah' => 'fiqah',
        'al-quran' => 'quran', 'quran' => 'quran', 'sirah' => 'sirah', 'sains' => 'sains', 'umum' => 'umum'];

    public const SAMPLES = [
        ['topic' => 'umum', 'level' => 0, 'question' => 'Apakah ibu negara Malaysia?', 'answer' => 'Kuala Lumpur', 'others' => ['Putrajaya', 'Shah Alam', 'Melaka']],
        ['topic' => 'sains', 'level' => 1, 'question' => 'Haiwan yang manakah bertelur?', 'answer' => 'Ayam', 'others' => ['Kucing', 'Lembu', 'Arnab']],
        ['topic' => 'umum', 'level' => 1, 'question' => 'Seminggu ada tujuh hari.', 'answer' => 'Betul', 'others' => ['Salah']],
    ];

    // ================== Import ==================

    /**
     * @param array{topic:string,level:int} $default digunakan apabila fail tidak menyatakan topik atau umur
     * @return array{format:string,items:array<int,array{q:array,error:?string,notes:string[],line:int}>} line: nombor baris dalam fail
     */
    public static function parse(string $bytes, array $default): array
    {
        if (str_starts_with($bytes, "PK\x03\x04")) {
            $tmp = tempnam(sys_get_temp_dir(), 'ghiras');
            try {
                file_put_contents($tmp, $bytes);
                $found = ['Excel', self::table(Xlsx::read($tmp), $default)];
            } finally {
                @unlink($tmp);
            }
        } else {
            $text = self::utf8($bytes);
            $found = match (true) {
                (bool) preg_match('/^\s*(ANSWER|JAWAPAN)\s*:/mi', $text) => ['Aiken', self::aiken($text)],
                (bool) preg_match('/(?<!\\\\)\{[^{}]*\}/s', $text) => ['GIFT', self::gift($text)],
                (bool) preg_match('/^[^\n]*[\t;,][^\n]*[\t;,]/', ltrim($text)) => ['jadual (CSV)', self::table(self::csv($text), $default)],
                default => throw new RuntimeException('Format soalan tidak dikenali. Bandingkan dengan fail contoh, kemudian cuba lagi.'),
            };
        }
        [$format, $raw] = $found;
        if (!$raw) {
            throw new RuntimeException('Tiada soalan dijumpai.');
        }
        if (count($raw) > self::MAX_ITEMS) {
            throw new RuntimeException('Paling banyak ' . self::MAX_ITEMS . ' soalan bagi satu import. Bahagikan kepada beberapa fail.');
        }
        return ['format' => $format, 'items' => array_map(function ($i) use ($default) {
            [$q, $error] = QuizQuestions::check(($i['q'] ?? []) + $default);
            $notes = $i['notes'] ?? [];
            if (QuizQuestions::dependsOnOrder($q)) {
                $notes[] = 'Pilihan diacak semasa permainan, jadi pilihan seperti “Semua di atas” mungkin mengelirukan.';
            }
            return ['q' => $q, 'error' => $i['error'] ?? $error, 'notes' => $notes, 'line' => $i['line']];
        }, $raw)];
    }

    private static function utf8(string $s): string
    {
        $s = match (true) {
            str_starts_with($s, "\xFF\xFE") => mb_convert_encoding(substr($s, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($s, "\xFE\xFF") => mb_convert_encoding(substr($s, 2), 'UTF-8', 'UTF-16BE'),
            str_starts_with($s, "\xEF\xBB\xBF") => substr($s, 3),
            default => $s,
        };
        if (!mb_check_encoding($s, 'UTF-8')) {
            $s = mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
        }
        return str_replace(["\r\n", "\r"], "\n", $s);
    }

    private static function aiken(string $text): array
    {
        $out = [];
        $new = ['line' => 0, 'question' => '', 'options' => []];
        $cur = $new;
        $gap = false;
        $push = function (?string $answer) use (&$out, &$cur, $new) {
            $o = $cur['options'];
            $right = $answer === null ? null : ($o[$answer] ?? null);
            unset($o[$answer ?? '']);
            $out[] = ['line' => $cur['line'], 'q' => ['question' => $cur['question'], 'answer' => $right ?? '', 'others' => array_values($o)],
                'error' => match (true) {
                    $answer === null => 'Baris ANSWER tiada.',
                    $right === null => "ANSWER: $answer tidak sepadan dengan mana-mana pilihan.",
                    default => null,
                }];
            $cur = $new;
        };
        foreach (explode("\n", $text) as $i => $line) {
            $line = trim($line);
            if ($line === '') {
                $gap = true;
                continue;
            }
            if (preg_match('/^(?:ANSWER|JAWAPAN)\s*:\s*\(?([A-Z])\b/i', $line, $m)) {
                $cur['line'] = $cur['line'] ?: $i + 1;
                $push(strtoupper($m[1]));
            } elseif ($cur['question'] !== '' && preg_match('/^([A-Z])[.)]\s*(.+)$/iu', $line, $m)) {
                $key = strtoupper($m[1]);
                // Huruf yang berulang dikekalkan sebagai pilihan berasingan supaya soalan ditanda bermasalah, bukan hilang
                $cur['options'][isset($cur['options'][$key]) ? "$key#$i" : $key] = $m[2];
            } elseif ($cur['options'] && !$gap) {
                $cur['options'][array_key_last($cur['options'])] .= " $line";
            } else {
                if ($cur['options']) {
                    $push(null);
                }
                $cur['line'] = $cur['line'] ?: $i + 1;
                $cur['question'] = trim($cur['question'] . ' ' . ($cur['question'] === '' ? preg_replace('/^\d+[.)]\s+/', '', $line) : $line));
            }
            $gap = false;
        }
        if ($cur['question'] !== '') {
            $push(null);
        }
        return $out;
    }

    private static function gift(string $text): array
    {
        // Aksara yang dilepaskan (\=, \{ ...) disimpan sementara dalam kawasan guna persendirian Unicode
        $text = preg_replace_callback('/\\\\([~=#{}:\\\\n])/', fn ($m) => $m[1] === 'n' ? ' ' : mb_chr(0xE000 + ord($m[1])), $text);
        $plain = function (string $s): string {
            if (preg_match('/^\s*\[(html|moodle|plain|markdown)\]/i', $s, $m)) {
                $s = substr($s, strlen($m[0]));
                $s = in_array(strtolower($m[1]), ['html', 'moodle'], true) ? html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5) : $s;
            }
            return trim((string) preg_replace_callback('/[\x{E000}-\x{E07F}]/u', fn ($m) => chr(mb_ord($m[0]) - 0xE000), $s));
        };
        $out = [];
        $where = [];
        $block = '';
        $start = 0;
        foreach ([...explode("\n", $text), ''] as $i => $line) {
            if (preg_match('/^\s*\/\//', $line)) {
                continue;
            }
            if (preg_match('/^\s*\$CATEGORY\s*:(.*)$/i', $line, $m)) {
                $where = self::category($plain($m[1]));
                continue;
            }
            if (trim($line) !== '') {
                $start = $block === '' ? $i + 1 : $start;
                $block .= "$line\n";
                continue;
            }
            if ($block !== '') {
                $out[] = ['line' => $start] + self::giftQuestion($block, $plain, $where);
                $block = '';
            }
        }
        return $out;
    }

    private static function giftQuestion(string $block, callable $plain, array $where): array
    {
        $block = preg_replace('/^\s*::.*?::/s', '', $block);
        if (!preg_match('/^(.*?)\{(.*?)\}(.*)$/s', $block, $m)) {
            return ['q' => ['question' => $plain($block)] + $where, 'error' => 'Tiada jawapan dalam kurungan { }.'];
        }
        $q = ['question' => $plain($m[1]) . (trim($m[3]) === '' ? '' : ' _____ ' . $plain($m[3]))] + $where;
        $body = trim($m[2]);
        if (preg_match('/^(T|TRUE|F|FALSE)\s*(#|$)/i', $body, $t)) {
            $true = strtoupper($t[1][0]) === 'T';
            return ['q' => $q + ['answer' => $true ? 'Betul' : 'Salah', 'others' => [$true ? 'Salah' : 'Betul']]];
        }
        $right = $wrong = [];
        foreach (preg_split('/(?=[=~])/', $body, -1, PREG_SPLIT_NO_EMPTY) as $part) {
            if (!in_array($part[0], ['=', '~'], true)) {
                continue;
            }
            $full = preg_match('/^.\s*%100(\.0+)?%/', $part);
            $label = $plain(explode('#', preg_replace('/^.\s*(%-?[\d.]+%)?/', '', $part), 2)[0]);
            $part[0] === '=' || $full ? $right[] = $label : $wrong[] = $label;
        }
        return ['q' => $q + ['answer' => $right[0] ?? '', 'others' => $wrong], 'error' => match (true) {
            $body === '' || $body[0] === '#' || str_contains($body, '->') || ($right && !$wrong) => 'Hanya soalan aneka pilihan dan betul/salah boleh diimport.',
            count($right) !== 1 => 'Mesti ada tepat satu jawapan betul.',
            default => null,
        }];
    }

    /** "Ghiras/Sains/Hingga 9 tahun" => topik dan umur yang dikenali. */
    private static function category(string $path): array
    {
        $out = [];
        foreach (explode('/', $path) as $part) {
            if (($t = self::topic($part)) !== null) {
                $out['topic'] = $t;
            } elseif (($l = self::level($part)) !== null) {
                $out['level'] = $l;
            }
        }
        return $out;
    }

    private static function topic(string $s): ?string
    {
        $s = mb_strtolower(trim($s));
        $names = array_map(mb_strtolower(...), QuizQuestions::topics());
        return array_search($s, $names, true) ?: self::ALIASES[$s] ?? null;
    }

    private static function level(string $s): ?int
    {
        $s = mb_strtolower(trim($s));
        $i = array_search($s, array_map(mb_strtolower(...), QuizQuestions::LEVELS), true);
        return $i !== false ? $i : (preg_match('/^[0-3]$/', $s) ? (int) $s : null);
    }

    /** @return array<int,array<int,string>> nombor baris => sel */
    private static function csv(string $text): array
    {
        $text = ltrim($text, "\n");
        $first = strtok($text, "\n");
        $count = array_map(fn ($d) => substr_count($first, $d), ["\t" => "\t", ';' => ';', ',' => ',']);
        arsort($count);
        $h = fopen('php://temp', 'r+');
        fwrite($h, $text);
        rewind($h);
        $rows = [];
        for ($n = 1; ($r = fgetcsv($h, null, array_key_first($count), '"', '')) !== false; $n++) {
            $rows[$n] = array_map(strval(...), $r);
        }
        fclose($h);
        return $rows;
    }

    private static function table(array $rows, array $default): array
    {
        $rows = array_filter(array_map(fn ($r) => array_map(trim(...), $r), $rows), fn ($r) => implode('', $r) !== '');
        // Tanpa baris tajuk, lajur mengikut turutan HEAD
        $col = ['topik' => 0, 'umur' => 1, 'soalan' => 2, 'jawapan' => 3, 'pilihan' => [4, 5, 6, 7]];
        $head = array_map(mb_strtolower(...), reset($rows) ?: []);
        if (in_array('soalan', $head, true)) {
            unset($rows[array_key_first($rows)]);
            $find = fn (string $start) => array_keys(array_filter($head, fn ($h) => str_starts_with($h, $start)));
            $col = ['topik' => $find('topik')[0] ?? -1, 'umur' => $find('umur')[0] ?? -1, 'soalan' => array_search('soalan', $head, true), 'jawapan' => $find('jawapan')[0] ?? -1, 'pilihan' => $find('pilihan')];
        }
        $out = [];
        foreach ($rows as $n => $r) {
            $q = ['question' => $r[$col['soalan']] ?? '', 'answer' => $r[$col['jawapan']] ?? '', 'others' => array_map(fn ($c) => $r[$c] ?? '', $col['pilihan'])];
            $notes = [];
            if (($t = $r[$col['topik']] ?? '') !== '') {
                $q['topic'] = self::topic($t) ?? $default['topic'];
                if (self::topic($t) === null) {
                    $notes[] = "Topik “{$t}” tidak dikenali.";
                }
            }
            if (($u = $r[$col['umur']] ?? '') !== '') {
                $q['level'] = self::level($u) ?? $default['level'];
                if (self::level($u) === null) {
                    $notes[] = "Umur “{$u}” tidak dikenali.";
                }
            }
            $out[] = ['line' => $n, 'q' => $q, 'notes' => $notes];
        }
        return $out;
    }

    // ================== Eksport ==================

    /** @param array<int,array> $questions @return array{0:string,1:string,2:string} kandungan, jenis MIME dan sambungan fail */
    public static function export(array $questions, string $format): array
    {
        return match ($format) {
            'aiken' => [self::toAiken($questions), 'text/plain; charset=utf-8', 'txt'],
            'gift' => [self::toGift($questions), 'text/plain; charset=utf-8', 'txt'],
            'xlsx' => [self::toXlsx($questions), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'xlsx'],
        };
    }

    private static function toAiken(array $questions): string
    {
        $out = '';
        foreach ($questions as $q) {
            // Kedudukan jawapan berbeza bagi setiap soalan, tetapi sama setiap kali dieksport
            $at = crc32($q['question']) % (count($q['others']) + 1);
            $o = $q['others'];
            array_splice($o, $at, 0, [$q['answer']]);
            $out .= $q['question'] . "\n";
            foreach ($o as $i => $t) {
                $out .= chr(65 + $i) . ". $t\n";
            }
            $out .= 'ANSWER: ' . chr(65 + $at) . "\n\n";
        }
        return $out;
    }

    private static function toGift(array $questions): string
    {
        $esc = fn (string $s) => preg_replace('/[~=#{}:\\\\]/', '\\\\$0', $s);
        $out = '';
        $last = null;
        foreach ($questions as $q) {
            $cat = 'Ghiras/' . QuizQuestions::topics()[$q['topic']] . '/' . QuizQuestions::LEVELS[$q['level']];
            if ($cat !== $last) {
                $out .= "\$CATEGORY: $cat\n\n";
                $last = $cat;
            }
            $out .= $esc($q['question']) . " {\n=" . $esc($q['answer']) . "\n" . implode('', array_map(fn ($o) => '~' . $esc($o) . "\n", $q['others'])) . "}\n\n";
        }
        return $out;
    }

    private static function toXlsx(array $questions): string
    {
        $rows = array_map(fn ($q) => [QuizQuestions::topics()[$q['topic']], QuizQuestions::LEVELS[$q['level']], $q['question'], $q['answer'], ...$q['others']], array_values($questions));
        $options = [array_values(QuizQuestions::topics()), array_values(QuizQuestions::LEVELS)];
        return (new Xlsx())->sheet('Soalan', self::HEAD, $rows, [20, 20, 60, 24, 24, 24, 24, 24])
            ->sheet('Panduan', ['Topik yang boleh digunakan', 'Umur yang boleh digunakan'], array_map(fn ($i) => [$options[0][$i], $options[1][$i] ?? ''], array_keys($options[0])), [30, 30])->output();
    }
}
