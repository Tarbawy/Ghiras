<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Sql as DB;

/** "Perasaan saya hari ini": satu catatan bagi setiap anak setiap hari. Tiada mata diberikan, supaya anak jujur. */
final class Feelings
{
    /** kod => [emoji, label, perasaan sukar?, saranan ringkas] */
    public const MOODS = [
        'gembira' => ['😄', 'Gembira', false, 'Alhamdulillah! Kongsikan kegembiraan ini dengan seseorang hari ini.'],
        'syukur' => ['🥰', 'Bersyukur', false, 'Alhamdulillah. Cuba sebut tiga perkara yang kamu syukuri hari ini.'],
        'tenang' => ['😌', 'Tenang', false, 'Indahnya hati yang tenang. Apa yang membantu kamu berasa begini?'],
        'teruja' => ['🤩', 'Teruja', false, 'Seronoknya! Ceritakan kepada ayah atau ibu apa yang kamu nantikan.'],
        'bangga' => ['😎', 'Bangga', false, 'MasyaAllah, usaha kamu berbaloi. Ucapkan alhamdulillah.'],
        'biasa' => ['😐', 'Biasa sahaja', false, 'Tidak mengapa. Tidak semua hari perlu istimewa.'],
        'penat' => ['🥱', 'Penat', false, 'Badan kamu perlukan rehat. Minum air dan tidur awal malam ini.'],
        'bosan' => ['😑', 'Bosan', false, 'Cuba buat sesuatu yang baharu: melukis, membaca atau membantu di dapur.'],
        'sedih' => ['😢', 'Sedih', true, 'Tidak mengapa untuk berasa sedih. Berdoalah, dan ceritakan kepada orang yang kamu percaya.'],
        'marah' => ['😠', 'Marah', true, 'Berhenti sebentar, tarik nafas perlahan, baca istighfar dan ambil wuduk.'],
        'risau' => ['😟', 'Risau', true, 'Tarik nafas perlahan-lahan. Kamu tidak perlu risau seorang diri, ceritakan kepada ayah atau ibu.'],
        'takut' => ['😨', 'Takut', true, 'Berzikirlah dan pergi dekat dengan ayah, ibu atau orang dewasa yang kamu percaya.'],
        'kecewa' => ['😞', 'Kecewa', true, 'Kamu sudah berusaha. Rehat dahulu, kemudian kita cuba lagi.'],
        'sunyi' => ['🥺', 'Sunyi', true, 'Kamu disayangi. Ajak ayah, ibu atau adik-beradik duduk bersama sebentar.'],
        'sakit' => ['🤒', 'Tidak sihat', true, 'Beritahu ayah atau ibu supaya mereka boleh membantu. Semoga cepat sembuh.'],
    ];

    public static function on(int $childId, string $date): ?array
    {
        return DB::one('SELECT * FROM child_feelings WHERE child_id = ? AND feel_date = ?', [$childId, $date]);
    }

    /** @return array<int,array> terkini dahulu */
    public static function recent(int $childId, int $days = 30): array
    {
        return DB::all('SELECT f.*, u.name AS replier FROM child_feelings f LEFT JOIN users u ON u.id = f.replied_by
             WHERE f.child_id = ? AND f.feel_date >= ? ORDER BY f.feel_date DESC', [$childId, date('Y-m-d', strtotime('-' . ($days - 1) . ' days'))]);
    }

    public static function save(int $familyId, int $childId, string $mood, ?string $note, bool $wantsTalk): void
    {
        $cur = self::on($childId, today_str());
        $data = ['mood' => $mood, 'note' => $note, 'wants_talk' => $wantsTalk ? 1 : 0];
        if (!$cur) {
            DB::insert('child_feelings', $data + ['family_id' => $familyId, 'child_id' => $childId, 'feel_date' => today_str()]);
            return;
        }
        // Permintaan berbual yang baharu memerlukan balasan baharu
        if ($wantsTalk && !$cur['wants_talk']) {
            $data += ['parent_reply' => null, 'replied_by' => null, 'replied_at' => null];
        }
        DB::update('child_feelings', $data, 'id = :id', ['id' => $cur['id']]);
    }

    /** Anak yang meminta untuk berbual dalam 7 hari terakhir dan belum dibalas. */
    public static function waitingForTalk(int $familyId): array
    {
        return DB::all('SELECT f.child_id, f.feel_date, f.mood, u.name, u.avatar FROM child_feelings f JOIN users u ON u.id = f.child_id
             WHERE f.family_id = ? AND f.wants_talk = 1 AND f.parent_reply IS NULL AND f.feel_date >= ? AND u.is_active = 1
             ORDER BY f.feel_date DESC', [$familyId, date('Y-m-d', strtotime('-6 days'))]);
    }

    public static function hardDays(array $recent, int $days = 7): int
    {
        $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        return count(array_filter($recent, fn ($f) => $f['feel_date'] >= $from && (self::MOODS[$f['mood']][2] ?? false)));
    }
}
