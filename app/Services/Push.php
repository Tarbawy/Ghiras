<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Sql as DB;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Web Push: langganan peranti dan penghantaran. Kandungan notis ditentukan oleh Notices.
 * Kunci VAPID dijana sendiri pada kali pertama (tiada SSH diperlukan) dan kunci peribadinya disulitkan dalam jadual settings.
 */
class Push
{
    /** Hos perkhidmatan notifikasi pelayar. Alamat lain ditolak supaya pelayan tidak boleh disuruh menghubungi hos sembarangan. */
    private const HOSTS = ['fcm.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com'];
    private const MAX_DEVICES = 10;

    // ================== Kunci ==================

    /** @return array{publicKey:string,privateKey:string} */
    private static function keys(): array
    {
        $saved = Settings::get(null, 'push_keys');
        if ($saved) {
            try {
                return json_decode(Crypt::decryptString($saved), true, flags: JSON_THROW_ON_ERROR);
            } catch (DecryptException) {
                // APP_KEY telah ditukar: kunci lama tidak boleh digunakan, jadi peranti perlu melanggan semula (automatik apabila app dibuka)
                DB::run('DELETE FROM push_subscriptions');
            }
        }
        // Kunci pangkalan data supaya dua permintaan serentak tidak menjana dua pasang kunci
        DB::value("SELECT GET_LOCK('ghiras_push_keys', 5)");
        try {
            $other = DB::value("SELECT svalue FROM settings WHERE family_id IS NULL AND skey = 'push_keys'");
            if ($other && $other !== $saved) {
                Settings::flush();
                return json_decode(Crypt::decryptString($other), true, flags: JSON_THROW_ON_ERROR);
            }
            $keys = VAPID::createVapidKeys();
            Settings::set(null, 'push_keys', Crypt::encryptString(json_encode($keys)));
            return $keys;
        } finally {
            DB::value("SELECT RELEASE_LOCK('ghiras_push_keys')");
        }
    }

    public static function publicKey(): string
    {
        return self::keys()['publicKey'];
    }

    // ================== Langganan ==================

    private static function validEndpoint(string $url): bool
    {
        $p = parse_url($url);
        $host = strtolower($p['host'] ?? '');
        if (($p['scheme'] ?? '') !== 'https' || isset($p['port']) || isset($p['user'])) {
            return false;
        }
        foreach (self::HOSTS as $h) {
            if ($host === $h || str_ends_with($host, ".$h")) {
                return true;
            }
        }
        return false;
    }

    public static function subscribe(int $familyId, int $userId, string $endpoint, string $p256dh, string $auth): void
    {
        $bytes = fn (string $s) => strlen((string) base64_decode(strtr($s, '-_', '+/'), true));
        if (!self::validEndpoint($endpoint) || $bytes($p256dh) !== 65 || $bytes($auth) !== 16) {
            throw new RuntimeException('Pelayar ini tidak dapat menerima notifikasi daripada Ghiras.');
        }
        DB::run('INSERT INTO push_subscriptions (family_id, user_id, endpoint, endpoint_hash, p256dh, auth, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE family_id = VALUES(family_id), p256dh = VALUES(p256dh), auth = VALUES(auth), updated_at = VALUES(updated_at)',
            [$familyId, $userId, $endpoint, hash('sha256', $endpoint), $p256dh, $auth, now(), now()]);
        // Peranti paling lama tidak digunakan digugurkan
        foreach (array_slice(DB::all('SELECT id FROM push_subscriptions WHERE user_id = ? ORDER BY updated_at DESC, id DESC', [$userId]), self::MAX_DEVICES) as $old) {
            DB::run('DELETE FROM push_subscriptions WHERE id = ?', [$old['id']]);
        }
    }

    public static function unsubscribe(int $userId, string $endpoint): void
    {
        DB::run('DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint_hash = ?', [$userId, hash('sha256', $endpoint)]);
    }

    // ================== Penghantaran ==================

    /**
     * Hantar satu notis kepada semua peranti pengguna ini.
     * @param array{title:string,body:string,url:string,tag:string,kids?:bool,silent?:bool} $note url relatif kepada akar aplikasi
     * @return int bilangan peranti yang menerimanya
     */
    public static function deliver(int $userId, array $note, int $ttl, ?string $endpoint = null): int
    {
        $subs = DB::all('SELECT p.* FROM push_subscriptions p JOIN users u ON u.id = p.user_id AND u.is_active = 1
             JOIN families f ON f.id = p.family_id AND f.is_active = 1 WHERE p.user_id = ?' . ($endpoint === null ? '' : ' AND p.endpoint_hash = ?'),
            $endpoint === null ? [$userId] : [$userId, hash('sha256', $endpoint)]);
        if (!$subs) {
            return 0;
        }
        $ok = 0;
        foreach (app(self::class)->send($subs, json_encode($note, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), [
            'TTL' => $ttl, 'urgency' => empty($note['silent']) ? 'high' : 'low', 'topic' => substr(hash('sha256', $note['tag']), 0, 32),
        ]) as $id => $status) {
            if ($status === true) {
                $ok++;
            } elseif (in_array($status, [404, 410], true)) {
                DB::run('DELETE FROM push_subscriptions WHERE id = ?', [$id]); // app dibuang atau kebenaran ditarik balik
            } else {
                Log::warning('Notifikasi gagal dihantar', ['langganan' => $id, 'sebab' => $status]);
            }
        }
        return $ok;
    }

    /**
     * Penghantaran sebenar melalui perkhidmatan pelayar; digantikan dalam ujian.
     * @return array<int,true|int|string> id langganan => true, kod HTTP atau sebab kegagalan
     */
    public function send(array $subs, string $payload, array $options): array
    {
        $http = new HttpFactory();
        // Dengan logger, perpustakaan ini tidak membangkitkan ralat PHP apabila sambungan GMP/BCMath tiada (hosting kongsi)
        $push = new WebPush(['VAPID' => self::keys() + ['subject' => config('ghiras.push_subject')]], $options,
            new Client(['timeout' => 8, 'connect_timeout' => 4, 'http_errors' => false, 'allow_redirects' => false]), $http, $http, null, new NullLogger());
        $push->setReuseVAPIDHeaders(true);
        $out = [];
        foreach ($subs as $s) {
            try {
                $r = $push->sendOneNotification(new Subscription($s['endpoint'], $s['p256dh'], $s['auth'], 'aes128gcm'), $payload);
                $out[$s['id']] = $r->isSuccess() ? true : ($r->getResponse()?->getStatusCode() ?? $r->getReason());
            } catch (\Throwable $e) {
                $out[$s['id']] = $e->getMessage();
            }
        }
        return $out;
    }
}
