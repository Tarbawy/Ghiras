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

/** Permainan: item kedai yang ditebus terus dengan GP, dalam had minit sehari yang ditetapkan ibu bapa. */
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

    private function game(array $o = [], ?array $children = null, ?int $id = null): int
    {
        return Shop::save($this->fid, $this->pid, $o + ['game' => 'ular', 'minutes' => 10, 'opens_at' => '08:00', 'closes_at' => '21:00', 'price' => 30],
            $children ?? [$this->ali], $id ? Shop::item($this->fid, $id) : null);
    }

    private function limit(int $minutes, bool $on = true): void
    {
        Games::saveSettings($this->fid, $on, [$this->ali => $minutes]);
    }

    private function buy(int $item): int
    {
        Games::buy($this->fid, $this->ali, $item);
        return (int) DB::table('game_sessions')->max('id');
    }

    /** Main tanpa henti sehingga masa habis. */
    private function playOut(): array
    {
        $this->clock('start');
        for ($i = 0; $i < 200 && ($r = $this->clock('beat'))['state'] === 'run'; $i++) {
            $this->travel(15)->seconds();
        }
        return $r;
    }

    private function clock(string $action): array
    {
        return Games::clock($this->fid, $this->ali, $action);
    }

    private function gp(): int
    {
        return Progress::totals($this->ali)['gp'];
    }

    private function state(int $item): ?string
    {
        return Shop::forChild($this->fid, $this->ali)['items'][$item]['state'] ?? null;
    }

    private function refused(int $item, string $contains): void
    {
        try {
            Games::buy($this->fid, $this->ali, $item);
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($contains, $e->getMessage());
            return;
        }
        $this->fail("Dijangka ditolak: $contains");
    }

    public function test_parent_adds_games_as_shop_items_with_own_price_time_and_children(): void
    {
        $this->asParent()->get('/ibubapa/kedai/baru?jenis=permainan')->assertOk()->assertSee('Tempoh bermain')->assertDontSee('Had setiap anak');
        $form = ['type' => 'game', 'game' => 'sudoku', 'minutes' => 20, 'opens_at' => '17:00', 'closes_at' => '21:00', 'price' => 60, 'children' => [$this->ali]];
        $this->post('/ibubapa/kedai/baru', $form)->assertRedirect('/ibubapa/kedai')->assertSessionHas('success');
        $this->post('/ibubapa/kedai/baru', ['closes_at' => '16:00'] + $form)->assertSessionHas('danger');
        $this->post('/ibubapa/kedai/baru', ['minutes' => 500, 'game' => 'lain'] + $form)->assertSessionHasErrors(['minutes', 'game']);
        $this->assertSame(1, DB::table('shop_items')->count());
        $id = (int) DB::table('shop_items')->value('id');
        $this->get('/ibubapa/kedai')->assertSee('Sudoku')->assertSee('20 minit · 5 petang hingga 9 malam');
        $this->get("/ibubapa/kedai/$id/edit")->assertOk()->assertSee('Tempoh bermain');
        // Jenis kekal walaupun borang tidak menghantarnya
        $this->post("/ibubapa/kedai/$id/edit", ['type' => null, 'game' => '2048', 'price' => 20] + $form)->assertSessionHas('success');
        $item = Shop::item($this->fid, $id);
        $this->assertSame(['2048', '2048', 20], [$item['game'], $item['name'], (int) $item['price']]);

        $this->asChild($this->ali)->get('/anak/kedai')->assertSee('20 minit bermain')->assertSee('Dibuka dari 5 petang');
        $this->assertSame('closed', $this->state($id)); // 4 petang
        $this->asChild($this->siti)->get('/anak/kedai')->assertDontSee('20 minit bermain');
    }

    public function test_buying_takes_gp_at_once_but_not_xp_goals_or_reserved_gp(): void
    {
        $ular = $this->game();
        $kad = $this->game(['game' => 'kad', 'price' => 10]);
        Rewards::save($this->fid, $this->pid, ['scope' => 'individual', 'title' => 'S', 'reward' => 'R', 'icon' => '🎁', 'target_gp' => 100,
            'period' => 'week', 'starts_on' => date('Y-m-d'), 'count_deductions' => 1], [$this->ali => null]);
        $this->asChild($this->ali)->get('/anak/kedai')->assertSee('Tebus dan main');
        $this->get('/anak/permainan')->assertRedirect('/anak/kedai');
        $this->get('/anak/permainan/ular')->assertRedirect('/anak/permainan'); // belum menebus
        $this->post('/anak/kedai', ['item' => $ular])->assertSessionHas('danger'); // permainan tidak dimohon
        $this->post('/anak/permainan', ['item' => $ular])->assertRedirect('/anak/permainan/ular');
        $this->assertSame(['xp' => 100, 'gp' => 70], Progress::totals($this->ali));
        $this->assertCount(1, Rewards::board($this->fid)['waiting']);
        $this->get('/anak/permainan')->assertSee('10:00');
        $this->get('/anak')->assertSee('Baki masa kamu 10 minit');
        $this->get('/anak/kedai')->assertSee('Main sekarang')->assertSee('Habiskan baki masa');
        $this->get('/anak/permainan/ular')->assertOk()->assertSee('data-left="600"', false);
        $this->get('/anak/permainan/kad')->assertRedirect('/anak/permainan'); // bukan permainan yang ditebus
        $this->post('/anak/permainan', ['item' => $kad])->assertSessionHas('danger'); // baki belum habis
        $this->assertSame(70, $this->gp());

        // GP yang ditempah oleh permohonan kedai tidak boleh digunakan
        DB::table('game_sessions')->delete();
        $book = Shop::save($this->fid, $this->pid, ['name' => 'Buku', 'price' => 50], [$this->ali]);
        Shop::request($this->fid, $this->ali, $book, null);
        $this->refused($ular, '10 GP lagi');
        $this->refused($book, 'tiada dalam kedai');
    }

    public function test_time_runs_only_while_playing_and_stops_at_zero(): void
    {
        $id = $this->game();
        $this->buy($id);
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
        $this->assertSame(['state' => 'over', 'left' => 0], $this->playOut());
        $this->assertSame(['state' => 'over', 'left' => 0], $this->clock('start'));
        $this->assertSame(600, (int) DB::table('game_days')->value('seconds'));
        $this->assertSame(70, $this->gp()); // bermain tidak memberi atau menolak mata
    }

    public function test_daily_limit_covers_all_games_and_counts_time_really_played(): void
    {
        $ular = $this->game(['price' => 5]);
        $sudoku = $this->game(['game' => 'sudoku', 'minutes' => 15, 'price' => 5]);
        $this->limit(20);
        $this->buy($ular);
        $this->playOut();
        $this->assertSame(['open', 'daily'], [$this->state($ular), $this->state($sudoku)]);
        $this->asChild($this->ali)->get('/anak/kedai')->assertSee('hari ini tinggal 10 minit');
        $this->refused($sudoku, 'Jumpa lagi esok');
        $this->buy($ular);
        $this->playOut();
        $this->assertSame('daily', $this->state($ular));

        // Baki semalam yang dimainkan hari ini mengurangkan had hari ini
        $this->travel(1)->days();
        $this->buy($ular);
        $this->travel(1)->days();
        $this->assertSame('busy', $this->state($sudoku));
        $this->playOut();
        $this->assertSame(['open', 'daily'], [$this->state($ular), $this->state($sudoku)]);

        // Had yang lebih pendek daripada tempoh: ibu bapa diberitahu, anak tidak boleh menebus
        $this->limit(5);
        $this->asParent()->get('/ibubapa/kedai')->assertSee('Melebihi had sehari Ali');
        $this->asChild($this->ali)->get('/anak/kedai')->assertSee('Beritahu ayah atau ibu');
        $this->limit(0);
        $this->assertNull($this->state($ular));
    }

    public function test_allowed_hours_are_enforced_even_mid_game(): void
    {
        $id = $this->game(['closes_at' => '16:01']);
        $this->buy($id);
        $this->assertSame(60, $this->clock('start')['closes']);
        $this->travel(50)->seconds();
        $this->clock('beat');
        $this->travel(25)->seconds();
        // Hanya 10 saat sebelum waktu tamat ditolak; bakinya kekal untuk esok
        $this->assertSame(['state' => 'closed', 'left' => 600 - Games::GRACE - 10], $this->clock('beat'));
        $this->assertSame('closed', $this->clock('start')['state']);
        $this->asChild($this->ali)->get('/anak/permainan/ular')->assertRedirect('/anak/permainan');
        $this->get('/anak/permainan')->assertSee('Masa ini disimpan')->assertSee('4:01 petang');
        $this->assertSame('saved', $this->state($id));
        // Waktu baharu terpakai pada baki; harga dan tempoh yang sudah ditebus tidak berubah
        $this->game(['minutes' => 30, 'price' => 90], null, $id);
        $this->assertSame('play', $this->state($id));
        $this->assertSame([10, 30], array_map('intval', array_values((array) DB::table('game_sessions')->first(['minutes', 'price']))));
        $this->game(['closes_at' => '16:01'], null, $id);
        DB::table('game_sessions')->delete();
        $this->refused($id, 'bukan waktu bermain');
    }

    public function test_parent_can_close_mid_game_refund_once_and_try_for_free(): void
    {
        $item = $this->game();
        $id = $this->buy($item);
        $this->clock('start');
        $this->limit(30, false);
        $this->assertSame('off', $this->clock('beat')['state']);
        $this->asChild($this->ali)->get('/anak/kedai')->assertOk()->assertDontSee('minit bermain');
        $this->asParent()->post('/ibubapa/kedai/permainan', ['on' => 1, 'limits' => [$this->ali => 45]])->assertSessionHas('success');
        $this->assertSame(45, Games::limits($this->fid)[$this->ali]);
        $this->post('/ibubapa/kedai/permainan', ['on' => 1, 'limits' => [$this->ali => 999]])->assertSessionHasErrors('limits.' . $this->ali);
        // Item yang disembunyikan atau dipadam tidak membatalkan masa yang sudah ditebus
        Shop::delete(Shop::item($this->fid, $item));
        $this->assertSame('play', Games::forChild($this->fid, $this->ali)['state']);
        $item = $this->game();
        $this->get('/ibubapa/kedai/permainan')->assertSee('Rekod masa bermain')->assertSee('Ular · 10 minit');
        $this->post("/ibubapa/kedai/permainan/sesi/$id/batal")->assertSessionHas('success');
        $this->post("/ibubapa/kedai/permainan/sesi/$id/batal")->assertSessionHas('danger');
        $this->assertSame(['xp' => 100, 'gp' => 100], Progress::totals($this->ali));
        $this->assertSame('open', $this->state($item));
        foreach (array_keys(Games::LIST) as $code) {
            $this->get("/ibubapa/kedai/permainan/cuba/$code")->assertOk()->assertSee('data-left=""', false);
            $this->assertFileExists(public_path("assets/js/permainan/$code.js"));
        }
        $this->get('/ibubapa/kedai/permainan/cuba/lain')->assertNotFound();
        $this->assertSame(1, DB::table('game_sessions')->count());
    }

    public function test_view_only_mode_and_other_families_cannot_touch_sessions(): void
    {
        $item = $this->game();
        $id = $this->buy($item);
        $this->asParent()->withSession(['view_child' => $this->ali])->get('/anak/permainan')->assertOk()->assertSee('10:00');
        $this->get('/anak/permainan/ular')->assertRedirect('/anak/permainan');
        $this->postJson('/anak/permainan/masa', ['action' => 'start'])->assertForbidden();
        $this->assertNull(DB::table('game_sessions')->value('ticked_at'));

        $o = FamilyService::create('Keluarga Lain', 'Ibu', 'ibu@contoh.my', 'rahsia123', 'ibu');
        $umar = $this->child($o['family_id'], 'Umar', 9);
        $this->asParent()->withSession(['view_child' => null])->post('/ibubapa/kedai/permainan', ['on' => 1, 'limits' => [$umar => 60]])->assertSessionHas('danger');
        $this->assertSame(0, DB::table('game_rules')->where('child_id', $umar)->count());
        $this->actingAs(User::find($o['user_id']))->withSession(['fid' => $o['family_id'], 'role' => 'parent'])
            ->post("/ibubapa/kedai/permainan/sesi/$id/batal")->assertSessionHas('danger');
        $this->actingAs(User::find($umar))->withSession(['fid' => $o['family_id'], 'role' => 'child'])->post('/anak/permainan', ['item' => $item])->assertSessionHas('danger');
        $this->assertSame(70, $this->gp());
        $this->asChild($this->ali)->post("/ibubapa/kedai/permainan/sesi/$id/batal")->assertRedirect('/anak');
    }

    /** Papan Dam dan Catur pernah menimpa .g-board milik Sudoku, Ular dan 2048: satu nama asas, satu takrifan. */
    public function test_css_base_classes_are_defined_only_once(): void
    {
        preg_match_all('/^\.(g-[a-z0-9-]+) \{/m', file_get_contents(public_path('assets/css/app.css')), $m);
        $this->assertNotEmpty($m[1]);
        $this->assertSame([], array_keys(array_filter(array_count_values($m[1]), fn ($n) => $n > 1)));
    }
}
