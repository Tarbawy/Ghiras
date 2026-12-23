<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Hijri;
use App\Support\Sql as DB;
use DateTime;
use RuntimeException;

/**
 * Jejak Tumbesaran: ukuran badan dari semasa ke semasa.
 * Tiada mata diberikan. Tafsiran BMI dan persentil hanya untuk ibu bapa; anak hanya melihat pertambahannya sendiri.
 */
final class Growth
{
    /** medan => [label, unit, min, maks, ikon, cara mengukur] */
    public const NUMBERS = [
        'height_cm' => ['Tinggi', 'cm', 40, 220, '📏', 'Tanpa kasut, tumit dan belakang rapat ke dinding, pandang ke hadapan.'],
        'weight_kg' => ['Berat', 'kg', 1.5, 200, '⚖️', 'Pakaian nipis, tanpa kasut.'],
        'foot_cm' => ['Panjang tapak kaki', 'cm', 5, 35, '🦶', 'Dari tumit ke hujung jari paling panjang.'],
        'waist_cm' => ['Lilitan pinggang', 'cm', 25, 160, '👖', 'Berguna untuk membeli atau menjahit pakaian.'],
        'head_cm' => ['Lilitan kepala', 'cm', 25, 60, '👶', 'Untuk anak bawah 5 tahun, ukur di atas kening.'],
    ];
    /** medan => [label, contoh, had aksara, ikon] */
    public const TEXTS = [
        'shoe_size' => ['Saiz kasut', 'cth. 34 atau UK 2', 10, '👟'],
        'clothes_size' => ['Saiz baju', 'cth. 10 tahun, S, 28', 20, '👕'],
    ];
    public const REMIND_DAYS = 90;
    private const MONTH_DAYS = 30.4375;

    public static function numbersFor(array $child): array
    {
        $age = age($child['birth_date']);
        return $age !== null && $age >= 5 ? array_diff_key(self::NUMBERS, ['head_cm' => 1]) : self::NUMBERS;
    }

    /** @return array<int,array> terkini dahulu */
    public static function records(int $childId): array
    {
        return DB::all('SELECT m.*, u.name AS recorder FROM child_measurements m LEFT JOIN users u ON u.id = m.recorded_by
             WHERE m.child_id = ? ORDER BY m.measured_on DESC', [$childId]);
    }

    public static function find(int $familyId, int $childId, int $id): ?array
    {
        return DB::one('SELECT * FROM child_measurements WHERE id = ? AND child_id = ? AND family_id = ?', [$id, $childId, $familyId]);
    }

    /** Anak hanya boleh membetulkan rekod yang dibuatnya sendiri; ibu bapa boleh membetulkan semua. */
    public static function canEdit(array $record, int $userId, bool $isParent): bool
    {
        return $isParent || (int) $record['recorded_by'] === $userId;
    }

    /** Simpan ukuran. Tanpa $id, rekod sedia ada pada tarikh yang sama dilengkapkan, bukan digandakan. */
    public static function save(int $familyId, int $childId, int $userId, bool $isParent, array $data, ?int $id = null): void
    {
        $values = array_intersect_key($data, self::NUMBERS + self::TEXTS);
        if (!array_filter($values, fn ($v) => $v !== null)) {
            throw new RuntimeException('Isi sekurang-kurangnya satu ukuran.');
        }
        $same = DB::one('SELECT * FROM child_measurements WHERE child_id = ? AND measured_on = ?', [$childId, $data['measured_on']]);
        if ($id !== null) {
            $cur = self::find($familyId, $childId, $id);
            if (!$cur || !self::canEdit($cur, $userId, $isParent)) {
                throw new RuntimeException('Rekod ini tidak boleh diubah.');
            }
            if ($same && (int) $same['id'] !== $id) {
                throw new RuntimeException('Sudah ada rekod lain pada tarikh itu.');
            }
            DB::update('child_measurements', $data, 'id = :id', ['id' => $id]);
            return;
        }
        if ($same) {
            if (!self::canEdit($same, $userId, $isParent)) {
                throw new RuntimeException('Ayah atau ibu sudah merekod ukuran pada tarikh ini. Minta mereka membetulkannya jika perlu.');
            }
            DB::update('child_measurements', array_filter($data, fn ($v) => $v !== null), 'id = :id', ['id' => $same['id']]);
            return;
        }
        DB::insert('child_measurements', $data + ['family_id' => $familyId, 'child_id' => $childId, 'recorded_by' => $userId]);
    }

    /** Umur dalam dua kalendar pada satu tarikh, atau null jika tarikh lahir belum diisi. */
    public static function ages(array $child, ?string $on = null): ?array
    {
        if (!$child['birth_date']) {
            return null;
        }
        $on ??= today_str();
        $d = (new DateTime($child['birth_date']))->diff(new DateTime($on));
        return ['masihi' => [$d->y, $d->m], 'hijri' => Hijri::age($child['birth_date'], (int) $child['birth_hijri_adj'], $on)];
    }

    /** Hari lahir akan datang: ['masihi' => tarikh, 'hijri' => tarikh Masihi bagi ulang tahun Hijrah]. */
    public static function nextBirthdays(array $child): array
    {
        $a = self::ages($child);
        $m = date('Y-m-d', strtotime($child['birth_date'] . ' +' . ($a['masihi'][0] + 1) . ' years'));
        return ['masihi' => $m, 'hijri' => Hijri::anniversary($child['birth_date'], (int) $child['birth_hijri_adj'], $a['hijri'][0] + 1)];
    }

    /** Titik satu medan, lama ke baharu: [[tarikh, nilai], ...] */
    public static function series(array $records, string $field): array
    {
        $out = [];
        foreach (array_reverse($records) as $r) {
            if ($r[$field] !== null) {
                $out[] = [$r['measured_on'], (float) $r[$field]];
            }
        }
        return $out;
    }

    /** BMI bagi setiap rekod berat, menggunakan tinggi pada hari itu atau dalam 90 hari sebelumnya. */
    public static function bmiSeries(array $records): array
    {
        $heights = self::series($records, 'height_cm');
        $out = [];
        foreach (self::series($records, 'weight_kg') as [$date, $kg]) {
            $h = null;
            foreach ($heights as [$hd, $cm]) {
                if ($hd <= $date && self::days($hd, $date) <= 90) {
                    $h = $cm;
                }
            }
            if ($h) {
                $out[] = [$date, round($kg / ($h / 100) ** 2, 1)];
            }
        }
        return $out;
    }

    private static function days(string $a, string $b): int
    {
        return (int) (new DateTime($a))->diff(new DateTime($b))->days;
    }

    /** Parameter LMS WHO pada umur (bulan, boleh pecahan); null di luar 0-19 tahun atau tanpa jantina. */
    private static function lms(string $kind, ?string $gender, float $months): ?array
    {
        static $data = null;
        $data ??= require resource_path('data/who-growth.php');
        $t = $data[$kind][$gender ?? ''] ?? null;
        if (!$t || $months < 0 || $months > 228) {
            return null;
        }
        $i = (int) floor($months);
        // Rujukan berubah daripada ukuran baring kepada berdiri pada 24 bulan: jangan sisip antara kedua-duanya
        $f = $i === 23 || $i === 228 ? 0.0 : $months - $i;
        return array_map(fn ($a, $b) => $a + ($b - $a) * $f, $t[$i], $t[$f > 0 ? $i + 1 : $i]);
    }

    private static function valueAt(array $lms, float $z): float
    {
        [$l, $m, $s] = $lms;
        return abs($l) < 1e-7 ? $m * exp($s * $z) : $m * (1 + $l * $s * $z) ** (1 / $l);
    }

    /** Skor-z WHO; melebihi 3 sisihan piawai, jarak diukur secara lurus seperti kaedah WHO. */
    public static function zscore(string $kind, array $child, string $date, float $value): ?float
    {
        if (!$child['birth_date'] || $date < $child['birth_date']) {
            return null;
        }
        $p = self::lms($kind, $child['gender'], self::days($child['birth_date'], $date) / self::MONTH_DAYS);
        if (!$p) {
            return null;
        }
        [$l, $m, $s] = $p;
        $z = abs($l) < 1e-7 ? log($value / $m) / $s : (($value / $m) ** $l - 1) / ($l * $s);
        if (abs($z) > 3) {
            $sign = $z <=> 0;
            $sd3 = self::valueAt($p, 3.0 * $sign);
            $z = $sign * 3 + ($value - $sd3) / abs($sd3 - self::valueAt($p, 2.0 * $sign));
        }
        return $z;
    }

    /** Kedudukan antara 100 kanak-kanak sebaya (1-99). */
    public static function percentile(float $z): int
    {
        $t = 1 / (1 + 0.2316419 * abs($z));
        $tail = exp(-$z * $z / 2) / sqrt(2 * M_PI) * $t * (0.319381530 + $t * (-0.356563782 + $t * (1.781477937 + $t * (-1.821255978 + $t * 1.330274429))));
        return max(1, min(99, (int) round(100 * ($z > 0 ? 1 - $tail : $tail))));
    }

    /** @return array{string,bool} [label, perlu perhatian] mengikut pengelasan WHO */
    public static function bmiLabel(float $z, bool $under5): array
    {
        $over = $under5 ? 1 : 0;
        return match (true) {
            $z < -3 => ['Sangat kurang berat', true],
            $z < -2 => ['Kurang berat', true],
            $z > 2 + $over => ['Obesiti', true],
            $z > 1 + $over => ['Berlebihan berat', true],
            default => ['Dalam julat sihat', false],
        };
    }

    public static function heightLabel(float $z): array
    {
        return match (true) {
            $z < -3 => ['Sangat rendah untuk umur', true],
            $z < -2 => ['Rendah untuk umur', true],
            $z > 3 => ['Sangat tinggi untuk umur', true],
            default => ['Dalam julat biasa', false],
        };
    }

    /** Garis rujukan WHO (-2, median, +2) antara dua tarikh, untuk carta ibu bapa. */
    public static function reference(string $kind, array $child, string $from, string $to): array
    {
        $out = [];
        if (!$child['birth_date']) {
            return $out;
        }
        $span = max(1, self::days($from, $to));
        for ($i = 0; $i <= 24; $i++) {
            $date = date('Y-m-d', strtotime($from . ' +' . (int) round($span * $i / 24) . ' days'));
            $p = $date >= $child['birth_date'] ? self::lms($kind, $child['gender'], self::days($child['birth_date'], $date) / self::MONTH_DAYS) : null;
            if ($p) {
                $out[] = [$date, self::valueAt($p, -2), $p[1], self::valueAt($p, 2)];
            }
        }
        return $out;
    }

    /** Kadar pertambahan tinggi (cm setahun) berbanding rekod terkini yang sekurang-kurangnya 6 bulan lebih awal. */
    public static function heightRate(array $heights): ?array
    {
        $last = end($heights);
        foreach (array_reverse($heights) as [$date, $cm]) {
            $days = self::days($date, $last[0]);
            if ($days >= 180) {
                return ['from' => $date, 'to' => $last[0], 'gain' => round($last[1] - $cm, 1), 'per_year' => round(($last[1] - $cm) / $days * 365.25, 1)];
            }
        }
        return null;
    }

    /** Analisis untuk ibu bapa. */
    public static function analysis(array $child, array $records): array
    {
        $heights = self::series($records, 'height_cm');
        $bmis = self::bmiSeries($records);
        $out = ['heights' => $heights, 'bmis' => $bmis, 'height' => null, 'bmi' => null, 'rate' => $heights ? self::heightRate($heights) : null, 'notes' => []];
        $isUnder5 = fn (string $d) => $child['birth_date'] && self::days($child['birth_date'], $d) / self::MONTH_DAYS <= 60;

        if ($heights) {
            [$d, $v] = end($heights);
            $z = self::zscore('height', $child, $d, $v);
            $out['height'] = ['date' => $d, 'value' => $v, 'pct' => $z === null ? null : self::percentile($z), 'label' => $z === null ? null : self::heightLabel($z)];
            if ($z !== null && $out['height']['label'][1]) {
                $out['notes'][] = 'Tinggi berada di luar julat biasa WHO bagi umurnya. Tinggi ibu bapa turut mempengaruhi. Bincangkan dengan doktor atau klinik kesihatan.';
            }
            $prev = $heights[count($heights) - 2] ?? null;
            if ($prev && $v < $prev[1] - 1) {
                $out['notes'][] = 'Tinggi terkini lebih rendah daripada rekod sebelumnya. Mungkin tersilap ukur, cuba ukur semula.';
            } elseif ($out['rate'] && $child['birth_date']) {
                $r = $out['rate'];
                $ageThen = self::days($child['birth_date'], $r['from']) / 365.25;
                $ageNow = self::days($child['birth_date'], $r['to']) / 365.25;
                if ($r['per_year'] < 4 && $ageThen >= 3 && $ageNow <= 10) {
                    $out['notes'][] = 'Pertambahan tinggi kurang daripada 4 cm setahun. Ulang ukuran, dan jika masih sama, bincangkan dengan doktor.';
                }
                $z0 = self::zscore('height', $child, $r['from'], $v - $r['gain']);
                if ($z !== null && $z0 !== null && $z0 - $z >= 1) {
                    $out['notes'][] = 'Kedudukan tinggi berbanding rakan sebaya menurun dengan ketara. Bawa rekod ini kepada doktor.';
                }
            }
        }
        if ($bmis) {
            [$d, $v] = end($bmis);
            $z = self::zscore('bmi', $child, $d, $v);
            $out['bmi'] = ['date' => $d, 'value' => $v, 'pct' => $z === null ? null : self::percentile($z), 'label' => $z === null ? null : self::bmiLabel($z, $isUnder5($d))];
            if ($z !== null && $out['bmi']['label'][1]) {
                $out['notes'][] = 'BMI berada di luar julat sihat WHO bagi umurnya. Elakkan komen tentang bentuk badan anak. Mulakan dengan tabiat sekeluarga (makanan, tidur, aktiviti fizikal) dan dapatkan nasihat klinik kesihatan.';
            }
        }
        return $out;
    }
}
