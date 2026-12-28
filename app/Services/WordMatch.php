<?php
declare(strict_types=1);

namespace App\Services;

use App\Services\Boards\WordPlot;
use RuntimeException;

/**
 * Taman Kata: giliran, huruf di tangan dan masa bagi dua hingga empat adik-beradik. Papan dan mata dalam WordPlot, kata dalam WordList,
 * bilik dan hadiah dalam Together.
 *
 * Setiap giliran ada masa. Giliran yang tamat dilangkau oleh advance(), yang dikira daripada masa sahaja: hasilnya sama walau siapa
 * yang bertanya, dan walaupun semua telefon ditutup. Pusingan baharu hanya bermula jika baki masa cukup untuk semua orang, jadi
 * setiap anak mendapat bilangan giliran yang sama dan permainan tidak melebihi tempohnya.
 *
 * Keadaan dalam party_rooms.board: papan WordPlot, dan
 *  lang; order: id anak mengikut giliran; turn: indeks dalam order; n: nombor giliran; at: masa giliran bermula; stop: had masa permainan;
 *  racks, points, hints, idle, limit: mengikut id anak; quiet: giliran berturut-turut tanpa kata; hint: petunjuk giliran ini; log; over
 */
final class WordMatch
{
    public const GAME = 'kata';
    public const SEATS = 4;
    /** Tempoh paling lama satu permainan (minit). */
    public const MINUTES = [10, 15, 20];
    public const DEFAULT = 10;
    /** GP hanya selepas menanam sebanyak ini kata. */
    public const EFFORT = 2;
    private const TURN = 75;
    private const TURN_YOUNG = 90;
    /** Masa giliran bagi pemain yang sudah melepaskan dua giliran berturut-turut tanpa berbuat apa-apa. */
    private const TURN_IDLE = 12;

    public static function is(string $game): bool
    {
        return $game === self::GAME;
    }

    /** party_rooms.topic: bahasa dan minit, cth. ms10. */
    public static function topic(string $lang, int $minutes): string
    {
        return $lang . $minutes;
    }

    public static function lang(string $topic): string
    {
        return substr($topic, 0, 2);
    }

    public static function minutes(string $topic): int
    {
        return (int) substr($topic, 2);
    }

    public static function name(string $topic): string
    {
        return str_replace('Bahasa ', '', WordList::LANGS[self::lang($topic)][1]) . ', ' . self::minutes($topic) . ' minit';
    }

    /** @param array<int,?int> $ages id anak => umur */
    public static function start(string $topic, array $ages, int $at): array
    {
        $order = array_keys($ages);
        shuffle($order);
        $lang = self::lang($topic);
        $each = fn (callable $fn) => array_combine($order, array_map($fn, $order));
        return WordPlot::start() + ['lang' => $lang, 'order' => $order, 'turn' => 0, 'n' => 0, 'at' => $at, 'stop' => $at + self::minutes($topic) * 60000,
            'racks' => $each(fn () => WordPlot::refill($lang, [])), 'points' => $each(fn () => 0), 'idle' => $each(fn () => 0),
            // Adik mendapat lebih petunjuk dan lebih masa
            'hints' => $each(fn ($id) => match (QuizBank::level($ages[$id])) { 1 => 4, 2 => 2, default => 1 }),
            'limit' => $each(fn ($id) => (QuizBank::level($ages[$id]) === 1 ? self::TURN_YOUNG : self::TURN) * 1000),
            'quiet' => 0, 'hint' => null, 'log' => [], 'over' => null];
    }

    private static function limit(array $p, int $id): int
    {
        return $p['idle'][$id] >= 2 ? self::TURN_IDLE * 1000 : $p['limit'][$id];
    }

    public static function deadline(array $p): int
    {
        return $p['at'] + self::limit($p, $p['order'][$p['turn']]);
    }

    /** Langkau setiap giliran yang masanya sudah tamat. */
    public static function advance(array $p, int $now): array
    {
        while (!$p['over'] && $now >= ($end = self::deadline($p))) {
            $id = $p['order'][$p['turn']];
            $p['idle'][$id]++;
            $p = self::pass($p, $end, ['id' => $id, 'kind' => 'late']);
        }
        return $p;
    }

    private static function pass(array $p, int $at, array $entry): array
    {
        $p['log'] = array_slice([...$p['log'], $entry], -8);
        $p['quiet'] = $entry['kind'] === 'word' ? 0 : $p['quiet'] + 1;
        $p = ['turn' => ($p['turn'] + 1) % count($p['order']), 'n' => $p['n'] + 1, 'at' => $at, 'hint' => null] + $p;
        if ($p['turn'] === 0) {
            $playing = count(array_filter($p['idle'], fn ($n) => $n < 3));
            $p['over'] = match (true) {
                $playing < 2, $p['quiet'] >= 2 * count($p['order']) => 'quiet',
                array_sum($p['limit']) > $p['stop'] - $at => 'time',
                default => null,
            };
        }
        return $p;
    }

    /**
     * Satu tindakan: plant (cells: [petak, indeks huruf][]), swap (tiles: indeks huruf; kosong = langkau) atau hint.
     * null jika ia sudah diterima sebelum ini atau bukan giliran anak ini. $p mesti sudah melalui advance().
     */
    public static function act(array $p, int $childId, array $d, int $now): ?array
    {
        if ($p['over'] || $p['n'] !== (int) ($d['n'] ?? -1) || $p['order'][$p['turn']] !== $childId) {
            return null;
        }
        $rack = $p['racks'][$childId];
        $lang = $p['lang'];
        $known = fn (string $w) => WordList::find($lang, $w) !== null;
        $p['idle'][$childId] = 0;
        if ($d['action'] === 'hint') {
            return $p['hint'] ? null : self::hint($p, $childId, $rack, $known);
        }
        if ($d['action'] === 'swap') {
            $tiles = array_unique($d['tiles'] ?? []);
            $keep = array_values(array_diff_key($rack, array_flip($tiles)));
            $p['racks'][$childId] = WordPlot::refill($lang, $keep);
            return self::pass($p, $now, ['id' => $childId, 'kind' => $tiles ? 'swap' : 'skip']);
        }
        $put = $from = [];
        foreach ($d['cells'] ?? [] as [$cell, $tile]) {
            if (!isset($rack[$tile]) || isset($from[$tile]) || isset($put[$cell])) {
                throw new RuntimeException('Susunan ini tidak sah.');
            }
            [$put[$cell], $from[$tile]] = [$rack[$tile], true];
        }
        ksort($put);
        $r = WordPlot::check($p, $lang, $put, $known);
        if (isset($r['error'])) {
            throw new RuntimeException($r['error'] === 'unknown' ? "“{$r['word']}” tiada dalam senarai kata. Cuba kata lain." : $r['error']);
        }
        $p = WordPlot::plant($p, $put, $r['word']);
        $p['racks'][$childId] = WordPlot::refill($lang, array_values(array_diff_key($rack, $from)));
        $p['points'][$childId] += $r['points'];
        return self::pass($p, $now, ['id' => $childId, 'kind' => 'word', 'word' => $r['word'], 'points' => $r['points'], 'cells' => $r['cells']]);
    }

    /** Petunjuk memberi petak dan huruf yang diperlukan, bukan susunannya. */
    private static function hint(array $p, int $childId, array $rack, callable $known): array
    {
        if ($p['hints'][$childId] < 1) {
            throw new RuntimeException('Petunjuk kamu sudah habis.');
        }
        $s = WordPlot::suggest($p, $p['lang'], $rack, WordList::common($p['lang'], $p['limit'][$childId] > self::TURN * 1000 ? 1500 : 3000), $known);
        if (!$s) {
            throw new RuntimeException('Tiada petunjuk untuk huruf ini. Cuba tukar huruf.');
        }
        $tiles = [];
        foreach ($s['put'] as $l) {
            $tiles[] = $i = array_search($l, $rack, true);
            unset($rack[$i]);
        }
        sort($tiles);
        $p['hints'][$childId]--;
        $p['hint'] = ['cells' => array_keys($s['put']), 'tiles' => $tiles, 'mean' => $p['lang'] === 'ms' ? null : self::gloss($p['lang'], $s['word'])];
        return $p;
    }

    /** Makna Melayu sahaja, supaya petunjuk bahasa Arab tidak mendedahkan katanya. */
    private static function gloss(string $lang, string $word): ?string
    {
        $m = WordList::meaning($lang, $word);
        return $m === null ? null : (explode(': ', $m)[1] ?? $m);
    }

    /** Untuk telefon. Huruf di tangan dan petunjuk hanya dihantar kepada peranti pemain itu. */
    public static function view(array $p, bool $playing, array $mine, int $now): array
    {
        $lang = $p['lang'];
        $who = $p['order'][$p['turn']];
        return ['lang' => $lang, 'grid' => $p['grid'], 'drops' => $p['drops'], 'fly' => $p['fly'], 'gold' => WordPlot::GOLD[$lang], 'n' => $p['n'], 'over' => $p['over'],
            'turn' => $who, 'order' => $p['order'], 'limit' => self::limit($p, $who), 'left' => $playing && !$p['over'] ? min(self::limit($p, $who), max(0, self::deadline($p) - $now)) : 0,
            'racks' => (object) ($playing ? array_intersect_key($p['racks'], array_flip($mine)) : []), 'hints' => (object) array_intersect_key($p['hints'], array_flip($mine)),
            'hint' => $playing && in_array($who, $mine, true) ? $p['hint'] : null,
            'log' => array_map(fn ($e) => $e + ($e['kind'] === 'word' ? ['spell' => WordList::find($lang, $e['word']) ?? $e['word'], 'mean' => WordList::meaning($lang, $e['word'])] : []), $p['log'])];
    }
}
