<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Audit;
use App\Support\Sql as DB;
use RuntimeException;

/**
 * Soalan kuiz milik keluarga: tambah, sunting, tutup, buang dan import. QuizBank memilihnya semasa permainan.
 * Permainan yang sedang berjalan menyimpan salinan soalannya, jadi soalan boleh diubah atau dibuang pada bila-bila masa.
 *
 * Soalan: ['topic', 'level', 'question', 'answer', 'others' => string[]]
 */
final class QuizQuestions
{
    public const LEVELS = [0 => 'Semua umur', 1 => 'Hingga 9 tahun', 2 => '10 hingga 12 tahun', 3 => '13 tahun ke atas'];
    public const MAX_QUESTION = 200;
    public const MAX_OPTION = 80;
    /** Pilihan yang salah, paling banyak (pilihan E ialah yang kelima bersama jawapan betul). */
    public const MAX_OTHERS = 4;
    /** Had setiap keluarga; borang senarai menghantar satu medan bagi setiap soalan (max_input_vars PHP ialah 1000). */
    public const MAX_FAMILY = 800;

    /** @return array<string,string> kod => nama topik yang boleh menerima soalan */
    public static function topics(): array
    {
        return array_diff_key(array_map(fn ($t) => $t[1], QuizBank::TOPICS), ['campur' => 1]);
    }

    private static function row(array $r): array
    {
        return ['id' => (int) $r['id'], 'level' => (int) $r['level'], 'is_active' => (bool) $r['is_active'], 'others' => json_decode($r['others'], true)] + $r;
    }

    public static function all(int $familyId): array
    {
        return array_map(self::row(...), DB::all('SELECT * FROM quiz_questions WHERE family_id = ? ORDER BY topic, level, id', [$familyId]));
    }

    public static function active(int $familyId): array
    {
        return array_map(self::row(...), DB::all('SELECT * FROM quiz_questions WHERE family_id = ? AND is_active = 1', [$familyId]));
    }

    public static function count(int $familyId): int
    {
        return (int) DB::value('SELECT COUNT(*) FROM quiz_questions WHERE family_id = ?', [$familyId]);
    }

    public static function find(int $familyId, int $id): ?array
    {
        $r = DB::one('SELECT * FROM quiz_questions WHERE id = ? AND family_id = ?', [$id, $familyId]);
        return $r ? self::row($r) : null;
    }

    /** Kemaskan teks dan semak satu soalan. @return array{0:array,1:?string} soalan, dan sebab ia tidak boleh digunakan */
    public static function check(array $q): array
    {
        $clean = fn ($s) => trim((string) preg_replace('/[\s\p{Cc}]+/u', ' ', is_scalar($s) ? (string) $s : ''));
        $q = [
            'topic' => (string) ($q['topic'] ?? ''), 'level' => (int) ($q['level'] ?? 0), 'question' => $clean($q['question'] ?? ''), 'answer' => $clean($q['answer'] ?? ''),
            'others' => array_values(array_filter(array_map($clean, (array) ($q['others'] ?? [])), fn ($o) => $o !== '')),
        ];
        $all = array_map(mb_strtolower(...), [$q['answer'], ...$q['others']]);
        return [$q, match (true) {
            !isset(self::topics()[$q['topic']]) => 'Topik tidak sah.',
            !isset(self::LEVELS[$q['level']]) => 'Peringkat umur tidak sah.',
            $q['question'] === '' => 'Teks soalan kosong.',
            mb_strlen($q['question']) > self::MAX_QUESTION => 'Soalan terlalu panjang (paling banyak ' . self::MAX_QUESTION . ' aksara).',
            $q['answer'] === '' => 'Jawapan betul tiada.',
            !$q['others'] => 'Perlu sekurang-kurangnya dua pilihan jawapan.',
            count($q['others']) > self::MAX_OTHERS => 'Terlalu banyak pilihan (paling banyak ' . (self::MAX_OTHERS + 1) . ').',
            max(array_map(mb_strlen(...), [$q['answer'], ...$q['others']])) > self::MAX_OPTION => 'Ada pilihan yang terlalu panjang (paling banyak ' . self::MAX_OPTION . ' aksara).',
            count(array_unique($all)) < count($all) => 'Ada dua pilihan yang sama.',
            default => null,
        }];
    }

    /** Pilihan diacak semasa permainan, jadi "Semua di atas" atau "A dan B" tidak lagi bermakna. */
    public static function dependsOnOrder(array $q): bool
    {
        return (bool) preg_grep('/\b(di atas|of the above|(jawapan |pilihan )?[a-e] (dan|&|and) [a-e])$/iu', [$q['answer'], ...$q['others']]);
    }

    /** Kunci perbandingan soalan: huruf besar kecil, tanda baca dan ruang diabaikan. */
    public static function same(string $question): string
    {
        return (string) preg_replace('/[^\p{L}\p{M}\p{N}+\-−×÷*\/=<>%]+/u', '', mb_strtolower($question));
    }

    /** @return array<string,true> kunci semua soalan yang sudah ada, termasuk soalan sirah asal yang dibuka */
    public static function existing(int $familyId): array
    {
        $sirah = array_diff_key(QuizBank::sirah(), array_flip(QuizBank::closedSirah($familyId)));
        return array_fill_keys(array_map(self::same(...), [...array_column(self::all($familyId), 'question'), ...array_values(array_map(fn ($s) => $s[1], $sirah))]), true);
    }

    /**
     * @param ?int $id null = soalan baharu
     * @param ?string $replaces kod soalan sirah asal yang digantikan; yang asal ditutup
     */
    public static function save(int $familyId, int $userId, ?int $id, array $q, bool $active, ?string $replaces = null): void
    {
        [$q, $error] = self::check($q);
        if ($error) {
            throw new RuntimeException($error);
        }
        DB::transaction(function () use ($familyId, $userId, $id, $q, $active, $replaces) {
            if ($id) {
                DB::update('quiz_questions', self::data($q) + ['is_active' => $active ? 1 : 0], 'id = :id AND family_id = :fid', ['id' => $id, 'fid' => $familyId]);
            } else {
                self::insert($familyId, $userId, [$q], $active);
                if ($replaces !== null) {
                    Settings::set($familyId, 'quiz_sirah_off', implode(',', array_unique([...QuizBank::closedSirah($familyId), $replaces])));
                }
            }
        });
        Audit::log($id ? 'quiz.update' : 'quiz.create', 'quiz_question', $id);
    }

    private static function data(array $q): array
    {
        return ['others' => json_encode($q['others'], JSON_UNESCAPED_UNICODE)] + $q;
    }

    private static function insert(int $familyId, int $userId, array $questions, bool $active = true): void
    {
        DB::one('SELECT id FROM families WHERE id = ? FOR UPDATE', [$familyId]);
        if (self::count($familyId) + count($questions) > self::MAX_FAMILY) {
            throw new RuntimeException('Bank soalan keluarga boleh menyimpan paling banyak ' . self::MAX_FAMILY . ' soalan. Buang soalan lama dahulu.');
        }
        foreach ($questions as $q) {
            DB::insert('quiz_questions', self::data($q) + ['family_id' => $familyId, 'is_active' => $active ? 1 : 0, 'created_by' => $userId]);
        }
    }

    /** Simpan soalan yang dipilih selepas pratonton. Soalan yang tidak sah atau sudah ada dilangkau. @return int bilangan disimpan */
    public static function import(int $familyId, int $userId, array $questions): int
    {
        $n = DB::transaction(function () use ($familyId, $userId, $questions) {
            $seen = self::existing($familyId);
            $ok = [];
            foreach ($questions as $q) {
                [$q, $error] = self::check(is_array($q) ? $q : []);
                if (!$error && !isset($seen[$k = self::same($q['question'])])) {
                    $seen[$k] = true;
                    $ok[] = $q;
                }
            }
            self::insert($familyId, $userId, $ok);
            return count($ok);
        });
        Audit::log('quiz.import', null, null, ['count' => $n]);
        return $n;
    }

    /** @param string $do open | close | delete */
    public static function bulk(int $familyId, array $ids, string $do): int
    {
        if (!$ids) {
            return 0;
        }
        $in = implode(',', array_map(intval(...), $ids));
        $n = $do === 'delete' ? DB::run("DELETE FROM quiz_questions WHERE family_id = ? AND id IN ($in)", [$familyId])
            : DB::run("UPDATE quiz_questions SET is_active = ?, updated_at = ? WHERE family_id = ? AND id IN ($in)", [$do === 'open' ? 1 : 0, now(), $familyId]);
        Audit::log("quiz.$do", null, null, ['count' => $n]);
        return $n;
    }
}
