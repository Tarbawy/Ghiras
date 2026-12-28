<?php

namespace Tests\Feature;

use App\Services\Progress;
use App\Services\Settings;
use App\Services\Tracker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Ujian aliran utama Fasa 1. Memerlukan MariaDB/MySQL (pangkalan data ghiras_test).
 */
class GhirasFlowTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flush();
    }

    private function registerFamily(string $email = 'ayah@contoh.my', string $family = 'Keluarga Ujian'): array
    {
        $this->post('/daftar', [
            'family' => $family, 'name' => 'Ayah', 'email' => $email, 'relation' => 'ayah',
            'password' => 'rahsia123', 'password_confirmation' => 'rahsia123',
        ])->assertRedirect(route('parent.children.create'));
        $fid = DB::table('families')->where('name', $family)->value('id');
        return ['fid' => $fid, 'code' => DB::table('families')->where('id', $fid)->value('code')];
    }

    private function addChild(string $name = 'Abdullah', string $username = 'abdullah'): int
    {
        $this->post('/ibubapa/anak/baru', [
            'name' => $name, 'username' => $username, 'pin' => '1234', 'gender' => 'L',
            'birth_date' => '2015-05-01', 'avatar' => '👦', 'assign_defaults' => '1',
        ])->assertSessionHasNoErrors();
        return (int) DB::table('users')->where('username', $username)->orderByDesc('id')->value('id');
    }

    private function activityId(int $fid, string $name): int
    {
        return (int) DB::table('activities')->where('family_id', $fid)->where('name', $name)->value('id');
    }

    public function test_install_page_creates_admin_when_none_exists(): void
    {
        $this->get('/')->assertRedirect(route('install'));
        $this->get('/pasang')->assertOk()->assertSee('Cipta akaun pentadbir');
        $this->post('/pasang', [
            'name' => 'Dr. Ahmad', 'email' => 'admin@contoh.my', 'password' => 'rahsia123',
            'password_confirmation' => 'rahsia123', 'family' => 'Keluarga Ahmad', 'relation' => 'ayah',
        ])->assertRedirect(route('parent.children.create'));
        $this->assertDatabaseHas('users', ['email' => 'admin@contoh.my', 'system_role' => 'admin']);
        $this->get('/admin')->assertOk()->assertSee('Keluarga Ahmad');
        // Pemasang tertutup selepas pentadbir wujud
        $this->post('/logout');
        $this->get('/pasang')->assertRedirect(route('login'));
    }

    public function test_register_family_copies_templates_and_dashboard_loads(): void
    {
        $f = $this->registerFamily();
        $this->assertSame(9, DB::table('domains')->where('family_id', $f['fid'])->count());
        $this->assertGreaterThan(20, DB::table('activities')->where('family_id', $f['fid'])->count());
        $this->get('/ibubapa')->assertOk()->assertSee('Assalamualaikum, Ayah');
        foreach (['/ibubapa/anak', '/ibubapa/amalan', '/ibubapa/pengesahan', '/ibubapa/markah', '/ibubapa/tetapan', '/ibubapa/amalan/baru'] as $u) {
            $this->get($u)->assertOk();
        }
    }

    public function test_child_records_self_report_and_earns_points_and_daily_bonus(): void
    {
        $f = $this->registerFamily();
        $cid = $this->addChild();
        $this->get("/ibubapa/anak/$cid")->assertOk()->assertSee('Abdullah');
        $this->get("/ibubapa/anak/$cid/amalan")->assertOk();

        // Hanya dua amalan aktif supaya bonus harian mudah diuji
        $subuh = $this->activityId($f['fid'], 'Solat Subuh');
        $quran = $this->activityId($f['fid'], 'Membaca al-Quran');
        DB::table('activity_assignments')->where('child_id', $cid)->whereNotIn('activity_id', [$subuh, $quran])->update(['is_active' => 0]);
        DB::table('activity_assignments')->where('child_id', $cid)->where('activity_id', $quran)->update(['target_qty' => 2]);

        // Anak log masuk dengan kod keluarga + PIN
        $this->post('/keluar');
        $this->post('/masuk/anak', ['code' => $f['code'], 'username' => 'abdullah', 'pin' => '0000'])->assertSessionHas('danger');
        $this->post('/masuk/anak', ['code' => strtolower($f['code']), 'username' => 'Abdullah', 'pin' => '1234'])->assertRedirect(route('child.home'));
        $this->get('/anak')->assertOk()->assertSee('Assalamualaikum, Abdullah');
        foreach (['/anak/amalan', '/anak/kebun', '/anak/saya'] as $u) {
            $this->get($u)->assertOk();
        }
        // Anak tidak boleh akses halaman ibu bapa
        $this->get('/ibubapa')->assertRedirect(route('child.home'));

        // Borang al-Quran diuji berasingan (ChildModulesTest); di sini amalan ditanda dengan sekali tekan
        DB::table('activities')->where('id', $quran)->update(['details_required' => 0]);

        $today = date('Y-m-d');
        $this->postJson('/anak/rekod', ['activity_id' => $subuh, 'date' => $today, 'mode' => 'done'])
            ->assertOk()->assertJson(['ok' => true, 'status' => 'done']);
        $this->assertSame(['xp' => 10, 'gp' => 10], Progress::totals($cid));

        // Membaca 1 halaman daripada sasaran 2 → sebahagian (5 mata)
        $this->postJson('/anak/rekod', ['activity_id' => $quran, 'date' => $today, 'mode' => 'done', 'qty' => 1])
            ->assertJson(['status' => 'partial']);
        $this->assertSame(15, Progress::totals($cid)['xp']);

        // Kemas kini kepada 3 halaman → selesai, 15 mata + bonus harian 20
        $this->postJson('/anak/rekod', ['activity_id' => $quran, 'date' => $today, 'mode' => 'done', 'qty' => 3])
            ->assertJson(['status' => 'done', 'pct' => 100]);
        $this->assertSame(10 + 15 + 20, Progress::totals($cid)['xp']);

        // Batal → bonus dan mata ditarik balik melalui transaksi delta
        $this->postJson('/anak/rekod', ['activity_id' => $subuh, 'date' => $today, 'mode' => 'undo'])->assertJson(['status' => null]);
        $this->assertSame(15, Progress::totals($cid)['xp']);

        // Tarikh terlalu awal ditolak
        $this->postJson('/anak/rekod', ['activity_id' => $subuh, 'date' => date('Y-m-d', strtotime('-5 days')), 'mode' => 'done'])->assertStatus(422);
    }

    public function test_approval_flow_and_parent_entry_only(): void
    {
        $f = $this->registerFamily();
        $cid = $this->addChild();
        $hafazan = $this->activityId($f['fid'], 'Menghafaz al-Quran');   // approval, per unit
        $tidur = $this->activityId($f['fid'], 'Tidur awal');             // parent only
        $today = date('Y-m-d');
        DB::table('activities')->where('id', $hafazan)->update(['details_required' => 0]);
        $this->actingAsChild($cid, $f['fid']);

        $this->postJson('/anak/rekod', ['activity_id' => $hafazan, 'date' => $today, 'mode' => 'done', 'qty' => 3])
            ->assertJson(['status' => 'pending']);
        $this->assertSame(0, Progress::totals($cid)['xp']);
        $this->postJson('/anak/rekod', ['activity_id' => $tidur, 'date' => $today, 'mode' => 'done'])->assertStatus(422);

        $this->actingAsParent($f['fid']);
        $this->get('/ibubapa/pengesahan')->assertOk()->assertSee('Menghafaz al-Quran');
        $logId = DB::table('activity_logs')->where('child_id', $cid)->where('status', 'pending')->value('id');
        $this->post('/ibubapa/pengesahan', ['ids' => [$logId], 'action' => 'approve'])->assertSessionHas('success');
        $this->assertSame(15, Progress::totals($cid)['xp']); // 3 ayat × 5
        $this->assertSame(0, Tracker::pendingCount($f['fid']));

        // Ibu bapa tanda uzur → dikecualikan daripada peratus
        $this->post("/ibubapa/anak/$cid/uzur", ['date' => $today])->assertSessionHas('success');
        $day = Progress::day($cid, $today);
        $this->assertSame($day['done'], $day['applicable']);
    }

    public function test_parent_decides_one_item_from_the_full_approval_list(): void
    {
        $f = $this->registerFamily();
        $cid = $this->addChild();
        $acts = [$this->activityId($f['fid'], 'Menghafaz al-Quran'), $this->activityId($f['fid'], 'Membaca al-Quran')];
        DB::table('activities')->whereIn('id', $acts)->update(['details_required' => 0, 'verification' => 'approval']);
        $this->actingAsChild($cid, $f['fid']);
        foreach ($acts as $a) {
            $this->postJson('/anak/rekod', ['activity_id' => $a, 'date' => date('Y-m-d'), 'mode' => 'done', 'qty' => 1])->assertJson(['status' => 'pending']);
        }
        [$one, $two] = DB::table('activity_logs')->where('child_id', $cid)->where('status', 'pending')->orderBy('id')->pluck('id')->all();

        $this->actingAsParent($f['fid']);
        $this->get('/ibubapa/pengesahan')->assertOk()
            ->assertSee('id="amalan-' . $one . '"', false)
            ->assertSee('<input type="hidden" name="ids[]" value="' . $one . '">', false)
            ->assertSee('<input type="hidden" name="next" value="' . $two . '">', false)
            ->assertDontSee('g-sticky-actions', false);

        // Hanya item yang ditekan berubah, dan skrin kembali ke item berikutnya
        $this->from('/ibubapa/pengesahan')->post('/ibubapa/pengesahan', ['ids' => [$one], 'action' => 'approve', 'next' => $two])
            ->assertSessionHas('success')->assertRedirect('/ibubapa/pengesahan#amalan-' . $two);
        $this->assertSame('pending', DB::table('activity_logs')->where('id', $two)->value('status'));
        $this->assertNotSame('pending', DB::table('activity_logs')->where('id', $one)->value('status'));

        $this->from('/ibubapa/pengesahan')->post('/ibubapa/pengesahan', ['ids' => [$two], 'action' => 'reject'])->assertRedirect('/ibubapa/pengesahan');
        $this->assertSame('rejected', DB::table('activity_logs')->where('id', $two)->value('status'));
    }

    public function test_deductions_disabled_by_default_and_never_negative_with_restore(): void
    {
        $f = $this->registerFamily();
        $cid = $this->addChild();
        $this->post('/ibubapa/markah', ['children' => [$cid], 'points' => 15, 'reason' => 'Membantu tanpa disuruh', 'type' => 'bonus'])->assertSessionHas('success');
        $this->assertSame(['xp' => 15, 'gp' => 15], Progress::totals($cid));

        $this->post('/ibubapa/markah', ['children' => [$cid], 'points' => 5, 'reason' => 'Bercakap kasar', 'type' => 'deduction'])->assertSessionHas('danger');
        Settings::set($f['fid'], 'deductions_enabled', '1');
        $this->post('/ibubapa/markah', ['children' => [$cid], 'points' => 50, 'reason' => 'Bercakap kasar', 'type' => 'deduction'])->assertSessionHas('success');
        $this->assertSame(['xp' => 15, 'gp' => 0], Progress::totals($cid)); // XP kekal, GP tidak negatif

        $tx = DB::table('point_transactions')->where('source', 'deduction')->value('id');
        $this->post("/ibubapa/markah/$tx/pulih")->assertSessionHas('success');
        $this->assertSame(15, Progress::totals($cid)['gp']);
        $this->post("/ibubapa/markah/$tx/pulih")->assertSessionHas('danger'); // sekali sahaja
    }

    public function test_families_are_isolated(): void
    {
        $a = $this->registerFamily('a@contoh.my', 'Keluarga A');
        $childA = $this->addChild('Aisyah', 'aisyah');
        $this->post('/keluar');
        $this->registerFamily('b@contoh.my', 'Keluarga B');
        $this->get("/ibubapa/anak/$childA")->assertNotFound();
        $this->post("/ibubapa/anak/$childA/rekod", ['activity_id' => $this->activityId($a['fid'], 'Solat Subuh'), 'date' => date('Y-m-d'), 'status' => 'done'])->assertNotFound();
        $actA = $this->activityId($a['fid'], 'Solat Subuh');
        $this->get("/ibubapa/amalan/$actA/edit")->assertNotFound();
    }

    public function test_family_device_profile_switch_with_pin(): void
    {
        $f = $this->registerFamily();
        $cid = $this->addChild();
        $this->post('/tukar-profil')->assertRedirect();
        $this->withUnencryptedCookie('ghiras_family', $f['code'])->get('/profil')->assertOk()->assertSee('Abdullah');
        $this->withUnencryptedCookie('ghiras_family', $f['code'])->post('/profil', ['user_id' => $cid, 'secret' => '9999'])->assertSessionHas('danger');
        $this->withUnencryptedCookie('ghiras_family', $f['code'])->post('/profil', ['user_id' => $cid, 'secret' => '1234'])->assertRedirect(route('child.home'));
    }

    public function test_streak_counts_consecutive_days_and_skips_excused_days(): void
    {
        $f = $this->registerFamily();
        $cid = $this->addChild();
        $subuh = $this->activityId($f['fid'], 'Solat Subuh');
        DB::table('activity_assignments')->where('child_id', $cid)->where('activity_id', '<>', $subuh)->update(['is_active' => 0]);
        DB::table('activity_assignments')->where('child_id', $cid)->update(['created_at' => now()->subDays(30)]);
        $pid = DB::table('users')->where('email', 'ayah@contoh.my')->value('id');
        for ($i = 1; $i <= 7; $i++) {
            $d = date('Y-m-d', strtotime("-$i days"));
            Tracker::parentSet($f['fid'], $pid, $cid, $subuh, $d, $i === 3 ? 'excused' : 'done');
        }
        // 6 hari selesai + 1 hari uzur (tidak memutuskan rantaian); hari ini belum direkod tidak memutuskan
        $this->assertSame(6, Progress::streak($cid, $f['fid']));
    }

    public function test_registration_can_be_closed_by_env_or_admin(): void
    {
        config(['ghiras.allow_registration' => false]);
        $this->get('/daftar')->assertRedirect(route('login'));
        $this->post('/daftar', ['family' => 'X', 'name' => 'X', 'email' => 'x@contoh.my', 'relation' => 'ayah',
            'password' => 'rahsia123', 'password_confirmation' => 'rahsia123'])->assertForbidden();
        $this->get('/masuk')->assertDontSee('Daftar keluarga baharu');

        config(['ghiras.allow_registration' => true]);
        Settings::set(null, 'allow_registration', '0');
        $this->get('/daftar')->assertRedirect(route('login'));
    }

    public function test_login_is_rate_limited(): void
    {
        $this->registerFamily();
        $this->post('/keluar');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/masuk', ['email' => 'ayah@contoh.my', 'password' => 'salah-salah']);
        }
        $this->post('/masuk', ['email' => 'ayah@contoh.my', 'password' => 'rahsia123'])->assertSessionHas('danger');
        $this->assertGuest();
    }

    public function test_admin_without_family_can_create_own_family_and_add_children(): void
    {
        $uid = DB::table('users')->insertGetId(['name' => 'Pentadbir', 'email' => 'admin@contoh.my', 'password' => Hash::make('rahsia123'), 'system_role' => 'admin', 'is_active' => 1]);
        $this->post('/masuk', ['email' => 'admin@contoh.my', 'password' => 'rahsia123'])->assertRedirect(route('admin.home'));
        $this->get('/admin')->assertOk()->assertSee('belum mempunyai keluarga');
        // Admin tanpa keluarga tidak boleh ke halaman ibu bapa
        $this->get('/ibubapa/anak/baru')->assertRedirect(route('admin.home'));

        // Borang tidak lengkap → ralat, bukan diam
        $this->post('/admin/keluarga', ['family' => '', 'relation' => 'ayah', 'owner' => 'self'])->assertSessionHasErrors('family');

        $this->post('/admin/keluarga', ['family' => 'Keluarga Ahmad', 'relation' => 'ayah', 'owner' => 'self'])
            ->assertRedirect(route('parent.children.create'));
        $fid = (int) DB::table('families')->where('name', 'Keluarga Ahmad')->value('id');
        $this->assertDatabaseHas('family_members', ['family_id' => $fid, 'user_id' => $uid, 'role' => 'parent']);
        $this->assertGreaterThan(0, DB::table('activities')->where('family_id', $fid)->count());

        $cid = $this->addChild();
        $this->assertDatabaseHas('family_members', ['family_id' => $fid, 'user_id' => $cid, 'role' => 'child']);
        $this->post('/ibubapa/tetapan/ibubapa', ['name' => 'Ummi', 'email' => 'ummi@contoh.my', 'relation' => 'ibu', 'password' => 'rahsia123'])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('family_members')->where('family_id', $fid)->where('role', 'parent')->count());

        // Halaman admin masih boleh dibuka dan memaparkan menu pentadbir
        $this->get('/admin')->assertOk()->assertSee('Buka mod ibu bapa');

        // Log masuk semula → terus ke keluarga
        $this->post('/keluar');
        $this->post('/masuk', ['email' => 'admin@contoh.my', 'password' => 'rahsia123'])->assertRedirect(route('parent.home'));
    }

    public function test_admin_can_create_family_with_new_parent_account(): void
    {
        DB::table('users')->insert(['name' => 'Pentadbir', 'email' => 'admin@contoh.my', 'password' => Hash::make('rahsia123'), 'system_role' => 'admin', 'is_active' => 1]);
        $this->post('/masuk', ['email' => 'admin@contoh.my', 'password' => 'rahsia123']);
        $this->post('/admin/keluarga', ['family' => 'Keluarga Ali', 'relation' => 'ayah', 'owner' => 'new'])->assertSessionHasErrors(['name', 'email', 'password']);
        $this->post('/admin/keluarga', ['family' => 'Keluarga Ali', 'relation' => 'ayah', 'owner' => 'new', 'name' => 'Ali', 'email' => 'ali@contoh.my', 'password' => 'rahsia123'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertDatabaseHas('users', ['email' => 'ali@contoh.my', 'system_role' => 'user']);
        $this->post('/keluar');
        $this->post('/masuk', ['email' => 'ali@contoh.my', 'password' => 'rahsia123'])->assertRedirect(route('parent.home'));
    }

    public function test_kids_app_entry_with_family_code_and_pin(): void
    {
        ['fid' => $fid, 'code' => $code] = $this->registerFamily();
        $cid = $this->addChild();
        $this->get('/ibubapa/tetapan')->assertOk()->assertSee('/anak/masuk?kod=' . $code, false);
        $this->post('/keluar');

        // Manifest khas anak dengan skop /anak/
        $m = json_decode(file_get_contents(public_path('anak.webmanifest')), true);
        $this->assertSame('anak/', $m['scope']);
        $this->assertStringStartsWith('anak/masuk', $m['start_url']);

        // Belum log masuk → kekal dalam skop app anak
        $this->get('/anak')->assertRedirect(route('kids.entry'));
        $this->get('/anak/masuk')->assertOk()->assertSee('Kod keluarga')->assertSee('anak.webmanifest', false);

        // Kod salah, kemudian kod betul disimpan dalam kuki peranti
        $this->post('/anak/masuk/kod', ['code' => 'ZZZZZZ'])->assertSessionHas('danger');
        $this->get('/anak/masuk?kod=' . strtolower($code))->assertRedirect(route('kids.entry'))->assertCookie('ghiras_family', $code, false);

        $page = $this->withUnencryptedCookie('ghiras_family', $code)->get('/anak/masuk');
        $page->assertOk()->assertSee('Abdullah')->assertDontSee('data-role="parent"', false);

        // Ibu bapa tidak boleh masuk melalui app anak
        $parentId = (int) DB::table('family_members')->where('family_id', $fid)->where('role', 'parent')->value('user_id');
        $this->withUnencryptedCookie('ghiras_family', $code)->post('/anak/masuk', ['user_id' => $parentId, 'secret' => '1234'])->assertSessionHas('danger');
        $this->assertGuest();

        $this->withUnencryptedCookie('ghiras_family', $code)->post('/anak/masuk', ['user_id' => $cid, 'secret' => '9999'])->assertSessionHas('danger');
        $this->withUnencryptedCookie('ghiras_family', $code)->post('/anak/masuk', ['user_id' => $cid, 'secret' => '1234'])->assertRedirect(route('child.home'));
        $this->get('/anak')->assertOk()->assertSee('anak.webmanifest', false);
        $this->get('/anak/masuk')->assertRedirect(route('child.home'));

        // Tukar profil kembali ke skrin app anak
        $this->post('/tukar-profil')->assertRedirect(route('kids.entry'));
    }

    public function test_parent_can_change_family_code(): void
    {
        ['fid' => $fid, 'code' => $old] = $this->registerFamily();
        DB::table('families')->insertGetId(['name' => 'Lain', 'code' => 'TAKEN1']);

        $this->post('/ibubapa/tetapan/kod', ['code' => 'ab', 'action' => 'custom'])->assertSessionHasErrors('code');
        $this->post('/ibubapa/tetapan/kod', ['code' => 'ab-12!x', 'action' => 'custom'])->assertSessionHasErrors('code');
        $this->post('/ibubapa/tetapan/kod', ['code' => 'taken1', 'action' => 'custom'])->assertSessionHasErrors('code');

        $this->post('/ibubapa/tetapan/kod', ['code' => ' ahmad 2026 ', 'action' => 'custom'])
            ->assertSessionHasNoErrors()->assertSessionHas('success')->assertCookie('ghiras_family', 'AHMAD2026', false);
        $this->assertSame('AHMAD2026', DB::table('families')->where('id', $fid)->value('code'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.family_code']);

        $this->post('/ibubapa/tetapan/kod', ['action' => 'random'])->assertSessionHas('success');
        $new = DB::table('families')->where('id', $fid)->value('code');
        $this->assertNotSame('AHMAD2026', $new);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{6}$/', $new);

        // Kod lama tidak lagi diterima oleh app anak
        $this->post('/keluar');
        $this->get('/anak/masuk?kod=' . $old)->assertSessionHas('danger');
    }

    public function test_custom_emoji_avatars_and_activity_icons(): void
    {
        ['fid' => $fid, 'code' => $code] = $this->registerFamily();
        $cid = $this->addChild();

        // Ibu bapa: emoji lain untuk anak dan dirinya sendiri
        $this->get('/ibubapa/anak/' . $cid . '/edit')->assertOk()->assertSee('Emoji lain');
        $this->post('/ibubapa/anak/' . $cid . '/edit', ['name' => 'Abdullah', 'username' => 'abdullah', 'avatar' => '👦', 'avatar_lain' => '🦸', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('🦸', DB::table('users')->where('id', $cid)->value('avatar'));
        $this->post('/ibubapa/anak/' . $cid . '/edit', ['name' => 'Abdullah', 'username' => 'abdullah', 'avatar_lain' => 'abc', 'is_active' => '1'])->assertSessionHasErrors('avatar');
        $this->assertSame('🦸', DB::table('users')->where('id', $cid)->value('avatar'));
        $this->post('/ibubapa/tetapan/akaun', ['name' => 'Ayah', 'avatar' => '🧔', 'avatar_lain' => '👨‍🏫'])->assertSessionHasNoErrors();
        $this->assertSame('👨‍🏫', auth()->user()->fresh()->avatar);

        // Ikon amalan: sebarang satu emoji; senarai kategori dipaparkan
        $this->get('/ibubapa/amalan/baru')->assertOk()->assertSee('Pilih ikon mengikut kategori')->assertSee('🧹');
        $aid = $this->activityId($fid, 'Membaca al-Quran');
        $act = DB::table('activities')->where('id', $aid)->first();
        $payload = ['name' => $act->name, 'domain_id' => $act->domain_id, 'kind' => $act->kind, 'points' => $act->points, 'verification' => $act->verification, 'unit_label' => $act->unit_label, 'per_unit' => $act->per_unit];
        $this->post('/ibubapa/amalan/' . $aid . '/edit', $payload + ['icon' => '🕋'])->assertSessionHasNoErrors();
        $this->assertSame('🕋', DB::table('activities')->where('id', $aid)->value('icon'));
        $this->post('/ibubapa/amalan/' . $aid . '/edit', $payload + ['icon' => '😀😀'])->assertSessionHasErrors('icon');

        // Anak: boleh pilih dari grid atau emoji lain, tetapi bukan teks
        $this->actingAsChild($cid, $fid);
        $this->post('/anak/saya', ['avatar_lain' => '🦄'])->assertSessionHasNoErrors();
        $this->assertSame('🦄', DB::table('users')->where('id', $cid)->value('avatar'));
        $this->post('/anak/saya', ['avatar' => '🐼'])->assertSessionHasNoErrors();
        $this->assertSame('🐼', DB::table('users')->where('id', $cid)->value('avatar'));
        $this->post('/anak/saya', ['avatar_lain' => '<b>x</b>'])->assertSessionHasErrors('avatar');
        $this->get('/anak/saya')->assertOk()->assertSee('Emoji lain');
    }

    private function actingAsChild(int $cid, int $fid): void
    {
        $this->actingAs(\App\Models\User::find($cid))->withSession(['fid' => $fid, 'role' => 'child']);
    }

    private function actingAsParent(int $fid): void
    {
        $pid = DB::table('family_members')->where('family_id', $fid)->where('role', 'parent')->value('user_id');
        $this->actingAs(\App\Models\User::find($pid))->withSession(['fid' => $fid, 'role' => 'parent']);
    }

    public function test_parent_can_cancel_a_mistaken_bonus_once(): void
    {
        ['fid' => $fid] = $this->registerFamily();
        $a = $this->addChild();
        $b = $this->addChild('Aisyah', 'aisyah');
        $this->post('/ibubapa/markah', ['children' => [$a, $b], 'points' => 15, 'reason' => 'Membantu tanpa disuruh', 'type' => 'bonus'])->assertSessionHas('success');
        $tx = (int) DB::table('point_transactions')->where('child_id', $a)->where('source', 'spontaneous')->value('id');
        $this->get('/ibubapa/markah')->assertOk()->assertSee("/ibubapa/markah/$tx/batal", false);

        $this->post("/ibubapa/markah/$tx/batal")->assertSessionHas('success');
        $this->assertSame(['xp' => 0, 'gp' => 0], Progress::totals($a));
        $this->assertSame(['xp' => 15, 'gp' => 15], Progress::totals($b)); // anak lain tidak terjejas
        $this->assertDatabaseHas('point_transactions', ['id' => $tx, 'xp' => 15, 'gp' => 15]); // rekod asal kekal
        $this->get('/ibubapa/markah')->assertSee('Dibatalkan')->assertDontSee("/ibubapa/markah/$tx/batal", false);

        // Sekali sahaja
        $this->post("/ibubapa/markah/$tx/batal")->assertSessionHas('danger');
        $this->assertSame(1, DB::table('point_transactions')->where('ref_key', "cancel:$tx")->count());

        // Potongan tidak boleh dibatalkan melalui laluan ini
        $ded = Tracker::spontaneous($fid, (int) DB::table('users')->where('email', 'ayah@contoh.my')->value('id'), $b, 5, 'Ujian', false);
        DB::table('point_transactions')->where('id', $ded)->update(['source' => 'deduction']);
        $this->post("/ibubapa/markah/$ded/batal")->assertNotFound();

        // Keluarga lain tidak boleh membatalkannya
        $other = (int) DB::table('point_transactions')->where('child_id', $b)->where('source', 'spontaneous')->value('id');
        $this->post('/keluar');
        $this->registerFamily('lain@contoh.my', 'Keluarga Lain');
        $this->post("/ibubapa/markah/$other/batal")->assertNotFound();
        $this->assertSame(20, Progress::totals($b)['gp']);
    }

    public function test_edit_activity_shows_and_updates_assigned_children(): void
    {
        $f = $this->registerFamily();
        $ali = $this->addChild('Ali', 'ali');
        $siti = $this->addChild('Siti', 'siti');
        $adik = $this->addChild('Adik', 'adik');
        $form = ['name' => 'Solat Dhuha', 'icon' => '🌟', 'domain_id' => DB::table('domains')->where('family_id', $f['fid'])->value('id'),
            'kind' => 'scheduled', 'points' => 10, 'verification' => 'self'];
        $this->post('/ibubapa/amalan/baru', $form + ['assign' => [$ali, $adik]])->assertSessionHasNoErrors();
        $id = $this->activityId($f['fid'], 'Solat Dhuha');
        $url = "/ibubapa/amalan/$id/edit";
        $row = fn (int $c) => DB::table('activity_assignments')->where(['activity_id' => $id, 'child_id' => $c])->first();
        $checked = function () use ($url) {
            preg_match_all('/<input[^>]*name="assign\[\]" value="(\d+)"[^>]*\schecked/', $this->get($url)->assertOk()->getContent(), $m);
            return array_map('intval', $m[1]);
        };
        $this->assertEqualsCanonicalizing([$ali, $adik], $checked());
        $this->get($url)->assertSee('Siti');

        // Tersilap sasaran: Ali ditukar kepada Siti. Adik dinyahaktifkan, jadi tidak dipaparkan dan tidak disentuh.
        DB::table('activity_assignments')->where(['activity_id' => $id, 'child_id' => $ali])->update(['days_mask' => 3, 'target_qty' => 4]);
        DB::table('users')->where('id', $adik)->update(['is_active' => 0]);
        $this->post($url, $form + ['assign_shown' => [$ali, $siti], 'assign' => [$siti]])->assertSessionHasNoErrors();
        $this->assertSame([0, 1, 1], [(int) $row($ali)->is_active, (int) $row($siti)->is_active, (int) $row($adik)->is_active]);
        $this->assertSame([$siti], $checked());

        // Dipilih semula: hari dan sasaran kuantiti asal kekal
        $this->post($url, $form + ['assign_shown' => [$ali, $siti], 'assign' => [$ali, $siti]]);
        $this->assertSame([1, 3, 4], [(int) $row($ali)->is_active, (int) $row($ali)->days_mask, (int) $row($ali)->target_qty]);

        // Borang tanpa senarai anak tidak mengubah penetapan; semua anak boleh dibuang
        $this->post($url, $form);
        $this->assertSame([$ali, $siti], $checked());
        $this->post($url, $form + ['assign_shown' => [$ali, $siti]]);
        $this->assertSame([], $checked());

        // Anak keluarga lain tidak boleh ditetapkan
        $this->post('/keluar');
        $this->registerFamily('lain@contoh.my', 'Keluarga Lain');
        $other = $this->addChild('Umar', 'umar');
        $this->post($url, $form + ['assign_shown' => [$other], 'assign' => [$other]])->assertNotFound();
        $this->post('/keluar');
        $this->post('/masuk', ['email' => 'ayah@contoh.my', 'password' => 'rahsia123']);
        $this->post($url, $form + ['assign_shown' => [$other], 'assign' => [$other]])->assertRedirect(route('parent.activities'));
        $this->assertNull($row($other));
    }
}
