<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Sql as DB;

/**
 * Notis telefon kepada ibu bapa dan anak: apa yang dihantar, bila dan kepada siapa.
 *
 * Prinsip:
 *  - Notis kelihatan pada skrin terkunci dan peranti sering dikongsi adik-beradik. Jangan masukkan perasaan, isi pesanan,
 *    muhasabah, sebab potongan atau uzur; cukup beritahu ada sesuatu untuk dilihat.
 *  - Anak dalam tempoh asrama tidak menerima sebarang notis.
 *  - Notis dihantar selepas respons, jadi kegagalan atau kelewatan perkhidmatan notifikasi tidak menjejaskan rekod.
 */
final class Notices
{
    /** Notis kepada anak pada waktu tidur dihantar tanpa bunyi. */
    private const NIGHT = [22, 6];
    /** Amalan yang ditanda berturut-turut digabungkan: satu notis bagi setiap anak dalam tempoh ini (minit). */
    private const APPROVAL_GAP = 30;
    /** Ajakan bermain bersama: paling kerap satu notis bagi setiap anak dalam tempoh ini (minit). */
    private const INVITE_GAP = 15;
    /** Anak memanggil ibu bapa untuk bermain: paling kerap satu notis dalam tempoh ini (minit). */
    private const CALL_GAP = 3;
    /** Peringatan yang terlepas (cth. pelayan dimatikan) tidak dihantar selepas sekian jam. */
    private const LATE_HOURS = 2;

    // ================== Kepada ibu bapa ==================

    /** kod => [ikon, ayat selepas nama anak, laluan] */
    private const PARENT_EVENTS = [
        'approval' => ['⏳', 'menanda amalan yang perlu disahkan', 'parent.approvals'],
        'quran' => ['📖', 'menghantar bacaan al-Quran untuk disemak', 'parent.quran'],
        'hadith' => ['🌟', 'menghantar tugasan hadith untuk disemak', 'parent.hadith'],
        'task' => ['🔧', 'menghantar tugasan untuk disemak', 'parent.recovery'],
        'shop' => ['🛍️', 'memohon ganjaran daripada kedai', 'parent.shop'],
        'talk' => ['💬', 'mahu berbual dengan ayah atau ibu', 'parent.home'],
        'together' => ['🎮', 'mengajak bermain bersama', 'parent.play'],
        'reflection' => ['🌙', 'berkongsi muhasabah', 'parent.home'],
    ];

    public static function parents(int $familyId, int $childId, string $event): void
    {
        defer(function () use ($familyId, $childId, $event) {
            [$icon, $text, $route] = self::PARENT_EVENTS[$event];
            $to = self::subscribed('parent', $familyId);
            if (!$to || ($event === 'approval' && !self::claim($childId, 'approval', now()->subMinutes(self::APPROVAL_GAP)))
                || ($event === 'together' && !self::claim($childId, 'call', now()->subMinutes(self::CALL_GAP)))) {
                return;
            }
            $name = DB::value('SELECT name FROM users WHERE id = ?', [$childId]);
            foreach ($to as $u) {
                Push::deliver((int) $u['id'], self::note("$icon $name", "$name $text.", $route, "$event-$childId"), 86400);
            }
        })->always();
    }

    // ================== Kepada anak ==================

    /** kod => [ayat selepas nama anak, laluan] */
    private const CHILD_EVENTS = [
        'message' => ['ada pesanan baharu untuk kamu 💌', 'child.messages'],
        'reply' => ['ada balasan daripada ayah atau ibu 💌', 'child.home'],
        'quran' => ['ada bacaan al-Quran baharu untuk kamu 📖', 'child.quran'],
        'hadith' => ['ada hadith baharu untuk kamu 🌟', 'child.hadith'],
        'task' => ['ada tugasan baharu untuk kamu 🔧', 'child.home'],
        'mission' => ['ada misi baharu untuk kamu 🎯', 'child.missions'],
        'badge' => ['kamu mendapat lencana! 🏅', 'child.badges'],
        'again' => ['ada tugasan yang perlu dibaiki sedikit. Kamu boleh! 💪', 'child.home'],
        'approved' => ['tugasan kamu sudah disahkan. Alhamdulillah! 🎉', 'child.home'],
        'mission_done' => ['misi kamu disahkan. Tahniah! 🎯', 'child.missions'],
        'shop' => ['permohonan ganjaran kamu sudah dijawab 🛍️', 'child.shop'],
        'playtime' => ['kamu mendapat masa bermain bersama! 🎁', 'child.together'],
        'together_parent' => ['ayah atau ibu mengajak kamu bermain bersama 🎮', 'child.together'],
        'together' => ['adik-beradik kamu mengajak bermain bersama 🎮', 'child.together'],
    ];

    /** @param int[] $childIds */
    public static function children(int $familyId, array $childIds, string $event): void
    {
        $childIds = array_map('intval', $childIds);
        defer(function () use ($familyId, $childIds, $event) {
            [$text, $route] = self::CHILD_EVENTS[$event];
            $hour = now()->hour;
            foreach (self::subscribed('child', $familyId) as $u) {
                if (in_array((int) $u['id'], $childIds, true) && !Boarding::current((int) $u['id'])
                    && (!in_array($event, ['together', 'together_parent'], true) || self::claim((int) $u['id'], 'together', now()->subMinutes(self::INVITE_GAP)))) {
                    Push::deliver((int) $u['id'], self::note('Ghiras Anak', "{$u['name']}, $text", $route, "$event-{$u['id']}", true)
                        + ['silent' => $hour >= self::NIGHT[0] || $hour < self::NIGHT[1]], 86400);
                }
            }
        })->always();
    }

    // ================== Peringatan harian (cron) ==================

    /** Dipanggil setiap beberapa minit oleh `ghiras:ingatan`. @return int bilangan peringatan dihantar */
    public static function remind(): int
    {
        Settings::set(null, 'reminder_ran_at', now()->toDateTimeString());
        DB::run('DELETE FROM sync_ops WHERE created_at < ?', [now()->subDays(60)]);
        $n = 0;
        foreach (['child', 'parent'] as $role) {
            foreach (self::subscribed($role) as $u) {
                $fid = (int) $u['family_id'];
                $uid = (int) $u['id'];
                if (!Settings::int($fid, "remind_$role") || !self::due((string) Settings::get($fid, "remind_{$role}_at")) || !self::claim($uid, 'daily', today())) {
                    continue;
                }
                $note = $role === 'child' ? self::childReminder($fid, $uid, $u['name']) : self::parentReminder($fid);
                $n += $note && Push::deliver($uid, $note, 3 * 3600) ? 1 : 0;
            }
        }
        return $n;
    }

    /** Peringatan harian berjalan? (cron dipasang dan berjalan dalam sejam yang lalu) */
    public static function running(): bool
    {
        return (string) Settings::get(null, 'reminder_ran_at') >= now()->subHour()->toDateTimeString();
    }

    private static function due(string $at): bool
    {
        $now = now();
        $time = today()->setTimeFromTimeString($at);
        return $now >= $time && $now < $time->copy()->addHours(self::LATE_HOURS);
    }

    private static function childReminder(int $fid, int $cid, string $name): ?array
    {
        if (Boarding::current($cid)) {
            return null;
        }
        $left = count(array_filter(Progress::dayItems($cid, today_str())['scheduled'],
            fn ($i) => in_array($i['status'], [null, 'rejected'], true) && $i['verification'] !== 'parent'));
        $tasks = count(QuranTasks::forChild($fid, $cid)['today']) + count(Hadiths::forChild($fid, $cid)['now']);
        $parts = array_filter([$left ? "$left amalan belum ditanda" : null, $tasks ? "$tasks tugasan bacaan menunggu" : null]);
        if ($parts) {
            return self::note('Ghiras Anak', "$name, " . implode(' dan ', $parts) . '. Jom lengkapkan! 🌱', 'child.activities', "daily-$cid", true);
        }
        return Muhasabah::notice($fid, $cid) === 'write'
            ? self::note('Ghiras Anak', "$name, jom muhasabah sekejap sebelum tidur 🌙", 'child.reflections', "daily-$cid", true) : null;
    }

    private static function parentReminder(int $fid): ?array
    {
        $parts = array_filter([
            'amalan' => Tracker::pendingCount($fid), 'bacaan al-Quran' => QuranTasks::waitingCount($fid), 'hadith' => Hadiths::waitingCount($fid),
            'tugasan pemulihan' => Recovery::waitingCount($fid), 'permohonan ganjaran' => Shop::waiting($fid)['pending'],
            'misi' => count(Missions::board($fid)['waiting']), 'permintaan berbual' => count(Feelings::waitingForTalk($fid)),
        ]);
        if (!$parts) {
            return null;
        }
        return self::note('🌱 Menunggu semakan anda', implode(', ', array_map(fn ($k, $v) => "$v $k", array_keys($parts), $parts)) . '.', 'parent.home', 'daily');
    }

    // ================== Bantuan ==================

    /** Ada telefon ibu bapa yang akan menerima notis? */
    public static function reachesParents(int $familyId): bool
    {
        return self::subscribed('parent', $familyId) !== [];
    }

    /** Pengguna aktif yang mempunyai sekurang-kurangnya satu peranti berdaftar. */
    private static function subscribed(string $role, ?int $familyId = null): array
    {
        return DB::all('SELECT DISTINCT u.id, u.name, fm.family_id FROM push_subscriptions p JOIN users u ON u.id = p.user_id AND u.is_active = 1
             JOIN family_members fm ON fm.user_id = u.id AND fm.family_id = p.family_id AND fm.role = ? JOIN families f ON f.id = fm.family_id AND f.is_active = 1'
            . ($familyId === null ? '' : ' WHERE fm.family_id = ?') . ' ORDER BY u.id', $familyId === null ? [$role] : [$role, $familyId]);
    }

    /** Tuntut hak menghantar notis ini: salah jika ia telah dihantar sejak masa yang diberi. */
    private static function claim(int $userId, string $mark, \DateTimeInterface $since): bool
    {
        return DB::run('INSERT INTO notice_marks (user_id, mark, sent_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE sent_at = IF(sent_at < ?, VALUES(sent_at), sent_at)', [$userId, $mark, now(), $since]) > 0;
    }

    private static function note(string $title, string $body, string $route, string $tag, bool $kids = false): array
    {
        return ['title' => $title, 'body' => $body, 'url' => ltrim(route($route, [], false), '/'), 'tag' => $tag, 'kids' => $kids];
    }

    /** Notis percubaan ke peranti ini sahaja. */
    public static function test(int $userId, string $endpoint, bool $kids): bool
    {
        return Push::deliver($userId, self::note($kids ? 'Ghiras Anak' : 'Ghiras', 'Notifikasi berfungsi. Alhamdulillah! 🌱', $kids ? 'child.home' : 'parent.home', 'test', $kids), 300, $endpoint) > 0;
    }
}
