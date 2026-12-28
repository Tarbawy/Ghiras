<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Surah;
use Illuminate\Validation\ValidationException;

/**
 * Borang khas mengikut jenis amalan.
 *
 * Setiap jenis ditakrifkan sekali di sini (medan tunggal "fields" dan baris berulang "rows");
 * paparan borang, pengesahan, ringkasan dan jurnal anak semuanya membaca takrifan ini.
 * Untuk menambah jenis baharu, tambah satu entri dalam TYPES.
 *
 * Jenis medan: text | textarea | select | surah | number
 */
final class ActivityForms
{
    public const PHOTO_MODES = ['off' => 'Tiada gambar', 'optional' => 'Gambar pilihan', 'required' => 'Gambar wajib'];

    public const TYPES = [
        'general' => ['label' => 'Umum', 'icon' => '📌', 'help' => 'Tanda sahaja. Anak boleh menambah nota ringkas jika mahu.'],
        'vocab' => [
            'label' => 'Kosa kata', 'icon' => '🔤', 'help' => 'Perkataan dan makna, contohnya hafal 5 perkataan Arab atau Inggeris.',
            'journal' => 'Kamusku', 'row_label' => 'Perkataan', 'max_rows' => 20, 'auto_qty' => 'rows',
            'fields' => [
                'bahasa' => ['label' => 'Bahasa', 'type' => 'select', 'required' => true, 'options' => ['Arab', 'Inggeris', 'Melayu', 'Lain-lain']],
                'sumber' => ['label' => 'Dari mana kamu belajar?', 'type' => 'text', 'max' => 150, 'placeholder' => 'cth. buku teks, kamus, video, cikgu, ayah'],
            ],
            'rows' => [
                'perkataan' => ['label' => 'Perkataan', 'type' => 'text', 'required' => true, 'max' => 80],
                'makna' => ['label' => 'Makna', 'type' => 'text', 'required' => true, 'max' => 150],
                'ayat' => ['label' => 'Contoh ayat (pilihan)', 'type' => 'text', 'max' => 200],
            ],
        ],
        'reading' => [
            'label' => 'Bacaan', 'icon' => '📚', 'help' => 'Nama buku atau bahan bacaan dan sinopsis ringkas.',
            'journal' => 'Rak bukuku',
            'fields' => [
                'tajuk' => ['label' => 'Nama buku atau bahan bacaan', 'type' => 'text', 'required' => true, 'max' => 150],
                'penulis' => ['label' => 'Penulis (pilihan)', 'type' => 'text', 'max' => 100],
                'muka_surat' => ['label' => 'Muka surat dibaca (pilihan)', 'type' => 'text', 'max' => 40, 'placeholder' => 'cth. 1 hingga 15'],
                'sinopsis' => ['label' => 'Ceritakan sedikit isi bacaan', 'type' => 'textarea', 'required' => true, 'max' => 1000, 'placeholder' => 'Siapa atau apa yang diceritakan? Apa yang berlaku?'],
                'pengajaran' => ['label' => 'Apa yang kamu pelajari? (pilihan)', 'type' => 'textarea', 'max' => 500],
            ],
        ],
        'study' => [
            'label' => 'Ulang kaji', 'icon' => '✏️', 'help' => 'Mata pelajaran dan tajuk yang diulang kaji.',
            'journal' => 'Ulang kaji', 'row_label' => 'Tajuk', 'max_rows' => 6,
            'fields' => [
                'cara' => ['label' => 'Cara belajar (pilihan)', 'type' => 'select', 'options' => ['Membaca nota', 'Membuat latihan', 'Kerja sekolah', 'Menghafal', 'Membuat peta minda', 'Belajar bersama']],
                'faham' => ['label' => 'Apa yang kamu faham hari ini? (pilihan)', 'type' => 'textarea', 'max' => 500],
                'keliru' => ['label' => 'Ada yang masih mengelirukan? (pilihan)', 'type' => 'textarea', 'max' => 500, 'placeholder' => 'Tulis di sini supaya ayah atau ibu boleh membantu'],
            ],
            'rows' => [
                'subjek' => ['label' => 'Mata pelajaran', 'type' => 'text', 'required' => true, 'max' => 60,
                    'suggest' => ['Bahasa Melayu', 'Bahasa Inggeris', 'Matematik', 'Sains', 'Sejarah', 'Pendidikan Islam', 'Bahasa Arab', 'Geografi', 'Reka Bentuk dan Teknologi', 'Matematik Tambahan', 'Fizik', 'Kimia', 'Biologi']],
                'tajuk' => ['label' => 'Tajuk', 'type' => 'text', 'required' => true, 'max' => 150],
            ],
        ],
        'quran' => [
            'label' => 'Al-Quran', 'icon' => '📖', 'help' => 'Surah dan ayat yang dibaca, dihafal atau diulang.',
            'journal' => 'Al-Quranku', 'row_label' => 'Surah', 'max_rows' => 10, 'auto_qty' => 'ayat',
            'fields' => [
                'cara' => ['label' => 'Saya telah', 'type' => 'select', 'required' => true, 'options' => ['Membaca', 'Menghafal', 'Murajaah']],
            ],
            'rows' => [
                'surah' => ['label' => 'Surah', 'type' => 'surah', 'required' => true],
                'dari' => ['label' => 'Dari ayat', 'type' => 'number', 'required' => true],
                'hingga' => ['label' => 'Hingga ayat', 'type' => 'number', 'required' => true],
            ],
        ],
    ];

    public static function type(?string $type): array
    {
        return self::TYPES[$type] ?? self::TYPES['general'];
    }

    public static function hasForm(array $activity): bool
    {
        return isset(self::TYPES[$activity['form_type'] ?? '']['fields']);
    }

    /** Amalan yang tidak boleh ditanda dengan sekali tekan: anak mesti membuka borang dahulu. */
    public static function needsEntry(array $activity): bool
    {
        return (self::hasForm($activity) && $activity['details_required']) || ($activity['photo_mode'] ?? 'off') === 'required';
    }

    /** Kuantiti dikira daripada borang (bilangan perkataan / ayat) dan bukan ditaip oleh anak. */
    public static function autoQty(array $activity): bool
    {
        if (!$activity['per_unit']) {
            return false;
        }
        return match (self::type($activity['form_type'] ?? null)['auto_qty'] ?? null) {
            'rows' => true,
            'ayat' => mb_strtolower(trim((string) $activity['unit_label'])) === 'ayat',
            default => false,
        };
    }

    public static function quantity(array $activity, ?array $details): ?int
    {
        if (!$details || ($details['type'] ?? null) !== ($activity['form_type'] ?? null) || !self::autoQty($activity)) {
            return null;
        }
        $rows = $details['rows'] ?? [];
        $n = $details['type'] === 'quran'
            ? array_sum(array_map(fn ($r) => $r['hingga'] - $r['dari'] + 1, $rows))
            : count($rows);
        return $n ?: null;
    }

    /**
     * Sahkan input borang. Baris kosong diabaikan.
     * @return array|null butiran bersih, atau null jika anak tidak mengisi apa-apa dan borang tidak wajib
     */
    public static function validate(array $activity, array $fieldsIn, array $rowsIn): ?array
    {
        if (!self::hasForm($activity)) {
            return null;
        }
        $type = $activity['form_type'];
        $def = self::TYPES[$type];
        $required = (bool) $activity['details_required'];
        $text = fn ($v) => is_scalar($v) ? trim((string) $v) : '';

        $rows = [];
        foreach (array_values($rowsIn) as $r) {
            $r = is_array($r) ? array_map($text, array_intersect_key($r, $def['rows'] ?? [])) : [];
            if (array_filter($r, fn ($v) => $v !== '')) {
                $rows[] = $r;
            }
        }
        $fields = array_map($text, array_intersect_key($fieldsIn, $def['fields']));
        // Pilihan select sentiasa berisi, jadi ia tidak dikira sebagai "sudah diisi"
        $typed = array_filter($fields, fn ($v, $k) => $v !== '' && $def['fields'][$k]['type'] !== 'select', ARRAY_FILTER_USE_BOTH);
        if (!$required && !$rows && !$typed) {
            return null;
        }

        $errors = [];
        $clean = ['type' => $type, 'fields' => [], 'rows' => []];
        foreach ($def['fields'] as $k => $f) {
            $v = self::check($f, $fields[$k] ?? '', $f['label'], $errors, "f.$k");
            if ($v !== null) {
                $clean['fields'][$k] = $v;
            }
        }
        if (isset($def['rows'])) {
            if (!$rows) {
                $errors['r'] = 'Isi sekurang-kurangnya satu ' . mb_strtolower($def['row_label']) . '.';
            }
            if (count($rows) > $def['max_rows']) {
                $errors['r'] = "Maksimum {$def['max_rows']} baris bagi satu rekod.";
                $rows = [];
            }
            foreach ($rows as $i => $r) {
                $out = [];
                foreach ($def['rows'] as $k => $f) {
                    $v = self::check($f, $r[$k] ?? '', $def['row_label'] . ' ' . ($i + 1) . ': ' . $f['label'], $errors, "r.$i.$k");
                    if ($v !== null) {
                        $out[$k] = $v;
                    }
                }
                if ($type === 'quran' && isset($out['surah'], $out['dari'], $out['hingga'])) {
                    $max = Surah::ayat($out['surah']);
                    $name = Surah::name($out['surah']);
                    if ($out['hingga'] > $max || $out['dari'] > $max) {
                        $errors["r.$i.hingga"] = "Surah $name mempunyai $max ayat sahaja.";
                    } elseif ($out['dari'] > $out['hingga']) {
                        $errors["r.$i.hingga"] = "Surah $name: ayat akhir mesti selepas ayat mula.";
                    }
                }
                $clean['rows'][] = $out;
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        return $clean;
    }

    private static function check(array $f, string $v, string $label, array &$errors, string $key): string|int|null
    {
        if ($v === '') {
            if (!empty($f['required'])) {
                $errors[$key] = "$label perlu diisi.";
            }
            return null;
        }
        switch ($f['type']) {
            case 'select':
                if (!in_array($v, $f['options'], true)) {
                    $errors[$key] = "$label tidak sah.";
                }
                return $v;
            case 'surah':
                if (!ctype_digit($v) || !isset(Surah::LIST[(int) $v])) {
                    $errors[$key] = "$label tidak sah.";
                    return null;
                }
                return (int) $v;
            case 'number':
                if (!ctype_digit($v) || (int) $v < 1 || (int) $v > 999) {
                    $errors[$key] = "$label mesti nombor 1 atau lebih.";
                    return null;
                }
                return (int) $v;
            default:
                if (mb_strlen($v) > $f['max']) {
                    $errors[$key] = "$label terlalu panjang (maksimum {$f['max']} aksara).";
                }
                return $v;
        }
    }

    public static function decode(array|string|null $details): ?array
    {
        $d = is_string($details) ? json_decode($details, true) : $details;
        return is_array($d) && isset(self::TYPES[$d['type'] ?? '']['fields']) ? $d + ['fields' => [], 'rows' => []] : null;
    }

    /** Ringkasan sebaris untuk senarai, cth. "Al-Mulk 1–10" atau "قلم = pen, كتاب = buku". */
    public static function summary(array|string|null $details): string
    {
        $d = self::decode($details);
        if (!$d) {
            return '';
        }
        $rows = array_map(fn ($r) => self::rowText($d['type'], $r), $d['rows']);
        $more = count($rows) > 3 ? ' +' . (count($rows) - 3) . ' lagi' : '';
        $s = implode(', ', array_slice($rows, 0, 3)) . $more;
        return $d['type'] === 'reading' ? (string) ($d['fields']['tajuk'] ?? '') : $s;
    }

    public static function rowText(string $type, array $r): string
    {
        return match ($type) {
            // Aksara pengasing (FSI/PDI) supaya perkataan Arab tidak mengubah susunan pasangan lain
            'vocab' => "\u{2068}{$r['perkataan']}\u{2069} = \u{2068}{$r['makna']}\u{2069}",
            'study' => "{$r['subjek']}: {$r['tajuk']}",
            'quran' => Surah::name($r['surah']) . ' ' . ($r['dari'] === $r['hingga'] ? "ayat {$r['dari']}" : "{$r['dari']}–{$r['hingga']}"),
            default => implode(' · ', $r),
        };
    }
}
