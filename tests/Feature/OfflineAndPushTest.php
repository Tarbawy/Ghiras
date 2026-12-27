<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Boarding;
use App\Services\FamilyService;
use App\Services\Notices;
use App\Services\Progress;
use App\Services\Push;
use App\Services\QuranTasks;
use App\Services\Settings;
use App\Services\Tracker;
use App\Support\Sql;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Fasa 4: rekod tanpa internet dan notifikasi telefon. */
class OfflineAndPushTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private int $fid;
    private int $pid;
    private int $ali;
    private int $siti;
    /** @var object{sent:array,reply:mixed} */
    private object $push;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flush();
        Storage::fake('local');
        $this->travelTo(today()->setTime(12, 0));
        $r = FamilyService::create('Keluarga Ujian', 'Ayah', 'ayah@contoh.my', 'rahsia123', 'ayah');
        [$this->fid, $this->pid] = [$r['family_id'], $r['user_id']];
        $this->ali = $this->child($this->fid, 'Ali');
        $this->siti = $this->child($this->fid, 'Siti');
        $this->push = new class extends Push {
            public array $sent = [];
            public mixed $reply = true;

            public function send(array $subs, string $payload, array $options): array
            {
                foreach ($subs as $s) {
                    $this->sent[] = ['user' => (int) $s['user_id'], 'options' => $options] + json_decode($payload, true);
                }
                return array_fill_keys(array_column($subs, 'id'), $this->reply);
            }
        };
        $this->app->instance(Push::class, $this->push);
    }

    private function child(int $fid, string $name): int
    {
        $id = Sql::insert('users', ['name' => $name, 'username' => strtolower($name)]);
        Sql::insert('family_members', ['family_id' => $fid, 'user_id' => $id, 'role' => 'child', 'relation' => 'anak']);
        Sql::insert('child_profiles', ['user_id' => $id, 'family_id' => $fid]);
        return $id;
    }

    private function activity(string $name, array $set = [], ?int $child = null): int
    {
        $id = (int) DB::table('activities')->where('family_id', $this->fid)->where('name', $name)->value('id');
        $this->assertGreaterThan(0, $id);
        DB::table('activities')->where('id', $id)->update($set + ['verification' => 'self', 'details_required' => 0, 'photo_mode' => 'off']);
        Sql::insert('activity_assignments', ['family_id' => $this->fid, 'activity_id' => $id, 'child_id' => $child ?? $this->ali, 'created_at' => now()->subDays(40)]);
        return $id;
    }

    private function asParent(): static
    {
        return $this->actingAs(User::find($this->pid))->withSession(['fid' => $this->fid, 'role' => 'parent']);
    }

    private function asChild(int $id): static
    {
        return $this->actingAs(User::find($id))->withSession(['fid' => $this->fid, 'role' => 'child']);
    }

    private function device(int $user, string $name = 'a'): string
    {
        $url = "https://fcm.googleapis.com/fcm/send/$name";
        Push::subscribe($this->fid, $user, $url, rtrim(strtr(base64_encode("\x04" . str_repeat('k', 64)), '+/', '-_'), '='), rtrim(strtr(base64_encode(str_repeat('a', 16)), '+/', '-_'), '='));
        return $url;
    }

    private function sentTo(int $user): array
    {
        return array_column(array_filter($this->push->sent, fn ($n) => $n['user'] === $user), 'body');
    }

    // ================== Rekod tanpa internet ==================

    public function test_same_record_sent_twice_counts_once(): void
    {
        $act = $this->activity('Solat Subuh', ['kind' => 'repeatable', 'per_unit' => 0, 'points' => 10]);
        $rec = ['activity_id' => $act, 'date' => today_str(), 'mode' => 'done', 'op' => (string) Str::uuid(), 'child' => $this->ali, 'made_on' => today_str()];
        foreach ([1, 2] as $_) {
            $this->asChild($this->ali)->postJson('/anak/rekod', $rec)->assertOk()->assertJson(['ok' => true, 'status' => 'done']);
        }
        $this->assertSame(1, DB::table('activity_logs')->count());
        $this->assertSame(1, DB::table('activity_logs')->where('activity_id', $act)->count());
        $this->postJson('/anak/rekod', ['op' => (string) Str::uuid()] + $rec)->assertOk();
        $this->assertSame(2, DB::table('activity_logs')->count());
    }

    public function test_record_of_a_sibling_on_a_shared_device_is_refused_and_can_be_sent_later(): void
    {
        $act = $this->activity('Solat Subuh');
        $rec = ['activity_id' => $act, 'date' => today_str(), 'mode' => 'done', 'op' => (string) Str::uuid(), 'child' => $this->ali, 'made_on' => today_str()];
        $this->asChild($this->siti)->postJson('/anak/rekod', $rec)->assertStatus(409);
        $this->assertSame(0, DB::table('activity_logs')->count());
        $this->asChild($this->ali)->postJson('/anak/rekod', $rec)->assertOk();
        $this->assertSame($this->ali, (int) DB::table('activity_logs')->value('child_id'));
    }

    public function test_late_sync_uses_the_day_it_was_marked(): void
    {
        $act = $this->activity('Solat Subuh');
        $ago = fn (int $d) => date('Y-m-d', strtotime("-$d days"));
        $send = fn (string $date, ?string $made) => $this->asChild($this->ali)->postJson('/anak/rekod', ['activity_id' => $act, 'date' => $date, 'mode' => 'done',
            'op' => (string) Str::uuid(), 'child' => $this->ali] + ($made ? ['made_on' => $made] : []));
        $send($ago(3), null)->assertStatus(422);            // tanpa bukti ditanda awal: had biasa (1 hari)
        $send($ago(3), $ago(3))->assertOk();
        $send($ago(4), $ago(3))->assertOk();                // ditanda sehari lewat, masih dalam had
        $send($ago(5), $ago(3))->assertStatus(422);
        $send($ago(8), $ago(8))->assertStatus(422);         // disimpan terlalu lama
        $send(date('Y-m-d', strtotime('+1 day')), date('Y-m-d', strtotime('+1 day')))->assertStatus(422);
        $send(today_str(), $ago(1))->assertOk();            // zon masa telefon di belakang pelayan
        $send(today_str(), date('Y-m-d', strtotime('+1 day')))->assertOk(); // dan di hadapan
        $this->assertSame(3, DB::table('activity_logs')->count());
        $this->assertSame(4, DB::table('sync_ops')->count());
    }

    public function test_entry_form_with_note_syncs_once_and_reports_errors_as_json(): void
    {
        $act = $this->activity('Solat Subuh', ['photo_mode' => 'optional']);
        $img = imagecreatetruecolor(20, 20);
        $path = tempnam(sys_get_temp_dir(), 'g') . '.jpg';
        imagejpeg($img, $path);
        $op = (string) Str::uuid();
        foreach ([1, 2] as $_) {
            $this->asChild($this->ali)->post("/anak/amalan/$act", ['date' => today_str(), 'note' => 'Di masjid', 'photo' => new UploadedFile($path, 'g.jpg', 'image/jpeg', null, true),
                'op' => $op, 'child' => $this->ali, 'made_on' => today_str()], ['Accept' => 'application/json'])->assertOk()->assertJson(['ok' => true]);
        }
        $this->assertSame('Di masjid', DB::table('activity_logs')->value('note'));
        $this->assertCount(1, Storage::disk('local')->allFiles());
        Tracker::parentSet($this->fid, $this->pid, $this->ali, $act, today_str(), 'done');
        $this->asChild($this->ali)->post("/anak/amalan/$act", ['date' => today_str(), 'op' => (string) Str::uuid(), 'child' => $this->ali], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonStructure(['error']);
    }

    public function test_offline_pack_hides_reasons_and_is_only_for_the_child(): void
    {
        $a = $this->activity('Solat Subuh');
        $b = $this->activity('Solat Zuhur');
        Tracker::parentSet($this->fid, $this->pid, $this->ali, $b, today_str(), 'excused');
        $r = $this->asChild($this->ali)->getJson('/anak/segerak')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringNotContainsString('excused', $r->getContent());
        $today = collect($r->json('days')[today_str()])->keyBy('id');
        $this->assertSame(['tick', null], [$today[$a]['mode'], $today[$a]['status']]);
        $this->assertSame(['lock', 'locked'], [$today[$b]['mode'], $today[$b]['status']]);
        $this->assertCount(8, $r->json('days')); // semalam, hari ini dan enam hari akan datang
        $this->assertArrayNotHasKey('days', $this->getJson('/anak/segerak?ringkas=1')->assertOk()->json());
        // Ibu bapa, termasuk dalam mod lihat paparan anak, tidak mendapat bekalan ini
        $this->asParent()->getJson('/anak/segerak')->assertForbidden();
        $this->withSession(['fid' => $this->fid, 'role' => 'parent', 'view_child' => $this->ali])->getJson('/anak/segerak')->assertForbidden();
        $this->get('/anak')->assertOk()->assertDontSee('ghiras-child')->assertDontSee('data-push');
        // Rangka skrin luar talian tidak mengandungi data
        $this->asChild($this->ali)->get('/anak/luar-talian')->assertOk()->assertDontSee('Ali');
        $this->get('/anak')->assertSee('name="ghiras-child" content="' . $this->ali . '"', false);
    }

    // ================== Langganan ==================

    public function test_subscribe_validates_push_service_and_is_per_user(): void
    {
        $key = $this->asParent()->getJson('/notifikasi')->assertOk()->json('key');
        $this->assertSame(65, strlen(base64_decode(strtr($key, '-_', '+/'))));
        Settings::flush();
        $this->assertSame($key, Push::publicKey());
        $this->assertStringNotContainsString($key, (string) DB::table('settings')->where('skey', 'push_keys')->value('svalue')); // disulitkan
        $good = ['endpoint' => 'https://web.push.apple.com/abc', 'p256dh' => base64_encode("\x04" . str_repeat('k', 64)), 'auth' => base64_encode(str_repeat('a', 16))];
        foreach (['http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://evilfcm.googleapis.com.contoh.my/x', 'https://fcm.googleapis.com:8080/x', 'https://a@fcm.googleapis.com/x'] as $bad) {
            $this->postJson('/notifikasi', ['endpoint' => $bad] + $good)->assertStatus(422);
        }
        $this->postJson('/notifikasi', ['auth' => 'pendek'] + $good)->assertStatus(422);
        $this->postJson('/notifikasi', $good)->assertOk();
        $this->postJson('/notifikasi', $good)->assertOk();
        $this->asChild($this->ali)->postJson('/notifikasi', $good)->assertOk(); // tablet kongsi
        $this->assertSame(2, DB::table('push_subscriptions')->count());
        $this->postJson('/notifikasi/uji', ['endpoint' => $good['endpoint']])->assertOk();
        $this->assertSame([$this->ali], array_column($this->push->sent, 'user'));
        $this->postJson('/notifikasi/padam', ['endpoint' => $good['endpoint']])->assertOk();
        $this->assertSame([$this->pid], DB::table('push_subscriptions')->pluck('user_id')->all());
        $this->asParent()->post('/keluar', ['peranti' => $good['endpoint']]);
        $this->assertSame(0, DB::table('push_subscriptions')->count());
        $this->getJson('/notifikasi')->assertUnauthorized();
    }

    public function test_expired_device_is_removed_but_temporary_failure_is_not(): void
    {
        $url = $this->device($this->pid);
        $this->push->reply = 500;
        $this->assertFalse(Notices::test($this->pid, $url, false));
        $this->assertSame(1, DB::table('push_subscriptions')->count());
        $this->push->reply = 410;
        Notices::test($this->pid, $url, false);
        $this->assertSame(0, DB::table('push_subscriptions')->count());
    }

    // ================== Notis ==================

    public function test_parents_are_told_once_for_a_batch_of_approvals(): void
    {
        $this->device($this->pid);
        foreach (['Solat Subuh', 'Solat Zuhur'] as $n) {
            $act = $this->activity($n, ['verification' => 'approval']);
            $this->asChild($this->ali)->postJson('/anak/rekod', ['activity_id' => $act, 'date' => today_str(), 'mode' => 'done'])->assertOk()->assertJson(['status' => 'pending']);
        }
        $this->assertSame(['Ali menanda amalan yang perlu disahkan.'], $this->sentTo($this->pid));
        $this->assertSame('ibubapa/pengesahan', $this->push->sent[0]['url']);
        $this->travel(31)->minutes();
        $act = $this->activity('Solat Asar', ['verification' => 'approval']);
        $this->asChild($this->ali)->postJson('/anak/rekod', ['activity_id' => $act, 'date' => today_str(), 'mode' => 'done']);
        $this->assertCount(2, $this->push->sent);
    }

    public function test_child_notices_hide_content_and_stop_while_boarding(): void
    {
        $this->device($this->ali);
        $this->device($this->siti);
        $this->asParent()->post('/ibubapa/pesanan', ['children' => [$this->ali], 'kind' => 'nasihat', 'body' => 'Rahsia kita berdua'])->assertSessionHas('success');
        $this->assertSame(['Ali, ada pesanan baharu untuk kamu 💌'], $this->sentTo($this->ali));
        $this->assertSame([], $this->sentTo($this->siti));
        $this->assertFalse($this->push->sent[0]['silent']);
        $this->assertStringNotContainsString('Rahsia', json_encode($this->push->sent));
        // Waktu tidur: tanpa bunyi
        $this->travelTo(today()->setTime(23, 0));
        $this->asParent()->post('/ibubapa/pesanan', ['children' => [$this->ali], 'kind' => 'doa', 'body' => 'Selamat malam']);
        $this->assertTrue($this->push->sent[1]['silent']);
        // Asrama: tiada notis langsung
        $act = $this->activity('Solat Subuh');
        Boarding::savePeriod($this->fid, $this->pid, $this->ali, ['starts_on' => today_str(), 'ends_on' => date('Y-m-d', strtotime('+6 days')), 'with_lines' => 0], [$act => 1]);
        $this->asParent()->post('/ibubapa/pesanan', ['children' => [$this->ali, $this->siti], 'kind' => 'doa', 'body' => 'Semoga sihat']);
        $this->assertCount(2, $this->sentTo($this->ali));
        $this->assertCount(1, $this->sentTo($this->siti));
    }

    public function test_talk_request_is_told_without_the_feeling(): void
    {
        $this->device($this->pid);
        foreach ([1, 2] as $_) {
            $this->asChild($this->ali)->post('/anak/perasaan', ['mood' => 'sedih', 'note' => 'Kawan ejek saya', 'wants_talk' => 1])->assertSessionHas('success');
        }
        $this->assertSame(['Ali mahu berbual dengan ayah atau ibu.'], $this->sentTo($this->pid));
    }

    public function test_quran_task_notifies_both_ways_but_future_task_waits(): void
    {
        $this->device($this->pid);
        $this->device($this->ali);
        $give = fn (string $on) => $this->asParent()->post('/ibubapa/bacaan/baru', ['surah' => 112, 'from_ayah' => 1, 'to_ayah' => 4, 'read_on' => $on, 'record_mode' => 'off', 'points' => 10, 'children' => [$this->ali]])->assertSessionHas('success');
        $give(date('Y-m-d', strtotime('+2 days')));
        $this->assertSame([], $this->push->sent);
        $give(today_str());
        $id = QuranTasks::forChild($this->fid, $this->ali)['today'][0]['id'];
        $this->asChild($this->ali)->post("/anak/bacaan/$id")->assertSessionHas('success');
        $this->asParent()->post("/ibubapa/bacaan/$id", ['action' => 'approve'])->assertSessionHas('success');
        $this->assertSame(['Ali, ada bacaan al-Quran baharu untuk kamu 📖', 'Ali, tugasan kamu sudah disahkan. Alhamdulillah! 🎉'], $this->sentTo($this->ali));
        $this->assertSame(['Ali menghantar bacaan al-Quran untuk disemak.'], $this->sentTo($this->pid));
    }

    // ================== Peringatan malam ==================

    public function test_daily_reminders_follow_the_clock_and_go_once(): void
    {
        $this->device($this->pid);
        $this->device($this->ali);
        $this->device($this->siti);
        $a = $this->activity('Solat Subuh');
        $this->activity('Solat Zuhur');
        $this->activity('Solat Asar', ['verification' => 'approval']);
        Tracker::childRecord($this->fid, $this->ali, $a, today_str(), 'done');
        Settings::set($this->fid, 'muhasabah_reminder', '0');
        $this->assertFalse(Notices::running());
        $this->artisan('ghiras:ingatan')->assertOk();
        $this->assertTrue(Notices::running());
        $this->assertSame([], $this->push->sent);
        $this->travelTo(today()->setTime(20, 31));
        $this->artisan('ghiras:ingatan');
        $this->travel(5)->minutes();
        $this->artisan('ghiras:ingatan');
        $this->assertSame(['Ali, 2 amalan belum ditanda. Jom lengkapkan! 🌱'], $this->sentTo($this->ali));
        $this->assertSame([], $this->sentTo($this->siti)); // tiada amalan ditetapkan
        // Ringkasan ibu bapa
        Tracker::childRecord($this->fid, $this->ali, (int) DB::table('activities')->where('name', 'Solat Asar')->where('family_id', $this->fid)->value('id'), today_str(), 'done');
        $this->travelTo(today()->setTime(21, 40));
        $this->artisan('ghiras:ingatan');
        $this->assertSame(['1 amalan.'], $this->sentTo($this->pid));
        // Terlepas lebih dua jam: tidak dihantar
        $this->travelTo(today()->addDay()->setTime(22, 45));
        $this->artisan('ghiras:ingatan');
        $this->assertCount(1, $this->sentTo($this->ali));
    }

    public function test_reminder_settings_and_boarding(): void
    {
        $this->device($this->ali);
        $act = $this->activity('Solat Subuh');
        $this->asParent()->post('/ibubapa/tetapan/peringatan', ['remind_child' => 1, 'remind_child_at' => '23:00', 'remind_parent_at' => '21:00'])->assertSessionHasErrors('remind_child_at');
        $this->post('/ibubapa/tetapan/peringatan', ['remind_child' => 1, 'remind_child_at' => '19:15', 'remind_parent_at' => '21:00'])->assertSessionHasNoErrors();
        $this->assertSame(['19:15', '0'], [Settings::get($this->fid, 'remind_child_at'), Settings::get($this->fid, 'remind_parent')]);
        $this->get('/ibubapa/tetapan')->assertOk()->assertSee('Peringatan malam belum berjalan');
        Boarding::savePeriod($this->fid, $this->pid, $this->ali, ['starts_on' => today_str(), 'ends_on' => date('Y-m-d', strtotime('+6 days')), 'with_lines' => 0], [$act => 1]);
        $this->travelTo(today()->setTime(19, 20));
        $this->artisan('ghiras:ingatan');
        $this->assertSame([], $this->push->sent);
        $this->assertSame(null, Progress::day($this->ali, today_str())['pct']);
    }

    /** Pramuat melalui cache pelayar menyimpan CSS lama sebagai versi baharu, dan satu fail yang hilang menggagalkan pemasangan. */
    public function test_service_worker_precaches_existing_files_past_the_browser_cache(): void
    {
        $sw = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString("cache: 'reload'", $sw);
        preg_match_all("#^  '((?:assets|icons)/[^']+)',#m", $sw, $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $file) {
            $this->assertFileExists(public_path($file));
        }
    }
}
