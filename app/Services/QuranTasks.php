<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Audit;
use App\Support\Sql as DB;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * Tugasan bacaan al-Quran: ibu bapa memilih petikan → anak membaca dan merakam → ibu bapa mendengar, mengulas dan mengesahkan.
 *
 * Prinsip:
 *  - Satu sesi tidak terlalu panjang: had setiap anak diukur mengikut panjang teks (QuranText::size).
 *  - Bacaan dinilai oleh ibu bapa, bukan aplikasi. Tarikh yang terlepas tidak membawa hukuman.
 *  - Lejar: source 'activity', ref_key 'quran:{tugasan}', hanya melalui review() dan reopen().
 *  - Rakaman ialah data peribadi anak: dipadam secara automatik selepas disemak (tetapan quran_audio_days), kecuali ibu bapa menyimpannya.
 */
final class QuranTasks
{
    public const OPEN = ['assigned', 'submitted', 'returned'];
    public const RECORD_MODES = ['required' => 'Wajib', 'optional' => 'Pilihan', 'off' => 'Tanpa rakaman'];
    public const AUDIO_DAYS = [7 => '7 hari', 30 => '30 hari', 90 => '90 hari', 0 => 'Jangan padam'];
    public const MAX_SESSIONS = 30;

    /** Keadaan → [label, kelas cip] */
    public const STATES = [
        'assigned' => ['📖 Belum dibaca', 'g-chip-gold'],
        'submitted' => ['⏳ Menunggu semakan', 'g-chip-gold'],
        'returned' => ['↩️ Baca sekali lagi', 'g-chip-fire'],
        'done' => ['✅ Disahkan', 'g-chip-emerald'],
    ];

    private const SELECT = 'SELECT t.*, u.name AS child, u.avatar FROM quran_tasks t JOIN users u ON u.id = t.child_id WHERE t.family_id = ?';

    private static function decorate(array $t): array
    {
        return $t + ['ref' => QuranText::ref((int) $t['surah'], (int) $t['from_ayah'], (int) $t['to_ayah'])];
    }

    // ================== Bacaan ==================

    public static function find(int $familyId, int $id, ?int $childId = null): ?array
    {
        $t = DB::one(self::SELECT . ' AND t.id = ?' . ($childId ? ' AND t.child_id = ?' : ''), array_merge([$familyId, $id], $childId ? [$childId] : []));
        return $t ? self::decorate($t) : null;
    }

    /** @return array{submitted:array,open:array,done:array} untuk ibu bapa */
    public static function board(int $familyId): array
    {
        $q = fn (string $w) => array_map(self::decorate(...), DB::all(self::SELECT . " AND $w", [$familyId]));
        return [
            'submitted' => $q("t.status = 'submitted' ORDER BY t.submitted_at, t.id"),
            'open' => $q("t.status IN ('assigned','returned') ORDER BY t.read_on, u.name, t.id"),
            'done' => $q("t.status = 'done' ORDER BY t.reviewed_at DESC, t.id DESC LIMIT 30"),
        ];
    }

    /** @return array{today:array,sent:array,later:array,done:array} untuk anak; 'today' termasuk bacaan yang belum sempat dibuat */
    public static function forChild(int $familyId, int $childId): array
    {
        $out = ['today' => [], 'sent' => [], 'later' => [], 'done' => []];
        $rows = array_merge(
            DB::all(self::SELECT . " AND t.child_id = ? AND t.status <> 'done' ORDER BY t.read_on, t.id", [$familyId, $childId]),
            DB::all(self::SELECT . " AND t.child_id = ? AND t.status = 'done' ORDER BY t.reviewed_at DESC, t.id DESC LIMIT 30", [$familyId, $childId])
        );
        foreach ($rows as $t) {
            $k = match (true) {
                $t['status'] === 'done' => 'done',
                $t['status'] === 'submitted' => 'sent',
                $t['status'] === 'assigned' && $t['read_on'] > today_str() => 'later',
                default => 'today',
            };
            $out[$k][] = self::decorate($t);
        }
        return $out;
    }

    public static function waitingCount(int $familyId): int
    {
        return (int) DB::value("SELECT COUNT(*) FROM quran_tasks WHERE family_id = ? AND status = 'submitted'", [$familyId]);
    }

    /** Petikan terakhir setiap anak, untuk cadangan "sambung bacaan". @return array<int,array{surah:int,from:int}> */
    public static function continueFrom(int $familyId): array
    {
        $out = [];
        foreach (DB::all('SELECT child_id, surah, to_ayah FROM quran_tasks WHERE id IN (SELECT MAX(id) FROM quran_tasks WHERE family_id = ? GROUP BY child_id)', [$familyId]) as $r) {
            if ((int) $r['to_ayah'] < \App\Support\Surah::ayat((int) $r['surah'])) {
                $out[(int) $r['child_id']] = ['surah' => (int) $r['surah'], 'from' => (int) $r['to_ayah'] + 1];
            }
        }
        return $out;
    }

    // ================== Tindakan ibu bapa ==================

    /** Sesi bagi seorang anak: satu petikan penuh, atau dibahagikan mengikut hadnya. */
    public static function sessions(array $child, int $surah, int $from, int $to, bool $split): array
    {
        return $split && QuranText::size($surah, $from, $to) > (int) $child['quran_limit']
            ? QuranText::split($surah, $from, $to, (int) $child['quran_limit']) : [[$from, $to]];
    }

    /**
     * Beri tugasan. Jika dibahagikan, setiap sesi diberi pada hari yang berturut-turut mulai read_on.
     * @param array $d surah, from_ayah, to_ayah, read_on, note, record_mode, points, split
     * @return int bilangan sesi yang dicipta
     */
    public static function assign(int $familyId, int $parentId, array $d, array $children): int
    {
        [$s, $from, $to] = [(int) $d['surah'], (int) $d['from_ayah'], (int) $d['to_ayah']];
        QuranText::passage($s, $from, $to); // semak julat ayat
        $rows = [];
        foreach (array_unique(array_map('intval', $children)) as $cid) {
            $child = FamilyService::child($familyId, $cid) ?? throw new RuntimeException('Anak tidak dijumpai.');
            $sessions = self::sessions($child, $s, $from, $to, (bool) $d['split']);
            if (count($sessions) > self::MAX_SESSIONS) {
                throw new RuntimeException("Petikan ini terlalu panjang untuk {$child['name']}: " . count($sessions) . ' sesi. Pilih petikan yang lebih pendek.');
            }
            foreach ($sessions as $i => [$a, $b]) {
                $rows[] = ['family_id' => $familyId, 'child_id' => $cid, 'surah' => $s, 'from_ayah' => $a, 'to_ayah' => $b,
                    'read_on' => date('Y-m-d', strtotime($d['read_on'] . " +$i days")), 'note' => $d['note'] ?? null,
                    'record_mode' => $d['record_mode'], 'points' => (int) $d['points'], 'created_by' => $parentId];
            }
        }
        if (!$rows) {
            throw new RuntimeException('Sila pilih sekurang-kurangnya seorang anak.');
        }
        DB::transaction(function () use ($rows) {
            foreach ($rows as $r) {
                $id = DB::insert('quran_tasks', $r);
                Audit::log('quran.assign', 'quran_task', $id, ['child' => $r['child_id']]);
            }
        });
        return count($rows);
    }

    private static function lock(int $familyId, int $id, ?int $childId = null): array
    {
        $t = DB::one('SELECT * FROM quran_tasks WHERE id = ? AND family_id = ? FOR UPDATE', [$id, $familyId]);
        if (!$t || ($childId && (int) $t['child_id'] !== $childId)) {
            throw new RuntimeException('Tugasan bacaan tidak dijumpai.');
        }
        return self::decorate($t);
    }

    /** Sahkan (XP dan GP diberi) atau minta anak membaca semula. Boleh disahkan terus jika anak membaca di hadapan ibu bapa. */
    public static function review(int $familyId, int $parentId, int $id, bool $approve, ?string $comment, bool $keep = false): array
    {
        $comment = trim((string) $comment) ?: null;
        return DB::transaction(function () use ($familyId, $parentId, $id, $approve, $comment, $keep) {
            $t = self::lock($familyId, $id);
            if (!in_array($t['status'], $approve ? self::OPEN : ['submitted'], true)) {
                throw new RuntimeException('Bacaan ini tidak menunggu semakan.');
            }
            if (!$approve && !$comment) {
                throw new RuntimeException('Beritahu anak bahagian mana yang perlu dibaiki sebelum memintanya membaca semula.');
            }
            DB::update('quran_tasks', ['status' => $approve ? 'done' : 'returned', 'parent_comment' => $comment, 'keep_audio' => $keep && $t['audio_path'] ? 1 : 0,
                'reviewed_by' => $parentId, 'reviewed_at' => now()], 'id = :id', ['id' => $id]);
            if ($approve) {
                self::settle($t, (int) $t['points'], $parentId);
            }
            Audit::log($approve ? 'quran.approve' : 'quran.return', 'quran_task', $id, ['child' => (int) $t['child_id']]);
            return $t;
        });
    }

    /** Pengesahan tersilap: mata ditarik balik dan bacaan kembali menunggu semakan (atau belum dibaca, jika anak belum pernah menghantar). */
    public static function reopen(int $familyId, int $parentId, int $id): void
    {
        DB::transaction(function () use ($familyId, $parentId, $id) {
            $t = self::lock($familyId, $id);
            if ($t['status'] !== 'done') {
                throw new RuntimeException('Bacaan ini belum disahkan.');
            }
            DB::update('quran_tasks', ['status' => $t['submitted_at'] ? 'submitted' : 'assigned', 'reviewed_by' => null, 'reviewed_at' => null], 'id = :id', ['id' => $id]);
            self::settle($t, 0, $parentId);
            Audit::log('quran.reopen', 'quran_task', $id, ['child' => (int) $t['child_id']]);
        });
    }

    private static function settle(array $t, int $points, int $by): void
    {
        Tracker::settle((int) $t['family_id'], (int) $t['child_id'], "quran:{$t['id']}", $points, $points, 'activity', 'Bacaan al-Quran: ' . $t['ref'], $by);
    }

    /** Padam tugasan yang belum disahkan, bersama rakamannya. */
    public static function delete(int $familyId, int $id): void
    {
        $path = DB::transaction(function () use ($familyId, $id) {
            $t = self::lock($familyId, $id);
            if ($t['status'] === 'done') {
                throw new RuntimeException('Bacaan yang telah disahkan tidak boleh dipadam. Batalkan pengesahannya dahulu.');
            }
            DB::run('DELETE FROM quran_tasks WHERE id = ?', [$id]);
            Audit::log('quran.delete', 'quran_task', $id, ['child' => (int) $t['child_id']]);
            return $t['audio_path'];
        });
        Recordings::delete($path);
    }

    // ================== Rakaman ==================

    /** Simpan rakaman sebagai kenangan, atau benarkan ia dipadam secara automatik semula. */
    public static function keep(int $familyId, int $id, bool $keep): void
    {
        DB::update('quran_tasks', ['keep_audio' => $keep ? 1 : 0], 'id = :id AND family_id = :fid AND audio_path IS NOT NULL', ['id' => $id, 'fid' => $familyId]);
    }

    public static function deleteAudio(int $familyId, int $id): void
    {
        $path = DB::transaction(function () use ($familyId, $id) {
            $t = self::lock($familyId, $id);
            self::clearAudio($id);
            Audit::log('quran.audio_delete', 'quran_task', $id, ['child' => (int) $t['child_id']]);
            return $t['audio_path'];
        });
        Recordings::delete($path);
    }

    private static function clearAudio(int $id): void
    {
        DB::update('quran_tasks', ['audio_path' => null, 'audio_mime' => null, 'audio_secs' => null, 'keep_audio' => 0], 'id = :id', ['id' => $id]);
    }

    /**
     * Padam rakaman lama yang telah disemak. Pelayan tidak memerlukan cron: ia dipanggil apabila ibu bapa membuka aplikasi
     * dan apabila anak menghantar bacaan. Rakaman yang belum disemak tidak dipadam.
     */
    public static function purge(int $familyId): int
    {
        $days = Settings::int($familyId, 'quran_audio_days');
        if ($days < 1) {
            return 0;
        }
        $old = DB::all("SELECT id, audio_path FROM quran_tasks WHERE family_id = ? AND audio_path IS NOT NULL AND keep_audio = 0
            AND status IN ('done','returned') AND reviewed_at < ?", [$familyId, date('Y-m-d H:i:s', strtotime("-$days days"))]);
        foreach ($old as $t) {
            self::clearAudio((int) $t['id']);
            Recordings::delete($t['audio_path']);
        }
        return count($old);
    }

    // ================== Tindakan anak ==================

    /** Anak menghantar bacaan, atau menggantikan rakaman yang belum disemak. */
    public static function submit(int $familyId, int $childId, int $id, ?UploadedFile $audio, ?int $secs): void
    {
        $t = self::find($familyId, $id, $childId) ?? throw new RuntimeException('Tugasan bacaan tidak dijumpai.');
        $new = $audio && $t['record_mode'] !== 'off' ? Recordings::store($audio, $familyId) : null;
        try {
            $old = DB::transaction(function () use ($familyId, $childId, $id, $new, $secs) {
                $t = self::lock($familyId, $id, $childId);
                if ($t['status'] === 'done') {
                    throw new RuntimeException('Bacaan ini telah disahkan. Alhamdulillah!');
                }
                if ($t['read_on'] > today_str()) {
                    throw new RuntimeException('Bacaan ini untuk ' . tarikh($t['read_on']) . '. Jumpa nanti!');
                }
                if (!$new && $t['record_mode'] === 'required' && !($t['status'] === 'submitted' && $t['audio_path'])) {
                    throw new RuntimeException('Rakam bacaan kamu dahulu, kemudian hantar.');
                }
                $data = ['status' => 'submitted', 'submitted_at' => now()];
                if ($new) {
                    $data += ['audio_path' => $new['path'], 'audio_mime' => $new['mime'], 'keep_audio' => 0,
                        'audio_secs' => $secs ? max(1, min(Recordings::MAX_SECONDS, $secs)) : null];
                }
                DB::update('quran_tasks', $data, 'id = :id', ['id' => $id]);
                return $new ? $t['audio_path'] : null;
            });
        } catch (\Throwable $e) {
            Recordings::delete($new['path'] ?? null);
            throw $e;
        }
        Recordings::delete($old);
        self::purge($familyId);
    }
}
