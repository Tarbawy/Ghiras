<?php

namespace Tests\Unit;

use App\Services\ActivityForms;
use App\Support\Surah;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ActivityFormsTest extends TestCase
{
    private function act(string $type, array $x = []): array
    {
        return $x + ['form_type' => $type, 'details_required' => 1, 'per_unit' => 1, 'unit_label' => 'ayat', 'photo_mode' => 'off'];
    }

    public function test_surah_list_is_complete(): void
    {
        $this->assertCount(114, Surah::LIST);
        $this->assertSame(6236, array_sum(array_column(Surah::LIST, 1)));
    }

    public function test_quran_ranges_are_validated_and_counted(): void
    {
        $a = $this->act('quran');
        $d = ActivityForms::validate($a, ['cara' => 'Menghafal'], [['surah' => '67', 'dari' => '1', 'hingga' => '5'], ['surah' => '', 'dari' => '', 'hingga' => ''], ['surah' => '112', 'dari' => '1', 'hingga' => '4']]);
        $this->assertSame(9, ActivityForms::quantity($a, $d));
        $this->assertSame('Al-Mulk 1–5, Al-Ikhlas 1–4', ActivityForms::summary($d));
        $this->assertNull(ActivityForms::quantity($this->act('quran', ['unit_label' => 'halaman']), $d));

        foreach ([['112', '1', '5'], ['67', '9', '3'], ['115', '1', '2'], ['67', 'x', '2']] as [$s, $f, $t]) {
            try {
                ActivityForms::validate($a, ['cara' => 'Membaca'], [['surah' => $s, 'dari' => $f, 'hingga' => $t]]);
                $this->fail("Julat $s:$f-$t sepatutnya ditolak");
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
    }

    public function test_vocab_ignores_blank_rows_and_optional_form_may_be_empty(): void
    {
        $a = $this->act('vocab', ['unit_label' => 'perkataan']);
        $d = ActivityForms::validate($a, ['bahasa' => 'Arab', 'jahat' => 'x'], [['perkataan' => 'كتاب', 'makna' => 'buku', 'lain' => 'x'], ['perkataan' => ' ', 'makna' => '']]);
        $this->assertSame([['perkataan' => 'كتاب', 'makna' => 'buku']], $d['rows']);
        // Aksara pengasing arah mengekalkan susunan pasangan Arab = Melayu
        $this->assertSame("\u{2068}كتاب\u{2069} = \u{2068}buku\u{2069}", ActivityForms::summary($d));
        $this->assertSame(['bahasa' => 'Arab'], $d['fields']);
        $this->assertNull(ActivityForms::validate($this->act('vocab', ['details_required' => 0]), ['bahasa' => 'Arab'], [[]]));
        $this->expectException(ValidationException::class);
        ActivityForms::validate($a, ['bahasa' => 'Arab'], [['perkataan' => 'pen', 'makna' => '']]);
    }
}
