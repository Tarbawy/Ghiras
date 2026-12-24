<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FamilyService;
use App\Services\Progress;
use App\Services\Recovery;
use App\Services\Settings;
use App\Services\Tracker;
use App\Services\TreeThreat;
use App\Support\Sql;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TreeThreatTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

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

    private function as(int $id, string $role): static
    {
        return $this->actingAs(User::find($id))->withSession(['fid' => $this->fid, 'role' => $role]);
    }

    private function deduct(): int
    {
        return Tracker::spontaneous($this->fid, $this->pid, $this->kid, 10, 'Bercakap kasar', true);
    }

    private function threat(): ?array
    {
        return TreeThreat::from(Recovery::noticesFor($this->fid, $this->kid), Progress::level(Progress::totals($this->kid)['xp'])['level']);
    }

    public function test_pest_comes_with_deduction_and_leaves_after_recovery(): void
    {
        $this->as($this->kid, 'child')->get('/anak/kebun')->assertOk()->assertDontSee('g-pest');
        $tx = $this->deduct();

        $this->get('/anak/kebun')->assertOk()->assertSee('is-near')->assertSee('Seekor ulat sedang menggigit benihmu!')->assertDontSee('Bercakap kasar');
        $this->get('/anak')->assertOk()->assertSee('is-near')->assertSee('🐛')->assertDontSee('Bercakap kasar');
        $this->as($this->sibling, 'child')->get('/anak/kebun')->assertDontSee('g-pest');
        $this->as($this->pid, 'parent')->get('/ibubapa')->assertOk()->assertSee('Pokok diganggu ulat');

        Recovery::assign($this->fid, $this->pid, $tx, ['task' => 'Minta maaf']);
        $this->assertSame('near', $this->threat()['state']);
        Recovery::submit($this->fid, $this->kid, $tx, []);
        $this->as($this->kid, 'child')->get('/anak/kebun')->assertSee('is-leaving')->assertSee('Ulat sudah mula beredar');
        Recovery::review($this->fid, $this->pid, $tx, false, 'Peluk adik juga');
        $this->assertSame('near', $this->threat()['state']);
        Recovery::review($this->fid, $this->pid, $tx, true, null);
        $this->get('/anak/kebun')->assertSee('is-safe')->assertSee('Pokokmu selamat!')->assertDontSee('g-pest');
        $this->get('/anak')->assertOk()->assertSee('is-safe');
        $this->as($this->pid, 'parent')->get('/ibubapa')->assertDontSee('Pokok diganggu');
        $this->assertSame(30, Progress::totals($this->kid)['xp']);
    }

    public function test_cancelled_or_old_deduction_shows_no_pest(): void
    {
        Recovery::cancel($this->fid, $this->pid, $this->deduct());
        $this->assertNull($this->threat());
        $old = $this->deduct();
        $this->assertNotNull($this->threat());
        DB::table('point_transactions')->where('id', $old)->update(['created_at' => now()->subDays(8)]);
        $this->assertNull($this->threat());
    }

    public function test_each_level_has_its_own_pest_and_count_is_capped(): void
    {
        $levels = DB::table('levels')->pluck('level')->all();
        $this->assertEqualsCanonicalizing($levels, array_keys(TreeThreat::BY_LEVEL));
        $this->assertCount(count($levels), array_unique(array_column(TreeThreat::BY_LEVEL, 0)));
        $this->assertStringContainsString('siput', TreeThreat::from([['state' => 'none']], 2)['text']);
        for ($i = 0; $i < 5; $i++) {
            $this->deduct();
        }
        $this->assertSame(TreeThreat::MAX, $this->threat()['count']);
    }
}
