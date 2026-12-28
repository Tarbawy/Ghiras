<?php

namespace Tests\Feature;

use App\Services\FamilyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Pentadbir menetapkan kata laluan sementara; pemiliknya mesti menukarnya selepas log masuk. */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private int $admin;

    private int $parent;

    private int $family;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = DB::table('users')->insertGetId(['name' => 'Pentadbir', 'email' => 'admin@contoh.my', 'password' => Hash::make('rahsia123'), 'system_role' => 'admin', 'is_active' => 1]);
        $r = FamilyService::create('Keluarga Ali', 'Ali', 'ali@contoh.my', 'lama12345', 'ayah');
        [$this->parent, $this->family] = [$r['user_id'], $r['family_id']];
    }

    /** Pelayar baharu: tiada sesi atau kuki daripada permintaan sebelumnya. */
    private function freshDevice(): void
    {
        $this->flushSession();
        Auth::forgetGuards();
    }

    private function login(string $email, string $password)
    {
        $this->freshDevice();
        return $this->post('/masuk', ['email' => $email, 'password' => $password]);
    }

    private function resetAsAdmin(string $password = 'sementara1')
    {
        $this->login('admin@contoh.my', 'rahsia123')->assertRedirect(route('admin.home'));
        return $this->post("/admin/pengguna/{$this->parent}/kata-laluan", ['password' => $password]);
    }

    public function test_admin_resets_and_owner_must_choose_a_new_password(): void
    {
        $this->resetAsAdmin()->assertSessionHas('success');
        $this->get('/admin')->assertOk()->assertSee('Belum ditukar');
        $log = DB::table('audit_logs')->where('action', 'admin.password.reset')->first();
        $this->assertSame([$this->admin, $this->parent], [(int) $log->user_id, (int) $log->entity_id]);
        $this->assertStringNotContainsString('sementara1', (string) $log->details);

        $this->login('ali@contoh.my', 'lama12345')->assertSessionHas('danger');
        $this->login('ali@contoh.my', 'sementara1');
        foreach (['/ibubapa', '/ibubapa/tetapan', '/anak'] as $url) {
            $this->get($url)->assertRedirect(route('password.change'));
        }
        $this->getJson('/ibubapa')->assertForbidden();
        $this->get('/kata-laluan')->assertOk()->assertSee('Tukar kata laluan');

        $send = fn (string $now, string $new, ?string $again = null) => $this->post('/kata-laluan', ['current_password' => $now, 'new_password' => $new, 'new_password_confirmation' => $again ?? $new]);
        $send('sementara1', 'sementara1')->assertSessionHasErrors('new_password');
        $send('sementara1', 'pendek')->assertSessionHasErrors('new_password');
        $send('sementara1', 'baharu12345', 'lain12345')->assertSessionHasErrors('new_password');
        $send('salah12345', 'baharu12345')->assertSessionHas('danger');
        $this->get('/ibubapa')->assertRedirect(route('password.change'));

        $send('sementara1', 'baharu12345')->assertRedirect(route('parent.home'));
        Auth::forgetGuards();
        $this->get('/ibubapa')->assertOk();
        $this->get('/kata-laluan')->assertRedirect(route('parent.home'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.password', 'user_id' => $this->parent]);
        $this->login('ali@contoh.my', 'sementara1')->assertSessionHas('danger');
        $this->login('ali@contoh.my', 'baharu12345')->assertRedirect(route('parent.home'));
        $this->get('/ibubapa')->assertOk();
    }

    public function test_reset_signs_out_devices_already_signed_in(): void
    {
        $this->login('ali@contoh.my', 'lama12345');
        $this->get('/ibubapa')->assertOk();
        $old = session()->all();
        $this->resetAsAdmin();
        $this->freshDevice();
        $this->withSession($old)->get('/ibubapa')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_remember_cookie_stops_working_after_reset(): void
    {
        $this->freshDevice();
        $name = Auth::guard()->getRecallerName();
        $cookie = $this->post('/masuk', ['email' => 'ali@contoh.my', 'password' => 'lama12345', 'remember' => 1])->getCookie($name)->getValue();
        $this->freshDevice();
        // Kuki masih sah sebelum penetapan semula (sesi peranan dibina semula hanya melalui log masuk)
        $this->withCookie($name, $cookie)->get('/kata-laluan')->assertRedirect();
        $this->assertAuthenticated();
        DB::table('users')->where('id', $this->parent)->update(['password' => Hash::make('sementara1'), 'must_change_password' => 1]);
        $this->freshDevice();
        $this->withCookie($name, $cookie)->get('/kata-laluan')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_changing_own_password_in_settings_keeps_this_device_only(): void
    {
        $this->login('ali@contoh.my', 'lama12345');
        $this->get('/ibubapa')->assertOk();
        $other = session()->all();
        $this->post('/ibubapa/tetapan/akaun', ['name' => 'Ali Baharu', 'current_password' => 'lama12345', 'new_password' => 'baharu12345', 'new_password_confirmation' => 'baharu12345'])->assertSessionHas('success');
        Auth::forgetGuards();
        $this->get('/ibubapa')->assertOk();
        $this->assertDatabaseHas('users', ['id' => $this->parent, 'name' => 'Ali Baharu']);
        $this->freshDevice();
        $this->withSession($other)->get('/ibubapa')->assertRedirect(route('login'));
    }

    public function test_only_admin_can_reset_and_only_parent_accounts(): void
    {
        $child = DB::table('users')->insertGetId(['name' => 'Anak', 'username' => 'anak', 'pin_hash' => Hash::make('1234'), 'is_active' => 1]);
        DB::table('family_members')->insert(['family_id' => $this->family, 'user_id' => $child, 'role' => 'child']);
        $this->login('ali@contoh.my', 'lama12345');
        $this->post("/admin/pengguna/{$this->parent}/kata-laluan", ['password' => 'sementara1'])->assertRedirect(route('parent.home'));

        $this->resetAsAdmin('pendek')->assertSessionHasErrors('password', null, "reset{$this->parent}");
        $this->post("/admin/pengguna/$child/kata-laluan", ['password' => 'sementara1'])->assertNotFound();
        $this->post("/admin/pengguna/{$this->admin}/kata-laluan", ['password' => 'sementara1'])->assertNotFound();
        DB::table('users')->where('id', $this->parent)->update(['system_role' => 'admin']);
        $this->post("/admin/pengguna/{$this->parent}/kata-laluan", ['password' => 'sementara1'])->assertForbidden();
        $this->assertTrue(Hash::check('lama12345', DB::table('users')->where('id', $this->parent)->value('password')));
        $this->assertNull(DB::table('users')->where('id', $child)->value('password'));
    }
}
