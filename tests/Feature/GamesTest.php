<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FamilyService;
use App\Services\Games;
use App\Services\Progress;
use App\Services\Rewards;
use App\Services\Settings;
use App\Services\Shop;
use App\Support\Sql;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/** Permainan: masa bermain ditebus dengan GP secara automatik dalam had ibu bapa. */
class GamesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private int $fid;
    private int $pid;
    private int $ali;
    private int $siti;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flush();
        $this->travelTo(now()->setTime(16, 0));
        ['family_id' => $this->fid, 'user_id' => $this->pid] = FamilyService::create('Keluarga Ujian', 'Ayah', 'ayah@contoh.my', 'rahsia123', 'ayah');
        $this->ali = $this->child($this->fid, 'Ali', 9);
        $this->siti = $this->child($this->fid, 'Siti', 15);
        Sql::insert('point_transactions', ['family_id' => $this->fid, 'child_id' => $this->ali, 'xp' => 100, 'gp' => 100, 'source' => 'spontaneous', 'reason' => 'ujian']);
    }

    private function child(int $fid, string $name, int $age): int
    {
        $id = Sql::insert('users', ['name' => $name, 'username' => strtolower($name)]);
        Sql::insert('family_members', ['family_id' => $fid, 'user_id' => $id, 'role' => 'child', 'relation' => 'anak']);
        Sql::insert('child_profiles', ['user_id' => $id, 'family_id' => $fid, 'birth_date' => date('Y-m-d', strtotime("-$age years -1 month"))]);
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

    private function open(array $rule = [], array $settings = []): void
    {
        Games::saveSettings($this->fid, $settings + ['on' => true, 'minutes' => 10, 'from' => '08:00', 'until' => '21:00'],
            [$this->ali => $rule + ['games' => ['ular', 'kad'], 'price' => 30, 'per_day' => 1]]);
    }

    private function clock(string $action): array
    {
        return Games::clock($this->fid, $this->ali, $action);
    }

    private function gp(): int
    {
        return Progress::totals($this->ali)['gp'];
    }

    private function state(): ?string
    {
        return Games::forChild($this->fid, $this->ali)['state'] ?? null;
    }

    private function refused(string $contains): void
    {
        try {
            Games::buy($this->fid, $this->ali);
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($contains, $e->getMessage());
            return;
        }
        $this->fail("Dijangka ditolak: $contains");
    }

    public function test_closed_until_parent_opens_it_with_age_suggestions(): void
    {
        $this->asChild($this->ali)->get('/anak/permainan')->assertRedirect('/anak/kedai');
        $this->get('/anak/kedai')->assertOk()->assertDontSee('minit bermain');
        $rules = Games::rules($this->fid);
        $this->assertSame([['ular', 'kad'], ['2048', 'sudoku']], [$rules[$this->ali]['games'], $rules[$this->siti]['games']]);

        $this->asParent()->get('/ibubapa/kedai')->assertSee('Permainan (ditutup)');
        $this->get('/ibubapa/kedai/permainan')->assertOk()->assertSee('Buka permainan');
        $form = ['on' => 1, 'minutes' => 15, 'from' => '09:00', 'until' => '20:30', 'rules' => [
            $this->ali => ['games' => ['ular', '2048'], 'price' => 25, 'per_day' => 2], $this->siti => ['price' => 25, 'per_day' => 1]]];
        $this->post('/ibubapa/kedai/permainan', $form)->assertSessionHas('success');
        $this->assertSame(['ular', '2048'], Games::forChild($this->fid, $this->ali)['games']);
        $this->assertNull(Games::forChild($this->fid, $this->siti)); // tiada permainan dipilih
        $this->post('/ibubapa/kedai/permainan', ['until' => '08:00'] + $form)->assertSessionHas('danger');
        $this->post('/ibubapa/kedai/permainan', ['minutes' => 500] + $form)->assertSessionHasErrors('minutes');
        $this->post('/ibubapa/kedai/permainan', ['on' => null] + $form)->assertSessionHas('success');
        $this->assertNull($this->state());
    }

    public function test_buying_takes_gp_at_once_but_not_xp_goals_or_reserved_gp(): void
    {
        $this->open();
        Rewards::save($this->fid, $this->pid, ['scope' => 'individual', 'title' => 'S', 'reward' => 'R', 'icon' => '🎁', 'target_gp' => 100,
            'period' => 'week', 'starts_on' => date('Y-m-d'), 'count_deductions' => 1], [$this->ali => null]);
        $this->asChild($this->ali)->get('/anak/kedai')->assertSee('10 minit bermain dengan 30 GP');
        $this->get('/anak/permainan/ular')->assertRedirect('/anak/permainan'); // belum menebus
        $this->post('/anak/permainan')->assertSessionHas('success');
        $this->assertSame(['xp' => 100, 'gp' => 70], Progress::totals($this->ali));
        $this->assertCount(1, Rewards::board($this->fid)['waiting']);
        $this->get('/anak/permainan')->assertSee('10:00');
        $this->get('/anak')->assertSee('Baki masa kamu 10 minit');
        $this->get('/anak/permainan/ular')->assertOk()->assertSee('data-left="600"', false);
        $this->get('/anak/permainan/sudoku')->assertRedirect('/anak/permainan'); // tidak dipilih ibu bapa
        $this->post('/anak/permainan')->assertSessionHas('danger'); // baki belum habis
        $this->assertSame(70, $this->gp());

        // GP yang ditempah oleh permohonan kedai tidak boleh digunakan
        DB::table('game_sessions')->delete();
        Shop::request($this->fid, $this->ali, Shop::save($this->fid, $this->pid, ['name' => 'Buku', 'price' => 50], [$this->ali]), null);
        $this->refused('10 GP lagi');
    }

    public function test_time_runs_only_while_playing_and_stops_at_zero(): void
    {
        $this->open();
        Games::buy($this->fid, $this->ali);
        $this->travel(2)->minutes();
        $this->assertSame(['state' => 'paused', 'left' => 600], $this->clock('beat')); // belum mula
        $this->asChild($this->ali)->postJson('/anak/permainan/masa', ['action' => 'start'])->assertOk()->assertJson(['state' => 'run', 'left' => 600]);
        $this->travel(15)->seconds();
        $this->assertSame(585, $this->clock('beat')['left']);
        $this->travel(5)->seconds();
        $this->assertSame(['state' => 'paused', 'left' => 580], $this->clock('pause'));
        $this->travel(1)->hours();
        $this->assertSame(580, $this->clock('start')['left']);
        // Telefon padam tanpa sempat menjeda: hanya GRACE saat ditolak
        $this->travel(1)->hours();
        $this->assertSame(580 - Games::GRACE, Games::forChild($this->fid, $this->ali)['left']);
        $this->assertSame(580 - Games::GRACE, $this->clock('start')['left']);
        for ($i = 0; $i < 40 && ($r = $this->clock('beat'))['state'] === 'run'; $i++) {
            $this->travel(15)->seconds();
        }
        $this->assertSame(['state' => 'over', 'left' => 0], $r);
        $this->assertSame('limit', $this->state());
        $this->assertSame(['state' => 'over', 'left' => 0], $this->clock('start'));
        $this->assertSame(70, $this->gp()); // bermain tidak memberi atau menolak mata
    }

    public function test_daily_limit_and_leftover_from_yesterday(): void
    {
        $this->open(['per_day' => 1]);
        $id = Games::buy($this->fid, $this->ali);
        $left = fn (int $s) => DB::table('game_sessions')->where('id', $id)->update(['left_sec' => $s]);
        $left(0);
        $this->refused('Cukup untuk hari ini');
        $this->travel(1)->days();
        $this->assertSame('open', $this->state());
        // Baki kecil semalam tidak menggunakan had hari ini, baki besar menggunakannya
        $left(100);
        $this->clock('start');
        $left(0);
        $this->assertSame('open', $this->state());
        $left(500);
        $this->clock('start');
        $left(0);
        $this->assertSame('limit', $this->state());
    }

    public function test_allowed_hours_are_enforced_even_mid_game(): void
    {
        $this->open([], ['until' => '16:01']);
        Games::buy($this->fid, $this->ali);
        $this->assertSame(60, $this->clock('start')['closes']);
        $this->travel(50)->seconds();
        $this->clock('beat');
        $this->travel(25)->seconds();
        // Hanya 10 saat sebelum waktu tamat ditolak; bakinya kekal untuk esok
        $this->assertSame(['state' => 'closed', 'left' => 600 - Games::GRACE - 10], $this->clock('beat'));
        $this->assertSame('closed', $this->clock('start')['state']);
        $this->asChild($this->ali)->get('/anak/permainan/ular')->assertRedirect('/anak/permainan');
        $this->get('/anak/permainan')->assertSee('Masa ini disimpan')->assertSee('4:01 petang');
        DB::table('game_sessions')->delete();
        $this->refused('bukan waktu bermain');
    }

    public function test_parent_can_close_mid_game_refund_once_and_try_for_free(): void
    {
        $this->open();
        $id = Games::buy($this->fid, $this->ali);
        $this->clock('start');
        $this->open(['games' => []]);
        $this->assertSame('off', $this->clock('beat')['state']);
        $this->open();
        $this->asParent()->get('/ibubapa/kedai/permainan')->assertSee('Rekod masa bermain');
        $this->post("/ibubapa/kedai/permainan/sesi/$id/batal")->assertSessionHas('success');
        $this->post("/ibubapa/kedai/permainan/sesi/$id/batal")->assertSessionHas('danger');
        $this->assertSame(['xp' => 100, 'gp' => 100], Progress::totals($this->ali));
        $this->assertSame('open', $this->state());
        foreach (array_keys(Games::LIST) as $code) {
            $this->get("/ibubapa/kedai/permainan/cuba/$code")->assertOk()->assertSee('data-left=""', false);
            $this->assertFileExists(public_path("assets/js/permainan/$code.js"));
        }
        $this->get('/ibubapa/kedai/permainan/cuba/lain')->assertNotFound();
        $this->assertSame(1, DB::table('game_sessions')->count());
    }

    public function test_view_only_mode_and_other_families_cannot_touch_sessions(): void
    {
        $this->open();
        $id = Games::buy($this->fid, $this->ali);
        $this->asParent()->withSession(['view_child' => $this->ali])->get('/anak/permainan')->assertOk()->assertSee('10:00');
        $this->get('/anak/permainan/ular')->assertRedirect('/anak/permainan');
        $this->postJson('/anak/permainan/masa', ['action' => 'start'])->assertForbidden();
        $this->assertNull(DB::table('game_sessions')->value('ticked_at'));

        $o = FamilyService::create('Keluarga Lain', 'Ibu', 'ibu@contoh.my', 'rahsia123', 'ibu');
        $umar = $this->child($o['family_id'], 'Umar', 9);
        $this->asParent()->withSession(['view_child' => null])->post('/ibubapa/kedai/permainan', ['on' => 1, 'minutes' => 10, 'from' => '09:00', 'until' => '20:00',
            'rules' => [$umar => ['games' => ['ular'], 'price' => 1, 'per_day' => 1]]])->assertSessionHas('danger');
        $this->assertSame(0, DB::table('game_rules')->where('child_id', $umar)->count());
        $this->actingAs(User::find($o['user_id']))->withSession(['fid' => $o['family_id'], 'role' => 'parent'])
            ->post("/ibubapa/kedai/permainan/sesi/$id/batal")->assertSessionHas('danger');
        $this->assertSame(70, $this->gp());
        $this->asChild($this->ali)->post("/ibubapa/kedai/permainan/sesi/$id/batal")->assertRedirect('/anak');
    }
}
