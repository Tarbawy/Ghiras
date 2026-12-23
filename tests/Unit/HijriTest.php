<?php

namespace Tests\Unit;

use App\Support\Hijri;
use PHPUnit\Framework\TestCase;

class HijriTest extends TestCase
{
    public function test_known_umm_al_qura_dates(): void
    {
        $this->assertSame([1445, 9, 1], Hijri::from('2024-03-11'));   // 1 Ramadan 1445
        $this->assertSame([1446, 1, 1], Hijri::from('2024-07-07'));   // Awal Muharam 1446
        $this->assertSame('2025-03-30', Hijri::toGregorian(1446, 10, 1)); // Syawal 1446
        $this->assertSame('1 Ramadan 1445H', Hijri::format('2024-03-11'));
        $this->assertSame('2 Ramadan 1445H', Hijri::format('2024-03-11', 1));
        $this->assertSame('2024-03-12', Hijri::toGregorian(1445, 9, 1, -1));
    }

    public function test_round_trip_age_and_validity(): void
    {
        for ($t = strtotime('2005-01-01 UTC'); $t < strtotime('2035-01-01 UTC'); $t += 86400 * 11) {
            $d = gmdate('Y-m-d', $t);
            $this->assertSame($d, Hijri::toGregorian(...Hijri::from($d)));
        }
        $this->assertFalse(Hijri::valid(1445, 13, 1));
        $this->assertFalse(Hijri::valid(1445, 9, 31));
        $birth = '2011-03-10';
        $full = Hijri::anniversary($birth, 0, 15);
        $this->assertSame([15, 0], Hijri::age($birth, 0, $full));
        $this->assertSame([14, 11], Hijri::age($birth, 0, date('Y-m-d', strtotime("$full -1 day"))));
        $this->assertLessThan('2026-03-10', $full); // tahun Hijrah lebih pendek
    }
}
