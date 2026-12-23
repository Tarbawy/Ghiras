<?php
declare(strict_types=1);

namespace App\Support;

use IntlCalendar;

/**
 * Penukaran tarikh Masihi dan Hijrah (kalendar Umm al-Qura melalui sambungan PHP intl).
 * Takwim rasmi Malaysia boleh berbeza sehari, jadi pemanggil boleh memberi pelarasan -1, 0 atau +1 hari.
 * Tarikh Hijrah diwakili sebagai [tahun, bulan, hari].
 */
final class Hijri
{
    public const MONTHS = [1 => 'Muharam', 'Safar', 'Rabiulawal', 'Rabiulakhir', 'Jamadilawal', 'Jamadilakhir',
        'Rejab', 'Syaaban', 'Ramadan', 'Syawal', 'Zulkaedah', 'Zulhijah'];

    private static function calendar(): IntlCalendar
    {
        $c = IntlCalendar::createInstance('UTC', 'en@calendar=islamic-umalqura');
        $c->clear();
        return $c;
    }

    /** @return array{int,int,int} */
    public static function from(string $date, int $adj = 0): array
    {
        $c = self::calendar();
        $c->setTime((strtotime($date . ' 12:00:00 UTC') + $adj * 86400) * 1000.0);
        return [$c->get(IntlCalendar::FIELD_YEAR), $c->get(IntlCalendar::FIELD_MONTH) + 1, $c->get(IntlCalendar::FIELD_DAY_OF_MONTH)];
    }

    /** Hari yang tidak wujud (cth. 30 haribulan dalam bulan 29 hari) jatuh pada 1 haribulan berikutnya. */
    public static function toGregorian(int $y, int $m, int $d, int $adj = 0): string
    {
        $c = self::calendar();
        $c->set($y, $m - 1, $d, 12, 0, 0);
        return gmdate('Y-m-d', (int) ($c->getTime() / 1000) - $adj * 86400);
    }

    public static function valid(int $y, int $m, int $d): bool
    {
        return $y >= 1300 && $y <= 1600 && $m >= 1 && $m <= 12 && $d >= 1 && $d <= 30
            && self::from(self::toGregorian($y, $m, $d)) === [$y, $m, $d];
    }

    public static function format(string $date, int $adj = 0): string
    {
        [$y, $m, $d] = self::from($date, $adj);
        return $d . ' ' . self::MONTHS[$m] . ' ' . $y . 'H';
    }

    /** Umur Hijrah yang genap pada satu tarikh: [tahun, bulan]. */
    public static function age(string $birth, int $adj, string $on): array
    {
        [$y1, $m1, $d1] = self::from($birth, $adj);
        [$y2, $m2, $d2] = self::from($on);
        $months = max(0, ($y2 - $y1) * 12 + $m2 - $m1 - ($d2 < $d1 ? 1 : 0));
        return [intdiv($months, 12), $months % 12];
    }

    /** Tarikh Masihi apabila genap sekian tahun Hijrah. */
    public static function anniversary(string $birth, int $adj, int $years): string
    {
        [$y, $m, $d] = self::from($birth, $adj);
        return self::toGregorian($y + $years, $m, $d);
    }
}
