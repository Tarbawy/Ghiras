<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Sql as DB;
use RuntimeException;

/** Pesanan ibu bapa: penghargaan, semangat, nasihat dan doa. Anak membalas dengan satu sentuhan. */
final class Messages
{
    /** kod => [ikon, label, ayat permulaan]. {nama} diganti dengan nama setiap anak semasa dihantar. */
    public const KINDS = [
        'hargai' => ['💚', 'Penghargaan', [
            'Alhamdulillah, {nama} semakin istiqamah. Kami nampak usaha kamu.',
            'Terima kasih {nama} kerana membantu hari ini. Kamu meringankan kerja di rumah.',
            'Kami gembira kerana {nama} bercakap benar, walaupun ia tidak mudah.',
        ]],
        'semangat' => ['💪', 'Semangat', [
            '{nama}, teruskan usaha walaupun sedikit setiap hari.',
            'Tidak mengapa jika hari ini belum sempurna. Esok kita cuba lagi bersama-sama.',
            '{nama} sudah bermula, dan itu langkah yang paling sukar. Kami bersama kamu.',
        ]],
        'nasihat' => ['🌿', 'Nasihat', [
            '{nama}, apabila marah, cuba diam dahulu dan ambil wuduk.',
            'Jom kita cuba solat pada awal waktu minggu ini.',
            '{nama}, tidur awal malam ini supaya badan segar untuk Subuh.',
        ]],
        'doa' => ['🤲', 'Doa', [
            'Semoga Allah memberkati {nama} dan melapangkan hati kamu.',
            'Semoga Allah memudahkan urusan {nama} hari ini.',
            'Semoga Allah menjadikan {nama} anak yang soleh dan penyejuk mata kami.',
        ]],
    ];

    /** Balasan ringkas anak: kod => [emoji, label] */
    public const REACTIONS = ['sayang' => ['❤️', 'Sayang'], 'terima' => ['😊', 'Terima kasih'], 'amin' => ['🤲', 'Amin'], 'usaha' => ['💪', 'Saya cuba']];

    private const SELECT = 'SELECT m.*, u.name AS sender, fm.relation, c.name AS child, c.avatar
             FROM messages m JOIN users c ON c.id = m.child_id LEFT JOIN users u ON u.id = m.sender_id
             LEFT JOIN family_members fm ON fm.user_id = m.sender_id AND fm.family_id = m.family_id';

    /** Nama pengirim seperti yang dipanggil anak. */
    public static function from(array $m): string
    {
        return match ($m['relation'] ?? null) {
            'ayah' => 'Ayah',
            'ibu' => 'Ibu',
            default => $m['sender'] ?? 'Ayah dan ibu',
        };
    }

    /** @return int bilangan anak yang menerima */
    public static function send(int $familyId, int $parentId, array $childIds, string $kind, string $body): int
    {
        $kids = array_filter(FamilyService::children($familyId), fn ($c) => $c['is_active'] && in_array((int) $c['id'], $childIds, true));
        if (!$kids) {
            throw new RuntimeException('Pilih sekurang-kurangnya seorang anak.');
        }
        DB::transaction(function () use ($kids, $familyId, $parentId, $kind, $body) {
            foreach ($kids as $c) {
                DB::insert('messages', ['family_id' => $familyId, 'child_id' => $c['id'], 'sender_id' => $parentId, 'kind' => $kind,
                    'body' => mb_substr(str_replace('{nama}', $c['name'], $body), 0, 1000)]);
            }
        });
        return count($kids);
    }

    public static function sent(int $familyId, ?int $childId = null, int $limit = 40): array
    {
        return DB::all(self::SELECT . ' WHERE m.family_id = ?' . ($childId === null ? '' : ' AND m.child_id = ?') . ' ORDER BY m.id DESC LIMIT ' . $limit,
            $childId === null ? [$familyId] : [$familyId, $childId]);
    }

    /** Belum dibaca dahulu, kemudian terkini. */
    public static function forChild(int $familyId, int $childId, int $limit = 60): array
    {
        return DB::all(self::SELECT . ' WHERE m.family_id = ? AND m.child_id = ? ORDER BY m.read_at IS NOT NULL, m.id DESC LIMIT ' . $limit, [$familyId, $childId]);
    }

    /** Pesanan belum dibaca untuk halaman utama anak (tanpa isi, kerana skrin mungkin dilihat adik-beradik). */
    public static function unread(int $familyId, int $childId): array
    {
        return array_values(array_filter(self::forChild($familyId, $childId), fn ($m) => $m['read_at'] === null));
    }

    public static function react(int $familyId, int $childId, int $id, string $reaction): bool
    {
        if (!DB::value('SELECT id FROM messages WHERE id = ? AND child_id = ? AND family_id = ?', [$id, $childId, $familyId])) {
            return false;
        }
        DB::update('messages', ['reaction' => $reaction, 'read_at' => now()], 'id = :id', ['id' => $id]);
        return true;
    }

    public static function delete(int $familyId, int $id): bool
    {
        return DB::run('DELETE FROM messages WHERE id = ? AND family_id = ?', [$id, $familyId]) > 0;
    }
}
