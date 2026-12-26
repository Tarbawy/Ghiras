<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FamilyService;
use App\Services\Settings;
use App\Support\Sql;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Ibu bapa melihat paparan anak tanpa PIN, dalam mod lihat sahaja. */
class ViewChildTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private int $fid;
    private int $pid;
    private int $cid;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flush();
        $r = FamilyService::create('Keluarga Ujian', 'Ayah', 'ayah@contoh.my', 'rahsia123', 'ayah');
        [$this->fid, $this->pid] = [$r['family_id'], $r['user_id']];
        $this->cid = $this->child($this->fid, 'Aisyah');
    }

    private function child(int $fid, string $name): int
    {
        $id = Sql::insert('users', ['name' => $name, 'username' => strtolower($name), 'pin_hash' => Hash::make('2580')]);
        Sql::insert('family_members', ['family_id' => $fid, 'user_id' => $id, 'role' => 'child', 'relation' => 'anak']);
        Sql::insert('child_profiles', ['user_id' => $id, 'family_id' => $fid, 'birth_date' => date('Y-m-d', strtotime('-12 years'))]);
        foreach (DB::table('activities')->where('family_id', $fid)->pluck('id') as $a) {
            Sql::insert('activity_assignments', ['family_id' => $fid, 'activity_id' => $a, 'child_id' => $id]);
        }
        return $id;
    }

    private function asParent(): static
    {
        return $this->actingAs(User::find($this->pid))->withSession(['fid' => $this->fid, 'role' => 'parent']);
    }

    private function startViewing(): void
    {
        $this->asParent()->post(route('parent.children.view', $this->cid))->assertRedirect('/anak');
    }

    public function test_parent_opens_every_child_page_without_pin(): void
    {
        $this->asParent()->get(route('parent.children'))->assertSee('Lihat paparan Aisyah');
        $this->startViewing();
        foreach (['home', 'activities', 'rewards', 'shop', 'garden', 'me', 'feelings', 'about', 'recovery', 'journal', 'growth', 'baligh', 'progress', 'reflections', 'messages'] as $p) {
            $r = $this->get(route("child.$p"))->assertOk()->assertSee('Anda sedang melihat paparan')->assertSee('Aisyah')->assertSee('<fieldset disabled', false);
            $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        }
        $act = DB::table('activities')->where('family_id', $this->fid)->where('verification', '<>', 'parent')->value('id');
        $this->get(route('child.entry', $act))->assertOk()->assertSee('Anda sedang melihat paparan');
    }

    public function test_every_change_is_refused_while_viewing(): void
    {
        $this->startViewing();
        $n = 0;
        foreach (Route::getRoutes() as $route) {
            if (!str_starts_with((string) $route->uri(), 'anak') || !in_array('role:child', $route->gatherMiddleware(), true) || !in_array('POST', $route->methods(), true)) {
                continue;
            }
            $url = '/' . preg_replace('/\{\w+\}/', '1', $route->uri());
            $this->postJson($url)->assertStatus(403)->assertJson(['ok' => false]);
            $n++;
        }
        $this->assertGreaterThan(8, $n);
        $this->post(route('child.feelings'), ['mood' => 'gembira'])->assertRedirect('/anak')->assertSessionHas('warning');
        $this->assertSame(0, DB::table('child_feelings')->count());
        $this->assertSame(0, DB::table('activity_logs')->count());
        $this->assertTrue(Hash::check('2580', DB::table('users')->where('id', $this->cid)->value('pin_hash')));
    }

    public function test_parent_stays_a_parent_elsewhere_and_can_go_back(): void
    {
        $this->startViewing();
        $this->get(route('parent.home'))->assertOk()->assertDontSee('Anda sedang melihat paparan');
        $this->post(route('parent.children.view.stop'))->assertRedirect("/ibubapa/anak/{$this->cid}");
        $this->get(route('child.home'))->assertRedirect('/anak/masuk');
    }

    public function test_other_family_and_children_cannot_view(): void
    {
        $other = FamilyService::create('Keluarga Lain', 'Ibu', 'ibu@contoh.my', 'rahsia123', 'ibu');
        $stranger = $this->child($other['family_id'], 'Umar');
        $this->asParent()->post(route('parent.children.view', $stranger))->assertNotFound();
        // Walaupun sesi mengandungi id anak keluarga lain, paparannya tidak dibuka
        $this->withSession(['view_child' => $stranger])->get(route('child.home'))->assertRedirect('/anak/masuk');

        $sibling = $this->child($this->fid, 'Maryam');
        $this->actingAs(User::find($sibling))->withSession(['fid' => $this->fid, 'role' => 'child']);
        $this->post(route('parent.children.view', $this->cid))->assertRedirect('/anak');
        $this->withSession(['view_child' => $this->cid])->get(route('child.me'))->assertOk()->assertSee('Maryam')->assertDontSee('Aisyah');
    }

    public function test_child_is_told_and_can_still_record(): void
    {
        $this->actingAs(User::find($this->cid))->withSession(['fid' => $this->fid, 'role' => 'child']);
        $this->get(route('child.home'))->assertSee('Ayah dan ibu boleh melihat paparan kamu ini')->assertDontSee('<fieldset disabled', false);
        $this->post(route('child.feelings'), ['mood' => 'gembira'])->assertSessionHas('success');
        $this->assertSame(1, DB::table('child_feelings')->count());
    }
}
