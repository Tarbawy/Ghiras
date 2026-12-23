<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Sql as DB;

/** Profil diri yang ditulis oleh anak sendiri. Semua medan pilihan; disimpan sebagai JSON dalam child_profiles.about. */
final class ChildAbout
{
    public const MAX = 300;

    /** bahagian => [medan => [label, contoh]] */
    public const SECTIONS = [
        '🚀 Impian saya' => [
            'cita_cita' => ['Cita-cita saya', 'cth. doktor, guru, jurutera'],
            'sebab_cita' => ['Kenapa saya memilihnya?', 'cth. saya mahu membantu orang sakit'],
            'mahu_belajar' => ['Perkara baharu yang saya mahu belajar', 'cth. berenang, memasak, bahasa Arab'],
        ],
        '❤️ Kesukaan saya' => [
            'hobi' => ['Hobi saya', 'cth. melukis, berbasikal'],
            'makanan_suka' => ['Makanan yang saya suka', 'cth. nasi ayam'],
            'makanan_tak_suka' => ['Makanan yang saya tidak suka', 'cth. peria'],
            'warna' => ['Warna kegemaran', 'cth. hijau'],
            'haiwan' => ['Haiwan kegemaran', 'cth. kucing'],
            'buku' => ['Buku atau cerita kegemaran', ''],
            'permainan' => ['Sukan atau permainan kegemaran', 'cth. bola sepak, congkak'],
            'subjek' => ['Mata pelajaran kegemaran', 'cth. Sains'],
        ],
        '🌙 Iman dan teladan' => [
            'surah' => ['Surah kegemaran saya', 'cth. Al-Mulk'],
            'idola' => ['Tokoh yang saya teladani', 'cth. seorang nabi atau sahabat, dan sebabnya'],
            'doa' => ['Doa saya', 'Perkara yang selalu saya minta kepada Allah'],
        ],
        '🌱 Mengenal diri' => [
            'kekuatan' => ['Perkara yang saya pandai buat', 'cth. menjaga adik, mengira'],
            'perbaiki' => ['Perkara yang saya sedang cuba perbaiki', 'cth. bangun awal'],
            'gembira' => ['Perkara yang membuat saya gembira', ''],
            'susah_hati' => ['Perkara yang membuat saya sedih atau takut', ''],
            'bila_sedih' => ['Bila saya sedih, saya suka jika…', 'cth. dipeluk, didengar, diberi masa sendirian'],
        ],
        '🏡 Keluarga dan sahabat' => [
            'kawan' => ['Kawan baik saya', ''],
            'keluarga' => ['Aktiviti keluarga yang paling saya suka', 'cth. makan bersama, pergi taman'],
            'terima_kasih' => ['Saya mahu berterima kasih kepada', 'Siapa, dan kerana apa?'],
        ],
    ];

    /** @return string[] kod semua medan */
    public static function keys(): array
    {
        return array_merge(...array_map('array_keys', array_values(self::SECTIONS)));
    }

    public static function get(int $childId): array
    {
        $v = json_decode((string) DB::value('SELECT about FROM child_profiles WHERE user_id = ?', [$childId]), true);
        return is_array($v) ? array_intersect_key($v, array_flip(self::keys())) : [];
    }

    public static function save(int $childId, array $data): void
    {
        $clean = array_filter(array_map(fn ($v) => trim((string) $v), array_intersect_key($data, array_flip(self::keys()))), fn ($v) => $v !== '');
        DB::update('child_profiles', ['about' => json_encode($clean, JSON_UNESCAPED_UNICODE)], 'user_id = :id', ['id' => $childId]);
    }
}
