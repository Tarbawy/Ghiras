<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Sql as DB;
use RuntimeException;

/**
 * Muhasabah harian anak: syukur, perkara untuk diperbaiki dan azam. Tiada mata diberikan, supaya anak jujur.
 *
 * Anak memilih sama ada setiap catatan dikongsi atau disimpan untuk diri sendiri. Catatan sendiri tidak boleh
 * dipaparkan kepada ibu bapa, termasuk dalam mod lihat paparan anak: gunakan masked() atau shared().
 */
final class Muhasabah
{
    /** medan => [ikon, soalan, contoh] */
    public const QUESTIONS = [
        'grateful' => ['🤲', 'Apakah kebaikan yang paling kamu syukuri hari ini?', 'cth. Adik berkongsi makanan dengan saya'],
        'improve' => ['🌱', 'Apakah perkara yang ingin kamu perbaiki?', 'cth. Saya lambat solat Asar kerana bermain'],
        'resolve' => ['🎯', 'Apakah azam kamu untuk esok?', 'cth. Berhenti bermain apabila azan'],
    ];

    /** Adakah azam sebelum ini tercapai? kod => [ikon, label, kata-kata] */
    public const KEPT = [
        'ya' => ['🌟', 'Ya, berjaya', 'Alhamdulillah! Teruskan walaupun sedikit.'],
        'sedikit' => ['🌤️', 'Sedikit', 'Setiap langkah kecil tetap satu usaha.'],
        'belum' => ['🌱', 'Belum lagi', 'Tidak mengapa. Esok ialah peluang baharu.'],
    ];

    /** Muhasabah malam dipaparkan di halaman utama anak mulai jam ini. */
    public const EVENING = 18;

    public static function on(int $childId, string $date): ?array
    {
        return DB::one('SELECT r.*, u.name AS replier FROM reflections r LEFT JOIN users u ON u.id = r.replied_by
             WHERE r.child_id = ? AND r.reflect_date = ?', [$childId, $date]);
    }

    /** Azam terakhir dalam seminggu sebelum tarikh ini, untuk ditanya semula kepada anak. */
    public static function lastResolve(int $childId, string $date): ?array
    {
        return DB::one('SELECT * FROM reflections WHERE child_id = ? AND reflect_date < ? AND reflect_date >= ? AND resolve IS NOT NULL
             ORDER BY reflect_date DESC LIMIT 1', [$childId, $date, date('Y-m-d', strtotime("$date -7 days"))]);
    }

    /** Semua catatan anak, terkini dahulu. Untuk anak itu sendiri sahaja. */
    public static function recent(int $childId, int $limit = 30): array
    {
        return DB::all('SELECT r.*, u.name AS replier FROM reflections r LEFT JOIN users u ON u.id = r.replied_by
             WHERE r.child_id = ? ORDER BY r.reflect_date DESC LIMIT ' . $limit, [$childId]);
    }

    /** Catatan yang dikongsi dengan ibu bapa. */
    public static function shared(int $familyId, int $childId, int $limit = 60): array
    {
        return DB::all('SELECT r.*, u.name AS replier FROM reflections r LEFT JOIN users u ON u.id = r.replied_by
             WHERE r.family_id = ? AND r.child_id = ? AND r.is_shared = 1 ORDER BY r.reflect_date DESC LIMIT ' . $limit, [$familyId, $childId]);
    }

    /** Buang kandungan catatan sendiri sebelum sesuatu paparan dilihat oleh ibu bapa. */
    public static function masked(?array $r): ?array
    {
        if ($r === null || $r['is_shared']) {
            return $r;
        }
        return ['grateful' => null, 'improve' => null, 'resolve' => null, 'kept' => null, 'parent_reply' => null, 'masked' => true] + $r;
    }

    public static function count(int $childId, string $from, string $to): int
    {
        return (int) DB::value('SELECT COUNT(*) FROM reflections WHERE child_id = ? AND reflect_date BETWEEN ? AND ?', [$childId, $from, $to]);
    }

    public static function save(int $familyId, int $childId, string $date, array $d, bool $shared): void
    {
        $data = ['is_shared' => $shared ? 1 : 0, 'kept' => isset(self::KEPT[$d['kept'] ?? '']) ? $d['kept'] : null];
        $any = false;
        foreach (array_keys(self::QUESTIONS) as $k) {
            $data[$k] = trim((string) ($d[$k] ?? '')) ?: null;
            $any = $any || $data[$k] !== null;
        }
        if (!$any) {
            throw new RuntimeException('Jawab sekurang-kurangnya satu soalan. Satu ayat pendek pun sudah cukup.');
        }
        $cur = DB::value('SELECT id FROM reflections WHERE child_id = ? AND reflect_date = ?', [$childId, $date]);
        if ($cur) {
            DB::update('reflections', $data, 'id = :id', ['id' => $cur]);
        } else {
            DB::insert('reflections', $data + ['family_id' => $familyId, 'child_id' => $childId, 'reflect_date' => $date]);
        }
    }

    public static function reply(int $familyId, int $parentId, int $childId, int $id, string $reply): bool
    {
        if (!DB::value('SELECT id FROM reflections WHERE id = ? AND child_id = ? AND family_id = ? AND is_shared = 1', [$id, $childId, $familyId])) {
            return false;
        }
        DB::update('reflections', ['parent_reply' => $reply, 'replied_by' => $parentId, 'replied_at' => now()], 'id = :id', ['id' => $id]);
        return true;
    }

    /** Anak yang berkongsi muhasabah dalam 3 hari terakhir dan belum dibalas. */
    public static function waiting(int $familyId): array
    {
        return DB::all('SELECT r.child_id, u.name, u.avatar, COUNT(*) AS n FROM reflections r JOIN users u ON u.id = r.child_id
             WHERE r.family_id = ? AND r.is_shared = 1 AND r.parent_reply IS NULL AND r.reflect_date >= ? AND u.is_active = 1
             GROUP BY r.child_id, u.name, u.avatar ORDER BY u.id', [$familyId, date('Y-m-d', strtotime('-2 days'))]);
    }

    /**
     * Kad di halaman utama anak: 'reply' (balasan baharu ibu bapa), 'write' (waktu malam dan belum ditulis) atau null.
     * Kandungan catatan tidak dipaparkan di sini kerana skrin mungkin dilihat adik-beradik.
     */
    public static function notice(int $familyId, int $childId): ?string
    {
        $new = DB::value('SELECT 1 FROM reflections WHERE child_id = ? AND is_shared = 1 AND replied_at >= ? LIMIT 1', [$childId, now()->subDays(2)]);
        if ($new) {
            return 'reply';
        }
        return Settings::int($familyId, 'muhasabah_reminder') && now()->hour >= self::EVENING && !self::on($childId, today_str()) && !Boarding::current($childId) ? 'write' : null;
    }
}
