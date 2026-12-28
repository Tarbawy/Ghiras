<?php

namespace Tests\Unit;

use App\Services\Boards\WordPlot;
use App\Services\WordList;
use Tests\TestCase;

/** Peraturan papan dan senarai kata Taman Kata. */
class WordPlotTest extends TestCase
{
    private function spot(int $row, int $col, string $word, bool $down = false): array
    {
        $out = [];
        foreach (mb_str_split($word) as $k => $l) {
            $out[($row + ($down ? $k : 0)) * 11 + $col + ($down ? 0 : $k)] = $l;
        }
        return $out;
    }

    private function check(array $p, array $put, string $lang = 'ms'): array
    {
        return WordPlot::check($p, $lang, $put, fn ($w) => WordList::find($lang, $w) !== null);
    }

    private function empty(): array
    {
        return ['drops' => []] + WordPlot::start();
    }

    public function test_placing_and_scoring(): void
    {
        $p = $this->empty();
        $this->assertStringContainsString('tengah', $this->check($p, $this->spot(0, 0, 'buku'))['error']);
        $r = $this->check($p, $this->spot(5, 4, 'buku'));
        $this->assertSame(['buku', 7], [$r['word'], $r['points']]);
        $p = ['fly' => null] + WordPlot::plant($p, $this->spot(5, 4, 'buku'), 'buku');

        $this->assertStringContainsString('bersambung', $this->check($p, $this->spot(0, 0, 'ibu'))['error']);
        $this->assertStringContainsString('satu baris', $this->check($p, [0 => 'a', 12 => 'b'])['error']);
        $this->assertStringContainsString('berisi', $this->check($p, $this->spot(5, 4, 'batu'))['error']);
        $this->assertStringContainsString('petak kosong', $this->check($p, [4 * 11 + 4 => 'a', 7 * 11 + 4 => 'a'])['error']);
        // b-a-t-u menegak melalui b pada buku
        $down = array_diff_key($this->spot(5, 4, 'batu', true), [59 => 1]);
        $this->assertSame(['batu', ['batu'], 7], [($r = $this->check($p, $down))['word'], $r['words'], $r['points']]);
        // Air +3, dan rama-rama menggandakan mata kata sahaja
        $this->assertSame(17, $this->check(['drops' => [70], 'fly' => 81] + $p, $down)['points']);
        $this->assertSame('unknown', $this->check($p, array_diff_key($this->spot(5, 4, 'bxz', true), [59 => 1]))['error']);
        $this->assertStringContainsString('sudah ditanam', $this->check($p, array_diff_key($this->spot(3, 6, 'buku', true), [61 => 1]))['error']);
        // Kata sisi yang terbentuk mesti sah juga
        $this->assertSame('unknown', $this->check($p, $this->spot(6, 4, 'ibu'))['error']);
        // Tidak bersambung dari hujung baris ke baris seterusnya
        $q = ['fly' => null, 'grid' => array_replace($p['grid'], [10 => 'a'])] + $p;
        $this->assertStringContainsString('bersambung', $this->check($q, [11 => 'k', 12 => 'u'])['error']);
    }

    public function test_racks_always_have_vowels_and_the_garden_can_grow(): void
    {
        foreach (array_keys(WordList::LANGS) as $lang) {
            $common = WordList::common($lang, 1500);
            $this->assertCount(1500, $common);
            $known = fn ($w) => WordList::find($lang, $w) !== null;
            [$p, $stuck] = [WordPlot::start(), 0];
            for ($i = 0; $i < 12; $i++) {
                $rack = WordPlot::refill($lang, []);
                $this->assertCount(WordPlot::RACK, $rack);
                $this->assertGreaterThanOrEqual(2, count(array_intersect($rack, ['a', 'e', 'i', 'o', 'u', 'ا', 'و', 'ي'])));
                if (!$s = WordPlot::suggest($p, $lang, $rack, $common, $known)) {
                    $stuck++;
                    continue;
                }
                $this->assertArrayNotHasKey('error', WordPlot::check($p, $lang, $s['put'], $known));
                $this->assertSame([], array_diff($s['put'], $rack));
                $p = WordPlot::plant($p, $s['put'], $s['word']);
                $this->assertSame('', $p['grid'][$p['fly']]);
            }
            $this->assertLessThan(4, $stuck, $lang);
        }
    }

    public function test_word_lists(): void
    {
        foreach (['ms' => 'solat rumah membaca sekolah masjid', 'en' => 'house colour color reading', 'ar' => 'كتاب مسجد مدرسة قلم'] as $lang => $words) {
            foreach (explode(' ', $words) as $w) {
                $this->assertSame($w, WordList::find($lang, $w));
            }
            $this->assertNull(WordList::find($lang, 'zzxq'));
            $this->assertNull(WordList::find($lang, ''));
            foreach (file(resource_path("data/kata/$lang.txt"), FILE_IGNORE_NEW_LINES) as $line) {
                [$tiles, $spell] = [...explode("\t", $line), null];
                if ($line !== '' && ($tiles !== WordList::fold($spell ?? $tiles) || mb_strlen($tiles) > WordPlot::SIZE || !preg_match($lang === 'ar' ? '/^[ء-ي]+$/u' : '/^[a-z]+$/', $tiles))) {
                    $this->fail("$lang: $line");
                }
            }
        }
        $this->assertSame('أب', WordList::find('ar', 'اب'));
        $this->assertSame('kucing', WordList::meaning('en', 'cat'));
        $this->assertSame('بَيْت: rumah', WordList::meaning('ar', 'بيت'));
        $this->assertStringContainsString('cat', WordList::meaning('ms', 'kucing'));
        $this->assertNull(WordList::meaning('en', 'zebra'));
    }
}
