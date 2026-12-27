<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Hijri;
use App\Support\Sql as DB;

/**
 * Kebun maya: bunga istiqamah, langit mengikut waktu dan kebun bersama keluarga.
 *
 * Prinsip:
 *  - Hanya paparan. Semuanya dikira daripada rekod amalan setiap kali dibuka; XP, GP dan tahap pokok tidak berubah.
 *  - Satu hari yang mencapai ambang konsisten = sekuntum bunga. Hari tanpa amalan berkenaan dilangkau, jadi bunga tidak layu kerananya
 *    (dan sebabnya tidak disebut). Tertinggal sehari hanya mengurangkan sekuntum, bukan semuanya.
 *  - Kebun keluarga hanya memaparkan jumlah bersama. Sumbangan setiap anak tidak didedahkan, dan semua pokok sama besar.
 */
final class Garden
{
    /** Bunga pada pokok anak datang daripada 14 hari terakhir yang dikira. */
    public const WINDOW = 14;

    /** Rantaian istiqamah => tetamu kebun [kod, nama] */
    public const GUESTS = [3 => ['lebah', 'lebah'], 7 => ['rama', 'rama-rama'], 30 => ['burung', 'burung']];

    /** Purata hari istiqamah bagi setiap anak dalam sebulan => [kod, ikon, nama] */
    public const MILESTONES = [3 => ['rama', '🦋', 'rama-rama'], 7 => ['kolam', '🐟', 'kolam ikan'], 12 => ['burung', '🐦', 'sarang burung'], 18 => ['pelangi', '🌈', 'pelangi']];

    /** Jenis pokok dalam kebun keluarga, mengikut susunan anak: [warna daun, warna buah]. */
    public const KINDS = [['#2f9e62', '#ef4444'], ['#5da832', '#fb923c'], ['#1f8a78', '#facc15'], ['#7aa62b', '#a855f7'], ['#3b9b48', '#f472b6'], ['#28866a', '#fde047']];

    /**
     * Bunga dan tetamu pokok anak daripada hasil Progress::range().
     * @param array<string,?int> $days
     * @return array{dates:list<string>,today:bool,guests:list<string>,next:?array{int,string}}
     */
    public static function bloom(array $days, int $threshold, int $streak): array
    {
        $counted = array_filter($days, fn ($p) => $p !== null);
        ksort($counted);
        $today = today_str();
        // Hari ini masih berjalan: ia hanya dikira selepas mencapai ambang
        if (isset($counted[$today]) && $counted[$today] < $threshold) {
            unset($counted[$today]);
        }
        $dates = array_keys(array_filter(array_slice($counted, -self::WINDOW, null, true), fn ($p) => $p >= $threshold));
        $guests = [];
        $next = null;
        foreach (self::GUESTS as $n => [$code, $name]) {
            if ($streak >= $n) {
                $guests[] = $code;
            } else {
                $next ??= [$n - $streak, $name];
            }
        }
        return ['dates' => $dates, 'today' => end($dates) === $today, 'guests' => $guests, 'next' => $next];
    }

    /** Semua yang diperlukan untuk melukis kebun seorang anak. */
    public static function forChild(int $familyId, int $childId): array
    {
        $threshold = Settings::int($familyId, 'streak_threshold');
        $days = Progress::range($childId, date('Y-m-d', strtotime('-120 days')), today_str());
        $streak = Progress::streakIn($days, today_str(), $threshold);
        $tot = Progress::totals($childId);
        $lvl = Progress::level($tot['xp']);
        return ['tot' => $tot, 'lvl' => $lvl, 'streak' => $streak, 'bloom' => self::bloom($days, $threshold, $streak),
            'threat' => TreeThreat::from(Recovery::noticesFor($familyId, $childId), $lvl['level'])];
    }

    /**
     * Kebun bersama bulan ini. Bilangan bunga ialah jumlah hari istiqamah semua anak, tanpa pecahan mengikut anak.
     * @return array{children:list<array>,flowers:int,today:int,before:int,gifts:list<array>,next:?array}
     */
    public static function family(int $familyId): array
    {
        $threshold = Settings::int($familyId, 'streak_threshold');
        $month = date('Y-m-01');
        $children = array_values(array_filter(FamilyService::children($familyId), fn ($c) => $c['is_active']));
        // Sasaran bergantung pada bilangan anak yang mempunyai amalan, bukan pada rekod mereka, supaya ia tidak berubah-ubah
        $with = array_column(DB::all('SELECT DISTINCT s.child_id FROM activity_assignments s JOIN activities a ON a.id = s.activity_id AND a.is_active = 1 AND a.kind = "scheduled"
             WHERE s.family_id = ? AND s.is_active = 1', [$familyId]), 'child_id');
        $n = $today = $before = $active = 0;
        foreach ($children as $c) {
            if (!in_array($c['id'], $with)) {
                continue;
            }
            $active++;
            foreach (Progress::range((int) $c['id'], date('Y-m-01', strtotime("$month -1 day")), today_str()) as $date => $pct) {
                if ($pct === null || $pct < $threshold) {
                    continue;
                }
                $date < $month ? $before++ : $n++;
                $today += $date === today_str() ? 1 : 0;
            }
        }
        $gifts = [];
        $next = null;
        foreach (self::MILESTONES as $each => [$code, $icon, $name]) {
            $need = $each * max(1, $active);
            $gifts[] = $g = ['code' => $code, 'icon' => $icon, 'name' => $name, 'need' => $need, 'open' => $n >= $need];
            $next ??= $g['open'] ? null : $g + ['left' => $need - $n];
        }
        return ['children' => $children, 'flowers' => $n, 'today' => $today, 'before' => $before, 'gifts' => $gifts, 'next' => $next];
    }

    /** Waktu langit: fajar, siang, senja atau malam. Sama seperti phaseAt() dalam kebun.js. */
    public static function phase(?int $time = null): string
    {
        $m = (int) date('G', $time ??= time()) * 60 + (int) date('i', $time);
        return match (true) {
            $m < 360, $m >= 1170 => 'malam',
            $m < 450 => 'fajar',
            $m < 1050 => 'siang',
            default => 'senja',
        };
    }

    /**
     * Bulan mengikut takwim Hijrah. Hari Hijrah bermula pada waktu maghrib, jadi malam mengikut tarikh esok.
     * @return array{day:int,label:string,path:string} path = bahagian bercahaya dalam bulatan berjejari 10
     */
    public static function moon(?int $time = null): array
    {
        $time ??= time();
        $m = (int) date('G', $time) * 60 + (int) date('i', $time);
        [, $month, $day] = Hijri::from(date('Y-m-d', $m >= 1170 ? strtotime('+1 day', $time) : $time));
        $angle = $day / 29.53 * 2 * M_PI;
        $waxing = $angle < M_PI;
        $r = round(abs(cos($angle)) * 10, 2);
        // Separuh bulatan yang bercahaya, kemudian lengkung sempadannya
        $path = 'M0-10A10 10 0 0 ' . ($waxing ? 1 : 0) . ' 0 10A' . $r . ' 10 0 0 ' . ((cos($angle) > 0) === $waxing ? 0 : 1) . ' 0-10Z';
        return ['day' => $day, 'label' => $day . ' ' . Hijri::MONTHS[$month], 'path' => $path];
    }
}
