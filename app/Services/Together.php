<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Audit;
use App\Support\Sql as DB;
use RuntimeException;

/**
 * Permainan bersama adik-beradik dan ibu bapa: Kuiz Pantas, Dam Ular Ilmu, Taman Kata, Dam dan Catur (perlawanan), dan Bina Masjid (misi bersama).
 * Peraturan dan jam permainan papan berada dalam Duel, Taman Kata dalam WordMatch, dan Dam Ular Ilmu dalam SnakeQuiz; bilik, hadiah dan had masa di sini.
 *
 * Prinsip (dipersetujui dengan Ahmad):
 *  - Hadiah datang daripada sistem. GP anak yang kalah tidak sekali-kali diambil, dan penyertaan percuma supaya ia tidak menyerupai pertaruhan.
 *  - GP daripada permainan dihadkan setiap hari (party_cap); XP sentiasa 0, dan sasaran ganjaran (Rewards) tidak mengiranya.
 *  - Misi bersama memberi lebih GP daripada kemenangan, dan kemenangan lebih daripada penyertaan.
 *  - Masa bermain dikira dalam had minit sehari yang sama dengan permainan dalam kedai (Games), kemudian daripada masa anugerah (PlayGifts).
 *  - Ibu bapa boleh menyertai atau mengajak, supaya anak yang tiada teman tetap boleh bermain. Mereka tiada had masa dan tidak menerima GP;
 *    anak mendapat GP yang sama seperti bermain dengan adik-beradik. Lihat party_players.kind.
 *  - Cubaan (is_trial): ibu bapa bermain dengan robot (TrialBot). Tiada GP, masa atau rekod, dan tidak kelihatan kepada anak.
 *  - Setiap anak menerima soalan mengikut umurnya sendiri (QuizBank), supaya adik berpeluang menang.
 *  - Tiada carta kemenangan: keputusan hanya bagi permainan itu. Dalam misi, sumbangan setiap anak tidak dibandingkan.
 *
 * Tiada websocket (hosting kongsi): setiap telefon bertanya keadaan bilik melalui act('poll'). Bilik yang tamat diselesaikan oleh
 * permintaan seterusnya daripada mana-mana anak dalam keluarga. Pelayan menyemak jawapan dan masa; jawapan betul tidak dihantar lebih awal.
 * Lejar: source 'game', ref_key 'party:{bilik}', hanya melalui finish().
 * Turutan kunci: baris bilik dahulu, kemudian baris anak.
 */
final class Together
{
    /** kod => [ikon, nama, penerangan, cara bermain] */
    public const GAMES = [
        'masjid' => ['🕌', 'Bina Masjid', 'Misi bersama: siapkan masjid sebelum masa tamat', ['Setiap jawapan betul menambah satu bata.', 'Semua orang perlu menyumbang supaya masjid siap.']],
        'kuiz' => ['⚡', 'Kuiz Pantas', 'Perlawanan: 10 soalan, siapa paling tepat dan pantas', ['Jawab 10 soalan. Setiap orang mendapat soalan mengikut umurnya.', 'Jawapan betul 10 mata, dan tambahan hingga 5 mata jika pantas.']],
        'damular' => ['🐍', 'Dam Ular Ilmu', 'Perlawanan: dam ular tanpa dadu, jawapan kamu menggerakkan buah', ['Semua menjawab serentak, kemudian semua buah bergerak.', 'Jawapan betul: maju 3 hingga 6 petak. Makin pantas, makin jauh. Jawapan salah: tidak bergerak.', 'Di kaki tangga, jawab satu soalan lagi dengan betul untuk naik.', 'Di kepala ular, jawab dengan betul untuk terlepas. Jika salah, kamu turun ke ekornya.', 'Siapa sampai dahulu ke petak 64 menang.']],
        'kata' => ['🌷', 'Taman Kata', 'Perlawanan 2 hingga 4 orang: tanam kata Melayu, Inggeris atau Arab', ['Susun huruf kamu menjadi kata yang bersambung dengan kata di kebun.', 'Kata yang lebih panjang memberi lebih banyak mata: 3 huruf 4 mata, 4 huruf 7, 5 huruf 11.', '💧 dan huruf emas menambah 3 mata. Petak 🦋 menggandakan mata kata.', 'Kata yang salah boleh dicuba lagi selagi ada masa. Tekan petunjuk jika buntu.']],
        'dam' => ['⚫', 'Dam', 'Perlawanan dua orang: makan semua buah lawan', ['Buah bergerak serong ke hadapan. Lompat buah lawan untuk memakannya.', 'Wajib makan jika boleh, dan terus makan selagi boleh.', 'Sampai ke hujung papan, buah menjadi haji 👑 dan boleh bergerak jauh ke semua arah.', 'Menang jika lawan tiada buah atau langkah lagi, atau masanya habis.']],
        'catur' => ['♟️', 'Catur', 'Perlawanan dua orang: perangkap raja lawan', ['Tekan buah kamu untuk melihat ke mana ia boleh bergerak.', 'Lindungi raja kamu. Jika raja diserang (syah), ia mesti diselamatkan.', 'Menang dengan syahmat, atau jika masa lawan habis.']],
    ];

    /** Umur bagi soalan ibu bapa. */
    private const ADULT = 40;
    public const MAX_PLAYERS = 6;
    /** Tempoh paling lama satu permainan (saat); anak perlu ada baki masa sebanyak ini dalam had sehari. */
    public const LENGTH = 240;
    public const COUNTDOWN = 4;
    public const QUESTIONS = 10;
    /** Bina Masjid: bata bagi setiap pemain, dan bata paling sedikit yang mesti diletakkan oleh setiap anak. */
    public const BRICKS = 10;
    public const MIN_BRICKS = 5;
    /** Jawapan salah dalam misi: tunggu sebentar, supaya meneka tidak lebih pantas daripada berfikir. */
    private const WRONG_WAIT = 3000;
    /** GP hanya untuk anak yang menjawab sekurang-kurangnya sebanyak ini dengan betul. */
    public const EFFORT = 3;
    /** Lawan yang menjawab kurang daripada ini dikira tidak bermain, jadi tiada pemenang. */
    private const RIVAL = 5;
    /** Milisaat tanpa khabar sebelum telefon dianggap terputus: semasa menunggu, semasa bermain, dan bagi bilik yang ditinggalkan. */
    private const AWAY = 20000;
    private const GONE = 30000;
    private const ABANDONED = 120000;
    private const LAG = 2000;

    /** Tempoh paling lama satu permainan (saat). */
    public static function length(string $game, string $topic): int
    {
        return match (true) {
            Duel::is($game) => Duel::length($topic),
            WordMatch::is($game) => WordMatch::minutes($topic) * 60,
            SnakeQuiz::is($game) => SnakeQuiz::LENGTH,
            default => self::LENGTH,
        };
    }

    public static function seats(string $game): int
    {
        return Duel::is($game) ? 2 : (WordMatch::is($game) ? WordMatch::SEATS : self::MAX_PLAYERS);
    }

    public static function topicName(array $room): string
    {
        return match (true) {
            Duel::is($room['game']) => Duel::minutes($room['topic']) . ' minit seorang',
            WordMatch::is($room['game']) => WordMatch::name($room['topic']),
            default => QuizBank::TOPICS[$room['topic']][1],
        };
    }

    private static function ms(): int
    {
        return (int) now()->getTimestampMs();
    }

    // ================== Kelayakan ==================

    /**
     * Bolehkah anak (atau ibu bapa) ini bermain sekarang? null = boleh.
     * @param int $length tempoh permainan yang mahu dimainkan (saat)
     * @return string|null off (ditutup) | hours (luar waktu) | daily (had hari ini tidak cukup)
     */
    public static function blocked(int $familyId, int $childId, int $length = self::LENGTH): ?string
    {
        $on = Settings::int($familyId, 'party_on') && Games::isOn($familyId) && self::openGames($familyId);
        $room = $on ? self::room($familyId, $childId) : null;
        $now = now()->format('H:i');
        return match (true) {
            $room === null => 'off',
            $now < Settings::get($familyId, 'party_from') || $now >= Settings::get($familyId, 'party_until') => 'hours',
            $room < $length => 'daily',
            default => null,
        };
    }

    public static function isParent(int $familyId, int $userId): bool
    {
        return in_array($userId, array_column(FamilyService::parents($familyId), 'id'));
    }

    /** Saat yang boleh dimainkan: baki had hari ini dan masa anugerah. Ibu bapa tiada had. null = tidak dibenarkan bermain. */
    public static function room(int $familyId, int $userId): ?int
    {
        if (self::isParent($familyId, $userId)) {
            return PHP_INT_MAX;
        }
        $daily = Games::forChild($familyId, $userId)['room'] ?? null;
        $gift = PlayGifts::left($userId);
        return $daily === null && !$gift ? null : (int) $daily + $gift;
    }

    /** Permainan yang dibuka oleh ibu bapa untuk anak. */
    public static function openGames(int $familyId): array
    {
        return array_diff_key(self::GAMES, array_flip(explode(',', (string) Settings::get($familyId, 'party_closed'))));
    }

    public static function reason(int $familyId, string $why): string
    {
        return match ($why) {
            'off' => 'Permainan bersama ditutup buat masa ini.',
            'hours' => 'Sekarang bukan waktu bermain. ' . Games::hours(['opens_at' => Settings::get($familyId, 'party_from'), 'closes_at' => Settings::get($familyId, 'party_until')]),
            'daily' => 'Masa bermain hari ini tidak cukup untuk satu permainan lagi. Jumpa lagi esok, in sya Allah!',
        };
    }

    /** Adik-beradik lain yang aktif dan tidak berada di asrama. */
    public static function siblings(int $familyId, int $childId): array
    {
        return array_values(array_filter(FamilyService::children($familyId), fn ($c) => (int) $c['id'] !== $childId && $c['is_active'] && !Boarding::current((int) $c['id'])));
    }

    /** Papar pautan permainan bersama? Anak tunggal pun boleh bermain dengan ibu bapanya. */
    public static function available(int $familyId, int $childId): bool
    {
        return self::blocked($familyId, $childId) !== 'off';
    }

    /** @return array{cap:int,team:int,win:int,join:int,today:int} */
    public static function prizes(int $familyId, int $childId): array
    {
        return ['cap' => Settings::int($familyId, 'party_cap'), 'team' => Settings::int($familyId, 'party_team'), 'win' => Settings::int($familyId, 'party_win'),
            'join' => Settings::int($familyId, 'party_join'), 'today' => self::earnedToday($childId)];
    }

    private static function earnedToday(int $childId): int
    {
        return (int) DB::value("SELECT COALESCE(SUM(gp), 0) FROM point_transactions WHERE child_id = ? AND source = 'game' AND created_at >= ?", [$childId, today()]);
    }

    // ================== Lobi ==================

    /** Bilik anak ini yang masih berjalan atau menunggu. */
    public static function current(int $familyId, int $childId): ?array
    {
        $r = DB::one("SELECT r.*, p.via_id FROM party_rooms r JOIN party_players p ON p.room_id = r.id AND p.child_id = ?
                      WHERE r.family_id = ? AND r.is_trial = 0 AND r.status IN ('waiting', 'playing') ORDER BY r.id DESC LIMIT 1", [$childId, $familyId]);
        return $r && self::alive($r) ? $r : null;
    }

    /** Bilik lama yang belum sempat ditutup oleh pelayan tidak dikira. */
    private static function alive(array $r): bool
    {
        return $r['status'] === 'playing' ? (int) $r['ends_ms'] > self::ms()
            : (int) DB::value('SELECT seen_ms FROM party_players WHERE room_id = ? AND child_id = ?', [$r['id'], $r['host_id']]) > self::ms() - self::ABANDONED;
    }

    /** @return array<int,array> bilik yang menunggu pemain, dengan 'players' */
    public static function open(int $familyId): array
    {
        $rooms = array_filter(DB::all("SELECT * FROM party_rooms WHERE family_id = ? AND status = 'waiting' AND is_trial = 0 ORDER BY id", [$familyId]), self::alive(...));
        return array_map(fn ($r) => $r + ['players' => self::players((int) $r['id'])], array_values($rooms));
    }

    /** Nama adik-beradik yang sedang menunggu kawan bermain, untuk skrin Utama; null jika tiada atau anak ini belum boleh bermain. */
    public static function invitation(int $familyId, int $childId): ?string
    {
        foreach (self::open($familyId) as $r) {
            if ((int) $r['host_id'] !== $childId && count($r['players']) < self::seats($r['game']) && !self::blocked($familyId, $childId, self::length($r['game'], $r['topic']))) {
                return $r['players'][$r['host_id']]['name'];
            }
        }
        return null;
    }

    /** Selesaikan bilik yang ditinggalkan. Dipanggil daripada laluan POST sahaja. */
    public static function sweep(int $familyId): void
    {
        foreach (DB::all("SELECT * FROM party_rooms WHERE family_id = ? AND status IN ('waiting', 'playing')", [$familyId]) as $r) {
            if (!self::alive($r)) {
                DB::transaction(fn () => self::settleIfDue(self::lock($familyId, (int) $r['id']), true));
            }
        }
    }

    private static function lock(int $familyId, int $roomId): array
    {
        return DB::one('SELECT * FROM party_rooms WHERE id = ? AND family_id = ? FOR UPDATE', [$roomId, $familyId]) ?? throw new RuntimeException('Permainan ini tidak dijumpai.');
    }

    /** @return array<int,array> id anak => pemain */
    private static function players(int $roomId): array
    {
        // Anak melihat "Ayah" atau "Ibu", bukan nama penuh
        return array_column(DB::all("SELECT p.*, CASE m.relation WHEN 'ayah' THEN 'Ayah' WHEN 'ibu' THEN 'Ibu' ELSE u.name END AS name, u.avatar
            FROM party_players p JOIN party_rooms r ON r.id = p.room_id JOIN users u ON u.id = p.child_id
            LEFT JOIN family_members m ON m.user_id = p.child_id AND m.family_id = r.family_id AND m.role = 'parent' AND p.kind = 'parent'
            WHERE p.room_id = ? ORDER BY p.id", [$roomId]), null, 'child_id');
    }

    public static function create(int $familyId, int $childId, string $game, string $topic): int
    {
        self::sweep($familyId);
        return DB::transaction(function () use ($familyId, $childId, $game, $topic) {
            Shop::lockChild($childId);
            if (!isset(self::openGames($familyId)[$game]) && !self::blocked($familyId, $childId)) {
                throw new RuntimeException(self::GAMES[$game][1] . ' belum dibuka untuk anak-anak.');
            }
            self::mustBeFree($familyId, $childId, self::length($game, $topic));
            $id = DB::insert('party_rooms', ['family_id' => $familyId, 'host_id' => $childId, 'game' => $game, 'topic' => $topic]);
            self::seat($familyId, $id, $childId);
            return $id;
        });
    }

    private static function seat(int $familyId, int $roomId, int $userId, ?int $viaId = null): void
    {
        DB::insert('party_players', ['room_id' => $roomId, 'child_id' => $userId, 'kind' => self::isParent($familyId, $userId) ? 'parent' : 'child', 'via_id' => $viaId, 'seen_ms' => self::ms()]);
    }

    /**
     * Ibu bapa mencuba satu permainan dengan robot, walaupun permainan itu masih ditutup atau di luar waktu bermain.
     * @param ?int $age soalan mengikut umur ini, supaya ibu bapa melihat apa yang anaknya akan terima
     */
    public static function trial(int $familyId, int $parentId, string $game, string $topic, ?int $age): int
    {
        return DB::transaction(function () use ($familyId, $parentId, $game, $topic, $age) {
            Shop::lockChild($parentId);
            DB::run('DELETE FROM party_rooms WHERE host_id = ? AND is_trial = 1', [$parentId]);
            $id = DB::insert('party_rooms', ['family_id' => $familyId, 'host_id' => $parentId, 'game' => $game, 'topic' => $topic, 'is_trial' => 1, 'trial_age' => $age ?? self::ADULT]);
            self::seat($familyId, $id, $parentId);
            DB::insert('party_players', ['room_id' => $id, 'child_id' => TrialBot::id(), 'kind' => 'bot', 'seen_ms' => self::ms()]);
            self::begin(self::lock($familyId, $id), self::players($id));
            return $id;
        });
    }

    private static function mustBeFree(int $familyId, int $childId, int $length, string $who = 'Kamu'): void
    {
        if ($why = self::blocked($familyId, $childId, $length)) {
            if ($why === 'daily' && $length > self::LENGTH && !self::blocked($familyId, $childId)) {
                throw new RuntimeException('Masa bermain hari ini tidak cukup untuk permainan sepanjang ini. Pilih permainan atau masa yang lebih pendek.');
            }
            throw new RuntimeException(self::reason($familyId, $why));
        }
        if (self::current($familyId, $childId)) {
            throw new RuntimeException("$who masih berada dalam permainan lain.");
        }
    }

    /**
     * Sertai bilik yang menunggu.
     * @param ?int $viaId anak lain dalam bilik yang perantinya dikongsi. Pengawal mesti menyemak PIN $childId dahulu.
     */
    public static function join(int $familyId, int $roomId, int $childId, ?int $viaId = null): void
    {
        DB::transaction(function () use ($familyId, $roomId, $childId, $viaId) {
            $r = self::lock($familyId, $roomId);
            Shop::lockChild($childId);
            $players = self::players($roomId);
            if (isset($players[$childId])) {
                return;
            }
            if ($r['status'] !== 'waiting' || !self::alive($r)) {
                throw new RuntimeException('Permainan ini sudah bermula atau ditutup.');
            }
            if (count($players) >= self::seats($r['game'])) {
                throw new RuntimeException('Permainan ini sudah penuh.');
            }
            if ($viaId !== null && (!isset($players[$viaId]) || $players[$viaId]['via_id'] || in_array($viaId, array_column($players, 'via_id')))) {
                throw new RuntimeException('Satu peranti boleh dikongsi oleh dua orang sahaja.');
            }
            if (!(FamilyService::child($familyId, $childId)['is_active'] ?? false) && !self::isParent($familyId, $childId)) {
                throw new RuntimeException('Anak tidak dijumpai.');
            }
            self::mustBeFree($familyId, $childId, self::length($r['game'], $r['topic']), $viaId === null ? 'Kamu' : 'Adik-beradik kamu');
            self::seat($familyId, $roomId, $childId, $viaId);
        });
    }

    // ================== Dalam bilik ==================

    /**
     * Satu permintaan daripada telefon. Memulangkan keadaan bilik yang terkini.
     * @param array $d action: poll | start | leave | next | answer | move | resign | draw | plant | swap | hint; player: id anak (diri sendiri atau rakan yang berkongsi peranti);
     *        n dan choice bagi answer; n, from, to dan promo bagi move; n, cells dan tiles bagi Taman Kata
     */
    public static function act(int $familyId, int $childId, int $roomId, array $d): array
    {
        $r = DB::one('SELECT * FROM party_rooms WHERE id = ? AND family_id = ?', [$roomId, $familyId]) ?? throw new RuntimeException('Permainan ini tidak dijumpai.');
        $extra = [];
        if (in_array($r['status'], ['waiting', 'playing'], true)) {
            DB::run('UPDATE party_players SET seen_ms = ? WHERE room_id = ? AND (child_id = ? OR via_id = ? OR kind = ?)', [self::ms(), $roomId, $childId, $childId, 'bot']);
            if ($d['action'] !== 'poll' || $r['is_trial'] || self::due($r, self::players($roomId))) {
                $extra = DB::transaction(function () use ($familyId, $childId, $roomId, $d) {
                    $r = self::lock($familyId, $roomId);
                    self::settleIfDue($r);
                    $extra = match ($d['action']) {
                        'start' => self::start($r, $childId),
                        'leave' => self::leave($r, $childId),
                        'next' => self::next($r, $childId, (int) ($d['player'] ?? 0)),
                        'answer' => self::answer($r, $childId, (int) ($d['player'] ?? 0), (int) ($d['n'] ?? -1), (int) ($d['choice'] ?? -1)),
                        'move', 'resign', 'draw' => self::duel($r, $childId, (int) ($d['player'] ?? 0), $d),
                        'plant', 'swap', 'hint' => self::words($r, $childId, (int) ($d['player'] ?? 0), $d),
                        default => [],
                    };
                    if ($r['is_trial']) {
                        self::bot(self::fresh($r));
                    }
                    return $extra;
                });
            }
        }
        return self::state($familyId, $childId, $roomId) + $extra;
    }

    private static function start(array $r, int $childId): array
    {
        if ($r['status'] !== 'waiting') {
            return []; // ditekan dua kali
        }
        if ((int) $r['host_id'] !== $childId) {
            throw new RuntimeException('Hanya yang membuka permainan boleh memulakannya.');
        }
        if (($why = self::blocked((int) $r['family_id'], $childId)) && $why !== 'daily') {
            throw new RuntimeException(self::reason((int) $r['family_id'], $why));
        }
        $here = array_filter(self::players((int) $r['id']), fn ($p) => (int) $p['seen_ms'] > self::ms() - self::AWAY);
        if (count($here) < 2) {
            throw new RuntimeException('Perlu sekurang-kurangnya dua orang untuk bermula.');
        }
        // Pemain yang telefonnya sudah lama tidak memberi khabar tidak dibawa masuk, supaya pasukan tidak menunggunya
        DB::run('DELETE FROM party_players WHERE room_id = ? AND seen_ms <= ?', [$r['id'], self::ms() - self::AWAY]);
        self::begin($r, $here);
        return [];
    }

    /** @param array<int,array> $here pemain yang ada */
    private static function begin(array $r, array $here): void
    {
        $at = self::ms() + self::COUNTDOWN * 1000;
        $data = ['status' => 'playing', 'starts_ms' => $at, 'ends_ms' => $at + self::LENGTH * 1000];
        if (Duel::is($r['game'])) {
            $board = Duel::start($r['game'], $r['topic'], array_keys($here), $at);
            $data = ['board' => json_encode($board), 'ends_ms' => Duel::deadline($board)] + $data;
        }
        if (WordMatch::is($r['game'])) {
            $ages = array_combine(array_keys($here), array_map(fn ($cid) => self::ageOf($r, $cid), array_keys($here)));
            $board = WordMatch::start($r['topic'], $ages, $at);
            $data = ['board' => json_encode($board, JSON_UNESCAPED_UNICODE), 'ends_ms' => $board['stop']] + $data;
        }
        if (SnakeQuiz::is($r['game'])) {
            $board = SnakeQuiz::start(array_keys($here), $at);
            $data = ['board' => json_encode($board), 'ends_ms' => $board['stop']] + $data;
            self::deal($r, $here, $board);
        }
        DB::update('party_rooms', $data, 'id = :id', ['id' => $r['id']]);
    }

    /** Keluar sebelum permainan bermula. Jika yang membuka bilik keluar, bilik ditutup. */
    private static function leave(array $r, int $childId): array
    {
        if ($r['status'] === 'waiting') {
            if ((int) $r['host_id'] === $childId) {
                DB::update('party_rooms', ['status' => 'cancelled'], 'id = :id', ['id' => $r['id']]);
            } else {
                DB::run('DELETE FROM party_players WHERE room_id = ? AND (child_id = ? OR via_id = ?)', [$r['id'], $childId, $childId]);
            }
        }
        return [];
    }

    /** Pemain yang dikawal oleh peranti ini; null jika permainan tidak sedang berjalan. */
    private static function mover(array $r, int $childId, int $playerId, array $players): ?array
    {
        $p = $players[$playerId] ?? null;
        if (!$p || ($playerId !== $childId && (int) $p['via_id'] !== $childId)) {
            throw new RuntimeException('Pemain ini tidak dijumpai pada peranti kamu.');
        }
        return self::fresh($r)['status'] === 'playing' && self::ms() >= (int) $r['starts_ms'] ? $p : null;
    }

    private static function fresh(array $r): array
    {
        return DB::one('SELECT * FROM party_rooms WHERE id = ?', [$r['id']]);
    }

    /** Masa menjawab satu soalan kuiz (saat): lebih panjang untuk adik. */
    public static function limit(?int $age): int
    {
        return match (true) {
            $age !== null && $age <= 9 => 20,
            $age === null || $age <= 12 => 16,
            default => 13,
        };
    }

    /** Tambahan masa membaca bagi soalan yang panjang (saat). */
    public static function reading(string $question): int
    {
        return min(8, intdiv(max(0, mb_strlen($question) - 60), 12));
    }

    private static function ageOf(array $r, int $childId): ?int
    {
        if ($r['is_trial']) {
            return (int) $r['trial_age'];
        }
        $child = FamilyService::child((int) $r['family_id'], $childId);
        return $child ? age($child['birth_date']) : self::ADULT;
    }

    private static function decode(?string $json): array
    {
        return $json ? json_decode($json, true) : [];
    }

    private static function savePlayer(array $p, array $data): void
    {
        DB::update('party_players', $data, 'id = :id', ['id' => $p['id']]);
    }

    private static function next(array $r, int $childId, int $playerId): array
    {
        $players = self::players((int) $r['id']);
        $p = self::mover($r, $childId, $playerId, $players);
        if ($p && SnakeQuiz::is($r['game'])) {
            return self::roundQuestion(self::fresh($r), $p);
        }
        if (!$p || $p['done_ms'] || $r['board'] !== null || ($r['game'] === 'masjid' && !self::canBuild($players, $playerId))) {
            return [];
        }
        $q = self::decode($p['question']);
        if (!$q || isset($q['picked'])) { // soalan yang belum dijawab dihantar semula (cth. halaman dimuat semula)
            if (self::ms() < (int) $p['ready_ms']) {
                return ['wait' => (int) $p['ready_ms'] - self::ms()];
            }
            $q = self::ask($r, $p, (int) $p['answered'], ['at' => self::ms()], $r['game'] === 'kuiz');
        }
        return self::showQuestion($playerId, $q);
    }

    /** Sediakan dan simpan soalan ke-$n bagi seorang pemain. */
    private static function ask(array $r, array $p, int $n, array $extra, bool $timed): array
    {
        $age = self::ageOf($r, (int) $p['child_id']);
        $used = self::decode($p['used']);
        $q = QuizBank::make((int) $r['family_id'], (int) $p['child_id'], $age, $r['topic'], $n, $used) + ['n' => $n] + $extra;
        $q['limit'] = $timed ? self::limit($age) + self::reading($q['q']) : null;
        self::savePlayer($p, ['question' => json_encode($q, JSON_UNESCAPED_UNICODE), 'used' => json_encode([...array_values(array_diff($used, [$q['k']])), $q['k']], JSON_UNESCAPED_UNICODE)]);
        return $q;
    }

    private static function showQuestion(int $playerId, array $q): array
    {
        return ['question' => ['player' => $playerId, 'left' => $q['limit'] ? max(0, $q['limit'] * 1000 - (self::ms() - $q['at'])) : null]
            + array_diff_key($q, array_flip(['a', 'k', 'at']))];
    }

    private static function answer(array $r, int $childId, int $playerId, int $n, int $choice): array
    {
        $players = self::players((int) $r['id']);
        $p = self::mover($r, $childId, $playerId, $players);
        $q = self::decode($players[$playerId]['question']);
        if (!$q || $q['n'] !== $n) {
            return [];
        }
        $show = fn (array $q) => ['result' => ['player' => $playerId, 'n' => $n, 'ok' => $q['ok'], 'late' => $q['late'], 'a' => $q['a']] + array_intersect_key($q, ['steps' => 1])];
        if (isset($q['picked'])) {
            return $show($q); // jawapan yang sama dihantar semula selepas talian terputus
        }
        if (!$p || $p['done_ms'] || $q['at'] === null) {
            return [];
        }
        $now = self::ms();
        $spent = $now - $q['at'];
        $q['late'] = $choice < 0 || ($q['limit'] && $spent > $q['limit'] * 1000 + self::LAG);
        $q['ok'] = !$q['late'] && $choice === $q['a'];
        $q['picked'] = $choice;
        if (SnakeQuiz::is($r['game'])) {
            $q['steps'] = $q['ok'] ? SnakeQuiz::steps($spent, $q['limit']) : 0;
        }
        $data = ['question' => json_encode($q, JSON_UNESCAPED_UNICODE), 'answered' => $p['answered'] + 1, 'correct' => $p['correct'] + ($q['ok'] ? 1 : 0)];
        if ($r['game'] === 'kuiz') {
            // Saat pertama tidak dikira supaya talian yang perlahan tidak merugikan
            $speed = $q['limit'] ? 1 - max(0, $spent - 1000) / ($q['limit'] * 1000) : 0;
            $data['score'] = $p['score'] + ($q['ok'] ? 10 + (int) ceil(5 * max(0, $speed)) : 0);
            $data['done_ms'] = $data['answered'] >= self::QUESTIONS ? $now : null;
        } elseif (SnakeQuiz::is($r['game'])) {
            $data['answered'] = $p['answered'] + ($choice >= 0 ? 1 : 0); // soalan yang dibiarkan tidak dikira bermain
        } else {
            $data['ready_ms'] = $q['ok'] ? 0 : $now + self::WRONG_WAIT;
        }
        self::savePlayer($p, $data);
        self::settleIfDue(self::fresh($r));
        return $show($q);
    }

    // ================== Robot dalam cubaan ibu bapa ==================

    /** Satu tindakan robot jika sudah sampai masanya; ia melalui semakan yang sama seperti pemain lain. */
    private static function bot(array $r): void
    {
        if ($r['status'] !== 'playing' || self::ms() < (int) $r['starts_ms']) {
            return;
        }
        $players = self::players((int) $r['id']);
        $id = (int) array_values(array_filter($players, fn ($p) => $p['kind'] === 'bot'))[0]['child_id'];
        $board = self::decode($r['board']);
        if (Duel::is($r['game'])) {
            if ($board['sides'][$board['turn']] === $id && self::ms() - $board['at'] >= TrialBot::MOVE) {
                self::duel($r, $id, $id, ['action' => 'move', 'n' => $board['n']] + TrialBot::move($r['game'], $board));
            }
        } elseif (WordMatch::is($r['game'])) {
            $board = WordMatch::advance($board, self::ms());
            if (!$board['over'] && $board['order'][$board['turn']] === $id && self::ms() - $board['at'] >= TrialBot::WORD) {
                self::words($r, $id, $id, ['n' => $board['n']] + TrialBot::word($board, $id));
            }
        } else {
            $q = self::decode($players[$id]['question']);
            if (!$q || isset($q['picked']) || $q['at'] === null) {
                self::next($r, $id, $id);
            } elseif (self::ms() - $q['at'] >= TrialBot::thinking($q)) {
                self::answer($r, $id, $id, $q['n'], TrialBot::choice($q));
            }
        }
    }

    // ================== Dam dan Catur ==================

    private static function duel(array $r, int $childId, int $playerId, array $d): array
    {
        $players = self::players((int) $r['id']);
        $p = self::mover($r, $childId, $playerId, $players);
        if (!$p || !Duel::is($r['game'])) {
            return [];
        }
        $was = self::decode($r['board']);
        $board = match ($d['action']) {
            'move' => Duel::move($r['game'], $was, $playerId, $d, self::ms()),
            'resign' => Duel::resign($was, $playerId),
            'draw' => Duel::draw($was, $playerId),
        };
        if ($board) {
            // ends_ms ialah saat jam pemain semasa habis, jadi bilik tamat sendiri walaupun kedua-dua telefon ditutup
            DB::update('party_rooms', ['board' => json_encode($board), 'ends_ms' => Duel::deadline($board)], 'id = :id', ['id' => $r['id']]);
            if ($board['turn'] !== $was['turn']) {
                self::savePlayer($p, ['answered' => $p['answered'] + 1]);
            }
            self::settleIfDue(self::fresh($r));
        }
        return [];
    }

    // ================== Taman Kata ==================

    private static function words(array $r, int $childId, int $playerId, array $d): array
    {
        $p = self::mover($r, $childId, $playerId, self::players((int) $r['id']));
        if (!$p || !WordMatch::is($r['game'])) {
            return [];
        }
        $board = WordMatch::act(WordMatch::advance(self::decode($r['board']), self::ms()), $playerId, $d, self::ms());
        if ($board) {
            DB::update('party_rooms', ['board' => json_encode($board, JSON_UNESCAPED_UNICODE)], 'id = :id', ['id' => $r['id']]);
            if ($d['action'] !== 'hint') {
                self::savePlayer($p, ['answered' => $p['answered'] + 1, 'correct' => $p['correct'] + ($d['action'] === 'plant' ? 1 : 0), 'score' => $board['points'][$playerId]]);
            }
            self::settleIfDue(self::fresh($r));
        }
        return [];
    }

    // ================== Dam Ular Ilmu ==================

    /** Soalan baharu bagi semua pemain pada pusingan ini; masanya bermula apabila telefon mengambilnya. */
    private static function deal(array $r, array $players, array $board): void
    {
        foreach ($players as $cid => $p) {
            self::ask($r, $p, $board['n'], ['at' => null, 'jump' => $board['wait'][$cid], 'to' => $board['wait'][$cid] ? SnakeQuiz::jump($board, $board['pos'][$cid]) : null], true);
        }
    }

    private static function roundQuestion(array $r, array $p): array
    {
        $board = self::decode($r['board']);
        // Dibaca semula: pusingan mungkin baru ditutup dalam permintaan yang sama
        $q = self::decode(DB::value('SELECT question FROM party_players WHERE id = ?', [$p['id']]));
        if ($board['over'] || isset($q['picked'])) {
            return [];
        }
        if (($wait = $board['at'] - self::ms()) > 0) {
            return ['wait' => $wait];
        }
        if ($q['at'] === null) {
            $q['at'] = SnakeQuiz::clock($board, self::ms());
            self::savePlayer($p, ['question' => json_encode($q, JSON_UNESCAPED_UNICODE)]);
        }
        return self::showQuestion((int) $p['child_id'], $q);
    }

    /** @return array<int,array> id anak => soalan semasa */
    private static function questions(array $players): array
    {
        return array_map(fn ($p) => self::decode($p['question']), $players);
    }

    private static function closeRound(array $r, array $players): void
    {
        $board = SnakeQuiz::close(self::decode($r['board']), self::questions($players), self::ms());
        foreach ($players as $cid => $p) {
            self::savePlayer($p, ['score' => $board['pos'][$cid]]);
        }
        DB::update('party_rooms', ['board' => json_encode($board)], 'id = :id', ['id' => $r['id']]);
        if (!$board['over']) {
            self::deal($r, $players, $board);
        }
    }

    // ================== Bina Masjid ==================

    private static function bricks(array $players): int
    {
        return array_sum(array_map(fn ($p) => (int) $p['correct'], $players));
    }

    /** Bata terakhir disimpan untuk adik-beradik yang belum cukup menyumbang, jadi masjid hanya siap apabila semua membantu. */
    private static function canBuild(array $players, int $playerId): bool
    {
        $left = count($players) * self::BRICKS - self::bricks($players);
        $kept = 0;
        foreach ($players as $cid => $p) {
            $kept += $cid === $playerId ? 0 : max(0, self::MIN_BRICKS - (int) $p['correct']);
        }
        return $left > $kept;
    }

    // ================== Keputusan ==================

    private static function due(array $r, array $players): bool
    {
        if ($r['status'] !== 'playing') {
            return false;
        }
        if (self::ms() >= (int) $r['ends_ms']) {
            return true;
        }
        if (Duel::is($r['game'])) {
            return self::decode($r['board'])['over'] !== null;
        }
        if (WordMatch::is($r['game'])) {
            return WordMatch::advance(self::decode($r['board']), self::ms())['over'] !== null;
        }
        if (SnakeQuiz::is($r['game'])) {
            $away = array_keys(array_filter($players, fn ($p) => (int) $p['seen_ms'] <= self::ms() - self::AWAY));
            return SnakeQuiz::due(self::decode($r['board']), self::questions($players), $away, self::ms());
        }
        if ($r['game'] === 'masjid') {
            return self::bricks($players) >= count($players) * self::BRICKS;
        }
        // Tamat awal apabila semua yang masih ada sudah selesai; telefon yang terputus tidak ditunggu
        $done = array_filter($players, fn ($p) => $p['done_ms']);
        return $done && !array_filter($players, fn ($p) => !$p['done_ms'] && (int) $p['seen_ms'] > self::ms() - self::GONE);
    }

    private static function settleIfDue(array $r, bool $sweep = false): void
    {
        if ($r['status'] === 'waiting' && $sweep && !self::alive($r)) {
            DB::update('party_rooms', ['status' => 'cancelled'], 'id = :id', ['id' => $r['id']]);
        } elseif (self::due($r, $players = self::players((int) $r['id']))) {
            if (SnakeQuiz::is($r['game']) && self::ms() < (int) $r['ends_ms']) {
                self::closeRound($r, $players); // hanya pusingan yang tamat; permainan tamat jika ada yang sampai
                [$r, $players] = [self::fresh($r), self::players((int) $r['id'])];
                if (!self::decode($r['board'])['over']) {
                    return;
                }
            }
            self::finish($r, $players);
        }
    }

    /** Tentukan keputusan, beri GP dalam had sehari dan catat masa bermain. Dipanggil sekali sahaja, dengan baris bilik dikunci. */
    private static function finish(array $r, array $players): void
    {
        $fid = (int) $r['family_id'];
        $team = $r['game'] === 'masjid';
        $won = $team && self::bricks($players) >= count($players) * self::BRICKS;
        $top = max(array_map(fn ($p) => (int) $p['score'], $players));
        $plot = WordMatch::is($r['game']) ? WordMatch::advance(self::decode($r['board']), self::ms()) : null;
        $rivals = count(array_filter($players, fn ($p) => $plot ? self::effort($r, $p, null) : (int) $p['answered'] >= self::RIVAL));
        $end = min(self::ms(), (int) $r['ends_ms']);
        $board = Duel::is($r['game']) ? self::decode($r['board']) : null;
        if ($board) {
            $board['over'] = Duel::result($r['game'], $board);
            $board['clock'][$board['turn']] -= $end - $board['at']; // jam terakhir untuk paparan keputusan
        }
        $serious = $board && !array_filter($players, fn ($p) => !Duel::effort($board['over'], (int) $p['answered']));
        ksort($players); // turutan kunci yang tetap
        foreach ($players as $cid => $p) {
            $effort = self::effort($r, $p, $board);
            $winner = match (true) {
                $board !== null => $board['over']['win'] === Duel::side($board, $cid),
                $team => $won,
                default => $effort && $rivals >= 2 && (int) $p['score'] === $top,
            };
            $tie = $board && $board['over']['win'] === null;
            // Lawan yang belum sempat bermain tidak memberi hadiah kemenangan atau seri
            $prize = match (true) {
                !$effort => 0,
                $board && !$serious => Settings::int($fid, 'party_join'),
                $tie => self::tie($fid),
                default => Settings::int($fid, $winner ? ($team ? 'party_team' : 'party_win') : 'party_join'),
            };
            self::savePlayer($p, ['is_winner' => $winner ? 1 : 0]);
            if ($p['kind'] !== 'child') {
                continue; // ibu bapa dan robot: tiada GP dan tiada had masa
            }
            Shop::lockChild($cid);
            $gp = max(0, min($prize, Settings::int($fid, 'party_cap') - self::earnedToday($cid)));
            if ($gp > 0) {
                Tracker::settle($fid, $cid, "party:{$r['id']}", 0, $gp, 'game',
                    self::GAMES[$r['game']][1] . ': ' . ($winner ? ($team ? 'misi berjaya' : 'menang') : ($tie ? 'seri' : 'menyertai')), $cid);
            }
            self::savePlayer($p, ['gp' => $gp]);
            $until = min((int) ($p['done_ms'] ?? $end), $end, (int) $p['seen_ms'] + self::GONE);
            if (($sec = intdiv($until - (int) $r['starts_ms'], 1000)) > 0) {
                self::spend($fid, $cid, date('Y-m-d', intdiv((int) $r['starts_ms'], 1000)), $sec);
            }
        }
        DB::update('party_rooms', ['status' => 'done', 'won' => $team ? ($won ? 1 : 0) : null] + ($board || $plot ? ['board' => json_encode($board ?? $plot, JSON_UNESCAPED_UNICODE)] : []), 'id = :id', ['id' => $r['id']]);
    }

    /** Tolak masa bermain: had harian dahulu, kemudian masa anugerah, supaya anugerah kekal untuk hari lain. */
    private static function spend(int $familyId, int $childId, string $day, int $seconds): void
    {
        $played = (int) DB::value('SELECT seconds FROM game_days WHERE child_id = ? AND day = ?', [$childId, $day]);
        $daily = min($seconds, max(0, (Games::limits($familyId)[$childId] ?? 0) * 60 - $played));
        $daily += PlayGifts::spend($childId, $seconds - $daily);
        if ($daily > 0) {
            Games::addPlayed($childId, $day, $daily);
        }
    }

    /** @param ?array $board papan Duel yang sudah tamat; null bagi permainan lain */
    private static function effort(array $r, array $p, ?array $board): bool
    {
        return $board ? Duel::effort($board['over'], (int) $p['answered']) : (int) $p['correct'] >= (WordMatch::is($r['game']) ? WordMatch::EFFORT : self::EFFORT);
    }

    /** GP seri dalam dam dan catur: pertengahan antara menang dan menyertai. */
    public static function tie(int $familyId): int
    {
        return intdiv(Settings::int($familyId, 'party_win') + Settings::int($familyId, 'party_join'), 2);
    }

    /** Keadaan bilik untuk telefon seorang anak. Jawapan betul dan had masa adik-beradik lain tidak disertakan. */
    private static function state(int $familyId, int $childId, int $roomId): array
    {
        $r = DB::one('SELECT * FROM party_rooms WHERE id = ?', [$roomId]);
        $players = self::players($roomId);
        $now = self::ms();
        $team = $r['game'] === 'masjid';
        $done = $r['status'] === 'done';
        $out = ['status' => $r['status'], 'host' => (int) $r['host_id'] === $childId, 'in' => isset($players[$childId]), 'players' => [], 'me' => []];
        if ($r['status'] === 'playing') {
            $out += ['starts_in' => max(0, (int) $r['starts_ms'] - $now), 'ends_in' => max(0, (int) $r['ends_ms'] - $now)];
        }
        if ($team) {
            $out += ['bricks' => self::bricks($players), 'total' => count($players) * self::BRICKS, 'won' => (bool) $r['won']];
        }
        $board = $r['board'] !== null ? self::decode($r['board']) : null;
        if ($board) {
            $mine = array_keys(array_filter($players, fn ($p) => (int) $p['child_id'] === $childId || (int) $p['via_id'] === $childId));
            if (WordMatch::is($r['game'])) {
                $out['board'] = WordMatch::view(WordMatch::advance($board, $r['status'] === 'playing' ? $now : 0), $r['status'] === 'playing', $mine, $now);
                $board = null;
            } elseif (SnakeQuiz::is($r['game'])) {
                $out['board'] = SnakeQuiz::view($board, self::questions($players), $now);
                $board = null;
            } else {
                $out['board'] = Duel::view($r['game'], $board, $r['status'] === 'playing', $mine, $now);
            }
        }
        foreach ($players as $cid => $p) {
            $mine = $cid === $childId || (int) $p['via_id'] === $childId;
            $out['players'][] = ['id' => $cid, 'name' => $p['name'], 'avatar' => $p['avatar'] ?: ($p['kind'] === 'parent' ? '🧑' : '🧒'), 'mine' => $mine,
                'here' => (int) $p['seen_ms'] > $now - self::AWAY, 'done' => $p['done_ms'] !== null]
                // Dalam misi hanya dinyatakan sama ada sumbangan sudah cukup, bukan bilangan setiap anak
                + ($team ? ['enough' => (int) $p['correct'] >= self::MIN_BRICKS] : ['score' => (int) $p['score'], 'answered' => (int) $p['answered']])
                + ($done ? ['winner' => (bool) $p['is_winner']] + ($mine && $p['kind'] === 'child' ? ['gp' => (int) $p['gp'], 'effort' => self::effort($r, $p, $board)] : []) : []);
            if ($mine) {
                $out['me'][] = ['id' => $cid, 'name' => $p['name'], 'avatar' => $p['avatar'] ?: ($p['kind'] === 'parent' ? '🧑' : '🧒'), 'done' => $p['done_ms'] !== null, 'correct' => (int) $p['correct']]
                    + ($team ? ['need' => max(0, self::MIN_BRICKS - (int) $p['correct']), 'build' => self::canBuild($players, $cid)] : []);
            }
        }
        return $out;
    }

    /** Bilik ini milik keluarga dan anak ini ialah pemainnya (atau pernah menjadi pemain). */
    public static function find(int $familyId, int $childId, int $roomId): ?array
    {
        return DB::one('SELECT r.* FROM party_rooms r JOIN party_players p ON p.room_id = r.id AND p.child_id = ? WHERE r.id = ? AND r.family_id = ?', [$childId, $roomId, $familyId]);
    }

    // ================== Ibu bapa ==================

    /** @param array $d on, from, until, cap, team, win, join, dan sirah (kod soalan yang dibuka) */
    public static function saveSettings(int $familyId, array $d): void
    {
        if ($d['from'] >= $d['until']) {
            throw new RuntimeException('Waktu tamat mesti selepas waktu mula.');
        }
        if (!($d['team'] > $d['win'] && $d['win'] > $d['join'])) {
            throw new RuntimeException('GP misi bersama mesti lebih daripada GP menang, dan GP menang mesti lebih daripada GP menyertai.');
        }
        DB::transaction(function () use ($familyId, $d) {
            foreach (['on', 'from', 'until', 'cap', 'team', 'win', 'join'] as $k) {
                Settings::set($familyId, "party_$k", (string) $d[$k]);
            }
            Audit::log('together.settings');
        });
    }

    /** @param string[] $open kod soalan yang boleh ditanya; yang lain ditutup */
    public static function saveSirah(int $familyId, array $open): void
    {
        Settings::set($familyId, 'quiz_sirah_off', implode(',', array_diff(array_keys(QuizBank::sirah()), $open)));
        Audit::log('together.sirah');
    }

    /** @param string[] $open kod permainan yang boleh dimainkan oleh anak */
    public static function saveGames(int $familyId, array $open): void
    {
        Settings::set($familyId, 'party_closed', implode(',', array_diff(array_keys(self::GAMES), $open)));
        Audit::log('together.games');
    }

    public static function history(int $familyId, int $limit = 20): array
    {
        $rooms = DB::all("SELECT * FROM party_rooms WHERE family_id = ? AND status = 'done' AND is_trial = 0 ORDER BY id DESC LIMIT $limit", [$familyId]);
        return array_map(fn ($r) => $r + ['players' => self::players((int) $r['id'])], $rooms);
    }
}
