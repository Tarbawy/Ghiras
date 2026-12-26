<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Audit;
use App\Support\Sql as DB;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * Hadith Nabawi: ibu bapa meluluskan hadith → anak membaca, memahami, menghafal → hadith masuk koleksi anak dan diulang sekali-sekala.
 *
 * Prinsip:
 *  - Kesahihan: hadith bermula sebagai draf. Anak hanya melihat hadith yang diluluskan (approved_at) oleh ibu bapanya, pada setiap
 *    pertanyaan. Mengubah teks hadith yang diluluskan tanpa meluluskannya semula menjadikannya draf kembali.
 *  - Berperingkat: satu peringkat terbuka selepas peringkat sebelumnya disahkan. Tarikh yang terlepas tidak membawa hukuman.
 *  - Lejar: source 'activity', ref_key 'hadith:{peringkat}', hanya melalui review() dan reopen().
 *  - Rakaman mengikut tempoh simpanan yang sama seperti bacaan al-Quran (tetapan quran_audio_days).
 */
final class Hadiths
{
    /** Peringkat → [ikon, nama, mata lalai] */
    public const STAGES = [
        'read' => ['📖', 'Baca', 5],
        'understand' => ['💡', 'Faham', 10],
        'memorise' => ['🧠', 'Hafal', 20],
        'revise' => ['🔁', 'Ulang', 5],
    ];
    public const LEARN = ['read', 'understand', 'memorise'];

    /** Hari sebelum ulangan pertama, kedua, …; yang terakhir berulang. */
    public const REVISE_AFTER = [7, 30, 90, 180];

    public const STATES = [
        'assigned' => ['Belum dibuat', 'g-chip-gold'],
        'submitted' => ['⏳ Menunggu semakan', 'g-chip-gold'],
        'returned' => ['↩️ Cuba sekali lagi', 'g-chip-fire'],
        'done' => ['✅ Disahkan', 'g-chip-emerald'],
    ];

    /** Melebihi bilangan perkataan ini, borang mencadangkan petikan yang lebih pendek. */
    public const LONG_WORDS = 40;

    // ================== Koleksi keluarga ==================

    /** @return array<string,array> set permulaan (draf) */
    public static function starter(): array
    {
        return require resource_path('data/hadith/starter.php');
    }

    /** Salin hadith set permulaan yang belum ada ke koleksi keluarga, sebagai draf. Yang sudah ada tidak disentuh. */
    public static function ensureStarter(int $familyId): void
    {
        $have = array_column(DB::all('SELECT code FROM hadiths WHERE family_id = ? AND code IS NOT NULL', [$familyId]), 'code');
        foreach (array_diff_key(self::starter(), array_flip($have)) as $code => $h) {
            \Illuminate\Support\Facades\DB::table('hadiths')->insertOrIgnore([
                'family_id' => $familyId, 'code' => $code, 'title' => $h['title'], 'icon' => $h['icon'], 'matn' => $h['matn'], 'narrator' => $h['narrator'],
                'source' => $h['source'], 'number' => $h['number'], 'grade' => 'Sahih', 'source_url' => 'https://shamela.ws/book/' . $h['page'],
                'is_excerpt' => $h['excerpt'], 'translation' => $h['translation'], 'lesson' => $h['lesson'], 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** @return array{draft:array,approved:array,archived:array} */
    public static function library(int $familyId): array
    {
        $out = ['draft' => [], 'approved' => [], 'archived' => []];
        $rows = DB::all('SELECT h.*, (SELECT COUNT(*) FROM hadith_tasks t WHERE t.hadith_id = h.id) AS learners FROM hadiths h WHERE h.family_id = ? ORDER BY CHAR_LENGTH(h.matn), h.id', [$familyId]);
        foreach ($rows as $h) {
            $out[$h['archived_at'] ? 'archived' : ($h['approved_at'] ? 'approved' : 'draft')][] = $h;
        }
        return $out;
    }

    public static function hadith(int $familyId, int $id): ?array
    {
        return DB::one('SELECT h.*, u.name AS approver FROM hadiths h LEFT JOIN users u ON u.id = h.approved_by WHERE h.family_id = ? AND h.id = ?', [$familyId, $id]);
    }

    /** cth. "Umar bin al-Khattab · Sahih al-Bukhari, no. 1 · Sahih" */
    public static function reference(array $h): string
    {
        $src = trim((string) $h['source']) . ($h['number'] ? ', no. ' . $h['number'] : '');
        return implode(' · ', array_filter([$h['narrator'], ltrim($src, ', '), $h['grade']]));
    }

    /**
     * Simpan hadith. Kelulusan merujuk teks yang dihantar dalam borang ini, iaitu teks yang dilihat oleh ibu bapa.
     * @param array $d title, icon, matn, narrator, source, number, grade, source_url, is_excerpt, translation, lesson
     */
    public static function save(int $familyId, int $parentId, ?int $id, array $d, bool $approve): int
    {
        $row = [];
        foreach (['title', 'icon', 'matn', 'narrator', 'source', 'number', 'grade', 'source_url', 'translation', 'lesson'] as $k) {
            $row[$k] = trim((string) ($d[$k] ?? '')) ?: null;
        }
        $row['matn'] = preg_replace('/\s+/u', ' ', (string) $row['matn']);
        $row['is_excerpt'] = empty($d['is_excerpt']) ? 0 : 1;
        if (!preg_match('/\p{Arabic}/u', $row['matn'])) {
            throw new RuntimeException('Matan hadith mesti dalam tulisan Arab.');
        }
        if ($approve) {
            foreach (['narrator' => 'perawi', 'source' => 'sumber', 'grade' => 'darjat', 'translation' => 'terjemahan', 'lesson' => 'pengajaran'] as $k => $label) {
                if (!$row[$k]) {
                    throw new RuntimeException("Lengkapkan $label sebelum meluluskan hadith ini.");
                }
            }
        }
        $row += ['approved_by' => $approve ? $parentId : null, 'approved_at' => $approve ? now() : null];
        return DB::transaction(function () use ($familyId, $parentId, $id, $row, $approve) {
            if ($id) {
                DB::one('SELECT id FROM hadiths WHERE id = ? AND family_id = ? FOR UPDATE', [$id, $familyId]) ?? throw new RuntimeException('Hadith tidak dijumpai.');
                DB::update('hadiths', $row, 'id = :id', ['id' => $id]);
            } else {
                $id = DB::insert('hadiths', $row + ['family_id' => $familyId, 'created_by' => $parentId]);
            }
            Audit::log($approve ? 'hadith.approve' : 'hadith.draft', 'hadith', $id);
            return $id;
        });
    }

    /** Hadith dalam arkib tidak boleh diberi lagi, tetapi anak yang sedang mempelajarinya boleh meneruskan. */
    public static function archive(int $familyId, int $id, bool $on): void
    {
        DB::update('hadiths', ['archived_at' => $on ? now() : null], 'id = :id AND family_id = :fid', ['id' => $id, 'fid' => $familyId]);
    }

    /** Matan dibahagikan kepada perkataan untuk latihan hafazan. Menyambungnya dengan ruang memberi semula matan asal. @return string[] */
    public static function words(string $matn): array
    {
        return explode(' ', $matn);
    }

    // ================== Tugasan ==================

    private const SELECT = 'SELECT t.*, u.name AS child, u.avatar, h.title, h.icon, h.matn, h.narrator, h.source, h.number, h.grade, h.is_excerpt, h.translation, h.lesson, h.approved_at
        FROM hadith_tasks t JOIN hadiths h ON h.id = t.hadith_id JOIN users u ON u.id = t.child_id WHERE t.family_id = ?';

    /**
     * Tambah 'steps', 'current' (peringkat pertama yang belum disahkan), 'memorised' dan 'place' pada setiap tugasan.
     * place: sent | now | later | stopped | rest (semua disahkan tetapi tiada ulangan)
     */
    private static function withSteps(array $tasks): array
    {
        if (!$tasks) {
            return [];
        }
        $steps = [];
        $ids = array_column($tasks, 'id');
        foreach (DB::all('SELECT * FROM hadith_steps WHERE task_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY task_id, seq', $ids) as $s) {
            $steps[$s['task_id']][] = $s;
        }
        foreach ($tasks as &$t) {
            $t['steps'] = $steps[$t['id']] ?? [];
            $t['current'] = null;
            $t['memorised'] = null;
            foreach ($t['steps'] as $s) {
                if ($s['status'] !== 'done') {
                    $t['current'] ??= $s;
                } elseif ($s['stage'] === 'memorise') {
                    $t['memorised'] = $s['reviewed_at'];
                }
            }
            $c = $t['current'];
            $t['place'] = match (true) {
                ($c['status'] ?? null) === 'submitted' => 'sent',
                (bool) $t['stopped_at'] => 'stopped',
                !$c => 'rest',
                $c['status'] === 'assigned' && $c['due_on'] > today_str() => 'later',
                default => 'now',
            };
        }
        return $tasks;
    }

    /** Untuk anak ($childId diberi), hanya hadith yang diluluskan. */
    public static function find(int $familyId, int $id, ?int $childId = null): ?array
    {
        $t = DB::one(self::SELECT . ' AND t.id = ?' . ($childId ? ' AND t.child_id = ? AND h.approved_at IS NOT NULL' : ''), array_merge([$familyId, $id], $childId ? [$childId] : []));
        return $t ? self::withSteps([$t])[0] : null;
    }

    public static function step(int $familyId, int $stepId, ?int $childId = null): ?array
    {
        return DB::one('SELECT s.*, t.child_id, t.record_mode, h.title FROM hadith_steps s JOIN hadith_tasks t ON t.id = s.task_id JOIN hadiths h ON h.id = t.hadith_id
            WHERE s.family_id = ? AND s.id = ?' . ($childId ? ' AND t.child_id = ? AND h.approved_at IS NOT NULL' : ''), array_merge([$familyId, $stepId], $childId ? [$childId] : []));
    }

    /** @return array{sent:array,now:array,later:array,stopped:array,rest:array} untuk ibu bapa */
    public static function board(int $familyId): array
    {
        return self::group(DB::all(self::SELECT . ' ORDER BY u.name, t.id', [$familyId]));
    }

    private static function group(array $rows): array
    {
        $out = ['sent' => [], 'now' => [], 'later' => [], 'stopped' => [], 'rest' => []];
        foreach (self::withSteps($rows) as $t) {
            $out[$t['place']][] = $t;
        }
        foreach ($out as &$list) {
            usort($list, fn ($a, $b) => [$a['current']['due_on'] ?? '', $a['id']] <=> [$b['current']['due_on'] ?? '', $b['id']]);
        }
        return $out;
    }

    /** @return array{sent:array,now:array,later:array,memorised:array} 'later' tidak mengandungi ulangan; ia berada dalam koleksi. */
    public static function forChild(int $familyId, int $childId): array
    {
        $g = self::group(DB::all(self::SELECT . ' AND t.child_id = ? AND h.approved_at IS NOT NULL ORDER BY t.id', [$familyId, $childId]));
        $all = array_merge(...array_values($g));
        usort($all, fn ($a, $b) => strcmp((string) $b['memorised'], (string) $a['memorised']));
        return ['sent' => $g['sent'], 'now' => $g['now'], 'later' => array_values(array_filter($g['later'], fn ($t) => !$t['memorised'])),
            'memorised' => array_values(array_filter($all, fn ($t) => $t['memorised']))];
    }

    public static function waitingCount(int $familyId): int
    {
        return (int) DB::value("SELECT COUNT(*) FROM hadith_steps WHERE family_id = ? AND status = 'submitted'", [$familyId]);
    }

    /** @return array<int,array{learning:int,memorised:int}> bilangan bagi setiap anak */
    public static function counts(int $familyId): array
    {
        $out = [];
        foreach (DB::all("SELECT t.child_id, SUM(s.status = 'done') AS memorised, SUM(s.status <> 'done' AND t.stopped_at IS NULL) AS learning
            FROM hadith_tasks t JOIN hadith_steps s ON s.task_id = t.id AND s.stage = 'memorise' WHERE t.family_id = ? GROUP BY t.child_id", [$familyId]) as $r) {
            $out[(int) $r['child_id']] = ['learning' => (int) $r['learning'], 'memorised' => (int) $r['memorised']];
        }
        return $out;
    }

    // ================== Tindakan ibu bapa ==================

    /**
     * Beri hadith kepada anak. Anak yang sudah mempunyai hadith ini dilangkau.
     * @param array $d start_on, note, record_mode, points (peringkat => mata)
     * @return int bilangan anak yang menerimanya
     */
    public static function assign(int $familyId, int $parentId, int $hadithId, array $d, array $children): int
    {
        return DB::transaction(function () use ($familyId, $parentId, $hadithId, $d, $children) {
            // Kunci supaya kelulusan tidak boleh ditarik balik semasa hadith ini diberi
            $h = DB::one('SELECT * FROM hadiths WHERE id = ? AND family_id = ? FOR UPDATE', [$hadithId, $familyId]);
            if (!$h || $h['archived_at']) {
                throw new RuntimeException('Hadith tidak dijumpai.');
            }
            if (!$h['approved_at']) {
                throw new RuntimeException('Semak dan luluskan hadith ini dahulu sebelum memberikannya kepada anak.');
            }
            $n = 0;
            foreach (array_unique(array_map('intval', $children)) as $cid) {
                FamilyService::child($familyId, $cid) ?? throw new RuntimeException('Anak tidak dijumpai.');
                if (DB::value('SELECT id FROM hadith_tasks WHERE child_id = ? AND hadith_id = ?', [$cid, $hadithId])) {
                    continue;
                }
                $task = DB::insert('hadith_tasks', ['family_id' => $familyId, 'child_id' => $cid, 'hadith_id' => $hadithId, 'note' => $d['note'] ?? null,
                    'record_mode' => $d['record_mode'], 'revise_points' => (int) $d['points']['revise'], 'created_by' => $parentId]);
                foreach (self::LEARN as $i => $stage) {
                    DB::insert('hadith_steps', ['family_id' => $familyId, 'task_id' => $task, 'seq' => $i + 1, 'stage' => $stage, 'due_on' => $d['start_on'], 'points' => (int) $d['points'][$stage]]);
                }
                Audit::log('hadith.assign', 'hadith_task', $task, ['child' => $cid]);
                $n++;
            }
            if (!$n) {
                throw new RuntimeException($children ? 'Anak yang dipilih sudah mempunyai hadith ini.' : 'Sila pilih sekurang-kurangnya seorang anak.');
            }
            return $n;
        });
    }

    /** Kunci tugasan dahulu, supaya dua peringkat bagi hadith yang sama tidak berubah serentak. @return array{0:array,1:array} [peringkat, tugasan] */
    private static function lock(int $familyId, int $stepId): array
    {
        $tid = DB::value('SELECT task_id FROM hadith_steps WHERE id = ? AND family_id = ?', [$stepId, $familyId]) ?? throw new RuntimeException('Tugasan hadith tidak dijumpai.');
        DB::one('SELECT id FROM hadith_tasks WHERE id = ? FOR UPDATE', [$tid]);
        $t = self::find($familyId, (int) $tid);
        foreach ($t['steps'] as $s) {
            if ((int) $s['id'] === $stepId) {
                return [$s, $t];
            }
        }
        throw new RuntimeException('Tugasan hadith tidak dijumpai.');
    }

    /** Sahkan peringkat semasa (XP dan GP diberi, peringkat seterusnya dibuka) atau minta anak mencuba lagi. */
    public static function review(int $familyId, int $parentId, int $stepId, bool $approve, ?string $comment, bool $keep = false): array
    {
        $comment = trim((string) $comment) ?: null;
        return DB::transaction(function () use ($familyId, $parentId, $stepId, $approve, $comment, $keep) {
            [$s, $t] = self::lock($familyId, $stepId);
            if ((int) ($t['current']['id'] ?? 0) !== $stepId || (!$approve && $s['status'] !== 'submitted')) {
                throw new RuntimeException('Peringkat ini tidak menunggu semakan.');
            }
            if (!$t['approved_at']) {
                throw new RuntimeException('Hadith ini masih draf. Luluskannya dahulu.');
            }
            if (!$approve && !$comment) {
                throw new RuntimeException('Beritahu anak apa yang perlu dibaiki sebelum memintanya mencuba lagi.');
            }
            DB::update('hadith_steps', ['status' => $approve ? 'done' : 'returned', 'parent_comment' => $comment, 'keep_audio' => $keep && $s['audio_path'] ? 1 : 0,
                'reviewed_by' => $parentId, 'reviewed_at' => now()], 'id = :id', ['id' => $stepId]);
            if ($approve) {
                self::settle($s, $t, (int) $s['points'], $parentId);
                if ((int) $s['seq'] >= count(self::LEARN)) {
                    $k = min((int) $s['seq'] - count(self::LEARN), count(self::REVISE_AFTER) - 1);
                    DB::insert('hadith_steps', ['family_id' => $familyId, 'task_id' => $t['id'], 'seq' => (int) $s['seq'] + 1, 'stage' => 'revise',
                        'due_on' => date('Y-m-d', strtotime('+' . self::REVISE_AFTER[$k] . ' days')), 'points' => (int) $t['revise_points']]);
                }
            }
            Audit::log($approve ? 'hadith.confirm' : 'hadith.return', 'hadith_step', $stepId, ['child' => (int) $t['child_id']]);
            return $s + ['title' => $t['title'], 'child_id' => $t['child_id']];
        });
    }

    /** Peringkat yang disahkan paling akhir, jika pengesahannya masih boleh dibatalkan (anak belum memulakan peringkat berikutnya). */
    public static function undoable(array $task): ?array
    {
        $last = null;
        foreach ($task['steps'] as $s) {
            if ($s['status'] !== 'done') {
                return $s['status'] === 'assigned' ? $last : null;
            }
            $last = $s;
        }
        return $last;
    }

    /** Pengesahan tersilap: mata ditarik balik dan ulangan yang dijadualkan daripadanya dibuang. */
    public static function reopen(int $familyId, int $parentId, int $stepId): void
    {
        DB::transaction(function () use ($familyId, $parentId, $stepId) {
            [$s, $t] = self::lock($familyId, $stepId);
            if ((int) (self::undoable($t)['id'] ?? 0) !== $stepId) {
                throw new RuntimeException('Pengesahan ini tidak boleh dibatalkan kerana anak sudah memulakan peringkat berikutnya.');
            }
            DB::run("DELETE FROM hadith_steps WHERE task_id = ? AND seq > ? AND stage = 'revise' AND status = 'assigned'", [$t['id'], $s['seq']]);
            DB::update('hadith_steps', ['status' => $s['submitted_at'] ? 'submitted' : 'assigned', 'reviewed_by' => null, 'reviewed_at' => null], 'id = :id', ['id' => $stepId]);
            self::settle($s, $t, 0, $parentId);
            Audit::log('hadith.reopen', 'hadith_step', $stepId, ['child' => (int) $t['child_id']]);
        });
    }

    private static function settle(array $s, array $t, int $points, int $by): void
    {
        Tracker::settle((int) $t['family_id'], (int) $t['child_id'], "hadith:{$s['id']}", $points, $points, 'activity', 'Hadith (' . self::STAGES[$s['stage']][1] . '): ' . $t['title'], $by);
    }

    /** Hentikan latihan atau ulangan seorang anak, atau sambung semula. */
    public static function stop(int $familyId, int $taskId, bool $on): void
    {
        DB::update('hadith_tasks', ['stopped_at' => $on ? now() : null], 'id = :id AND family_id = :fid', ['id' => $taskId, 'fid' => $familyId]);
    }

    /** Padam tugasan yang belum ada peringkat disahkan, bersama rakamannya. */
    public static function delete(int $familyId, int $taskId): void
    {
        $paths = DB::transaction(function () use ($familyId, $taskId) {
            DB::one('SELECT id FROM hadith_tasks WHERE id = ? AND family_id = ? FOR UPDATE', [$taskId, $familyId]) ?? throw new RuntimeException('Tugasan hadith tidak dijumpai.');
            $t = self::find($familyId, $taskId);
            if (in_array('done', array_column($t['steps'], 'status'), true)) {
                throw new RuntimeException('Hadith ini sudah ada peringkat yang disahkan, jadi ia tidak boleh dipadam. Anda boleh menghentikannya.');
            }
            DB::run('DELETE FROM hadith_tasks WHERE id = ?', [$taskId]);
            Audit::log('hadith.delete', 'hadith_task', $taskId, ['child' => (int) $t['child_id']]);
            return array_column($t['steps'], 'audio_path');
        });
        array_map(Recordings::delete(...), $paths);
    }

    // ================== Rakaman ==================

    public static function keep(int $familyId, int $stepId, bool $keep): void
    {
        DB::update('hadith_steps', ['keep_audio' => $keep ? 1 : 0], 'id = :id AND family_id = :fid AND audio_path IS NOT NULL', ['id' => $stepId, 'fid' => $familyId]);
    }

    public static function deleteAudio(int $familyId, int $stepId): void
    {
        $path = DB::transaction(function () use ($familyId, $stepId) {
            [$s, $t] = self::lock($familyId, $stepId);
            self::clearAudio($stepId);
            Audit::log('hadith.audio_delete', 'hadith_step', $stepId, ['child' => (int) $t['child_id']]);
            return $s['audio_path'];
        });
        Recordings::delete($path);
    }

    private static function clearAudio(int $stepId): void
    {
        DB::update('hadith_steps', ['audio_path' => null, 'audio_mime' => null, 'audio_secs' => null, 'keep_audio' => 0], 'id = :id', ['id' => $stepId]);
    }

    /** Padam rakaman lama yang telah disemak (lihat QuranTasks::purge). */
    public static function purge(int $familyId): int
    {
        $days = Settings::int($familyId, 'quran_audio_days');
        if ($days < 1) {
            return 0;
        }
        $old = DB::all("SELECT id, audio_path FROM hadith_steps WHERE family_id = ? AND audio_path IS NOT NULL AND keep_audio = 0
            AND status IN ('done','returned') AND reviewed_at < ?", [$familyId, date('Y-m-d H:i:s', strtotime("-$days days"))]);
        foreach ($old as $s) {
            self::clearAudio((int) $s['id']);
            Recordings::delete($s['audio_path']);
        }
        return count($old);
    }

    // ================== Tindakan anak ==================

    /** Anak menghantar peringkat semasa, atau menggantikan hantaran yang belum disemak. */
    public static function submit(int $familyId, int $childId, int $stepId, ?UploadedFile $audio, ?int $secs, ?string $answer): void
    {
        $s = self::step($familyId, $stepId, $childId) ?? throw new RuntimeException('Tugasan hadith tidak dijumpai.');
        $write = $s['stage'] === 'understand';
        $answer = trim((string) $answer) ?: null;
        $new = $audio && !$write && $s['record_mode'] !== 'off' ? Recordings::store($audio, $familyId) : null;
        try {
            $old = DB::transaction(function () use ($familyId, $stepId, $new, $secs, $answer, $write) {
                [$s, $t] = self::lock($familyId, $stepId);
                if ($s['status'] === 'done') {
                    throw new RuntimeException('Peringkat ini telah disahkan. Alhamdulillah!');
                }
                if (!$t['approved_at'] || $t['stopped_at'] || (int) $t['current']['id'] !== $stepId) {
                    throw new RuntimeException('Peringkat ini belum dibuka. Siapkan peringkat sebelumnya dahulu.');
                }
                if ($t['place'] === 'later') {
                    throw new RuntimeException('Hadith ini untuk ' . tarikh($s['due_on']) . '. Jumpa nanti!');
                }
                if ($write && !$answer) {
                    throw new RuntimeException('Tulis satu cara kamu akan mengamalkan hadith ini.');
                }
                if (!$write && !$new && $t['record_mode'] === 'required' && !($s['status'] === 'submitted' && $s['audio_path'])) {
                    throw new RuntimeException('Rakam suara kamu dahulu, kemudian hantar.');
                }
                $data = ['status' => 'submitted', 'submitted_at' => now()] + ($write ? ['answer' => $answer] : []);
                if ($new) {
                    $data += ['audio_path' => $new['path'], 'audio_mime' => $new['mime'], 'keep_audio' => 0,
                        'audio_secs' => $secs ? max(1, min(Recordings::MAX_SECONDS, $secs)) : null];
                }
                DB::update('hadith_steps', $data, 'id = :id', ['id' => $stepId]);
                return $new ? $s['audio_path'] : null;
            });
        } catch (\Throwable $e) {
            Recordings::delete($new['path'] ?? null);
            throw $e;
        }
        Recordings::delete($old);
        self::purge($familyId);
    }
}
