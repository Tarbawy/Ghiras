<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FamilyService;
use App\Services\Progress;
use App\Services\Settings;
use App\Services\Tracker;
use App\Support\Sql;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const ANSWERS = ['apa' => 'Saya menjerit', 'siapa' => 'Adik sedih', 'baiki' => 'Saya minta maaf', 'azam' => 'Saya akan bertenang'];

    private int $fid;
    private int $pid;
    private int $kid;
    private int $sibling;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flush();
        ['family_id' => $this->fid, 'user_id' => $this->pid] = FamilyService::create('Keluarga', 'Ayah', 'a@contoh.my', 'rahsia123', 'ayah');
        $this->kid = $this->child('abdullah');
        $this->sibling = $this->child('aisyah');
        Settings::set($this->fid, 'deductions_enabled', '1');
        Tracker::spontaneous($this->fid, $this->pid, $this->kid, 30, 'Bonus', false);
    }

    private function child(string $name): int
    {
        $id = Sql::insert('users', ['name' => ucfirst($name), 'username' => $name]);
        Sql::insert('family_members', ['family_id' => $this->fid, 'user_id' => $id, 'role' => 'child', 'relation' => 'anak']);
        Sql::insert('child_profiles', ['user_id' => $id, 'family_id' => $this->fid]);
        return $id;
    }

    private function as(int $id, string $role, ?int $fid = null): static
    {
        return $this->actingAs(User::find($id))->withSession(['fid' => $fid ?? $this->fid, 'role' => $role]);
    }

    private function parent(): static { return $this->as($this->pid, 'parent'); }

    private function deduct(array $extra = [], int $points = 10): int
    {
        $this->parent()->post('/ibubapa/markah', $extra + ['children' => [$this->kid], 'points' => $points, 'reason' => 'Bercakap kasar', 'type' => 'deduction'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        return (int) DB::table('point_transactions')->where('source', 'deduction')->max('id');
    }

    private function gp(): int { return Progress::totals($this->kid)['gp']; }

    public function test_full_cycle_restores_gp_only_after_parent_confirms(): void
    {
        $tx = $this->deduct(['task' => 'Minta maaf kepada adik', 'needs_reflection' => '1']);
        $this->assertSame(20, $this->gp());

        $this->as($this->kid, 'child')->get('/anak')->assertOk()->assertSee('Ada 1 tugasan')->assertDontSee('Bercakap kasar');
        $this->get('/anak/pemulihan')->assertOk()->assertSee('Bercakap kasar')->assertSee('-10 GP')->assertSee('Minta maaf kepada adik')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get("/anak/pemulihan/$tx")->assertOk()->assertSee('Siapa yang terkesan');
        $this->post("/anak/pemulihan/$tx", ['q' => ['apa' => 'x']])->assertSessionHas('danger');
        $this->post("/anak/pemulihan/$tx", ['q' => self::ANSWERS])->assertSessionHas('success');
        $this->assertSame(20, $this->gp());

        $this->parent()->get('/ibubapa')->assertSee('1 tugasan pemulihan menunggu semakan');
        $this->get('/ibubapa/pengesahan')->assertSee('1 tugasan pemulihan menunggu semakan');
        $this->get('/ibubapa/pemulihan')->assertOk()->assertSee('Menunggu semakan anda');
        $this->get("/ibubapa/pemulihan/$tx")->assertOk()->assertSee('Adik sedih');

        // Dikembalikan mesti bersama komen
        $this->post("/ibubapa/pemulihan/$tx/semak", ['action' => 'return'])->assertSessionHas('danger');
        $this->post("/ibubapa/pemulihan/$tx/semak", ['action' => 'return', 'comment' => 'Peluk adik juga'])->assertSessionHas('success');
        $this->as($this->kid, 'child')->get("/anak/pemulihan/$tx")->assertSee('Peluk adik juga')->assertSee('Saya menjerit');
        $this->post("/anak/pemulihan/$tx", ['q' => self::ANSWERS])->assertSessionHas('success');

        $this->parent()->post("/ibubapa/pemulihan/$tx/semak", ['action' => 'approve', 'comment' => 'Bagus'])->assertSessionHas('success');
        $this->assertSame(['xp' => 30, 'gp' => 30], Progress::totals($this->kid)); // tiada mata tambahan
        $this->post("/ibubapa/pemulihan/$tx/semak", ['action' => 'approve'])->assertSessionHas('danger');
        $this->post("/ibubapa/markah/$tx/pulih")->assertSessionHas('danger');
        $this->assertSame(30, $this->gp());
        $this->as($this->kid, 'child')->get('/anak')->assertSee('pemulihan kamu disahkan');
        $this->get("/anak/pemulihan/$tx")->assertOk()->assertSee('10 GP telah dikembalikan');
        $this->post("/anak/pemulihan/$tx", ['q' => self::ANSWERS])->assertSessionHas('danger');
    }

    public function test_task_can_be_given_later_and_confirmed_directly_for_young_child(): void
    {
        $tx = $this->deduct();
        $this->as($this->kid, 'child')->get('/anak')->assertSee('Ada GP yang ditolak');
        $this->get('/anak/pemulihan')->assertSee('Belum ada tugasan');
        $this->get("/anak/pemulihan/$tx")->assertNotFound();
        $this->post("/anak/pemulihan/$tx")->assertSessionHas('danger');

        $this->parent()->get("/ibubapa/pemulihan/$tx")->assertOk()->assertSee('Beri tugasan pemulihan');
        $this->post("/ibubapa/pemulihan/$tx/semak", ['action' => 'approve'])->assertSessionHas('danger'); // tugasan dahulu
        $this->post("/ibubapa/pemulihan/$tx", ['task' => ''])->assertSessionHasErrors('task');
        $this->post("/ibubapa/pemulihan/$tx", ['task' => 'Peluk adik', 'needs_reflection' => '0'])->assertSessionHas('success');
        $this->post("/ibubapa/pemulihan/$tx", ['task' => 'Peluk dan bantu adik', 'needs_reflection' => '0'])->assertSessionHas('success');
        $this->assertSame(1, DB::table('recoveries')->count());
        $this->as($this->kid, 'child')->get("/anak/pemulihan/$tx")->assertSee('Peluk dan bantu adik')->assertDontSee('Siapa yang terkesan');
        $this->parent()->post("/ibubapa/pemulihan/$tx/semak", ['action' => 'approve'])->assertSessionHas('success');
        $this->assertSame(30, $this->gp());
    }

    public function test_child_sees_reason_even_when_balance_was_zero(): void
    {
        DB::table('point_transactions')->delete();
        $this->deduct(['task' => 'Minta maaf']);
        $this->as($this->kid, 'child')->get('/anak/pemulihan')->assertSee('Bercakap kasar')->assertSee('tiada mata yang ditolak');
    }

    public function test_mistaken_deduction_can_be_cancelled(): void
    {
        $tx = $this->deduct(['task' => 'Minta maaf']);
        $this->parent()->post("/ibubapa/markah/$tx/pulih")->assertSessionHas('success');
        $this->assertSame(30, $this->gp());
        $this->as($this->kid, 'child')->get('/anak')->assertDontSee('tugasan untuk memulihkan');
        $this->get('/anak/pemulihan')->assertSee('Potongan dibatalkan');
        $this->post("/anak/pemulihan/$tx", ['q' => self::ANSWERS])->assertSessionHas('danger');
    }

    public function test_deductions_restored_before_this_module_show_as_restored(): void
    {
        $tx = Tracker::spontaneous($this->fid, $this->pid, $this->kid, 10, 'Lama', true);
        Tracker::restore($this->fid, $this->pid, $tx, 'Pemulihan');
        $this->as($this->kid, 'child')->get('/anak/pemulihan')->assertOk()->assertSee('Dipulihkan');
        $this->parent()->get('/ibubapa/markah')->assertOk()->assertSee('Dipulihkan');
        $this->get("/ibubapa/pemulihan/$tx")->assertOk()->assertDontSee('Beri tugasan pemulihan');
    }

    public function test_siblings_and_other_families_cannot_see_or_act(): void
    {
        $tx = $this->deduct(['task' => 'Minta maaf']);
        $this->as($this->sibling, 'child')->get('/anak/pemulihan')->assertDontSee('Bercakap kasar');
        $this->get("/anak/pemulihan/$tx")->assertNotFound();
        $this->post("/anak/pemulihan/$tx", ['q' => self::ANSWERS])->assertNotFound();

        $o = FamilyService::create('Lain', 'Ibu', 'b@contoh.my', 'rahsia123', 'ibu');
        $this->as($o['user_id'], 'parent', $o['family_id'])->get('/ibubapa/pemulihan')->assertDontSee('Bercakap kasar');
        $this->get("/ibubapa/pemulihan/$tx")->assertNotFound();
        $this->post("/ibubapa/pemulihan/$tx", ['task' => 'x'])->assertNotFound();
        $this->post("/ibubapa/pemulihan/$tx/semak", ['action' => 'approve'])->assertNotFound();
        $this->post("/ibubapa/markah/$tx/pulih")->assertNotFound();
        $this->assertSame(20, $this->gp());
    }
}
