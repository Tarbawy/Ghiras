<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FamilyService;
use App\Services\Progress;
use App\Services\Rewards;
use App\Services\Settings;
use App\Services\Shop;
use App\Support\Sql;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/** Kedai ganjaran: tebus GP dengan kelulusan ibu bapa. */
class ShopTest extends TestCase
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
        $r = FamilyService::create('Keluarga Ujian', 'Ayah', 'ayah@contoh.my', 'rahsia123', 'ayah');
        [$this->fid, $this->pid] = [$r['family_id'], $r['user_id']];
        $this->ali = $this->child($this->fid, 'Ali');
        $this->siti = $this->child($this->fid, 'Siti');
        $this->gp($this->ali, 150);
    }

    private function child(int $fid, string $name): int
    {
        $id = Sql::insert('users', ['name' => $name, 'username' => strtolower($name)]);
        Sql::insert('family_members', ['family_id' => $fid, 'user_id' => $id, 'role' => 'child', 'relation' => 'anak']);
        Sql::insert('child_profiles', ['user_id' => $id, 'family_id' => $fid]);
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

    private function gp(int $child, int $n, string $source = 'spontaneous'): void
    {
        Sql::insert('point_transactions', ['family_id' => $this->fid, 'child_id' => $child, 'xp' => max(0, $n), 'gp' => $n, 'source' => $source, 'reason' => 'ujian']);
    }

    private function item(array $o = [], ?array $children = null): int
    {
        return Shop::save($this->fid, $this->pid, $o + ['name' => 'Pilih menu', 'icon' => '🍽️', 'price' => 100], $children ?? [$this->ali, $this->siti]);
    }

    private function state(int $item, ?int $child = null): ?string
    {
        return Shop::forChild($this->fid, $child ?? $this->ali)['items'][$item]['state'] ?? null;
    }

    private function refused(callable $fn, string $contains): void
    {
        try {
            $fn();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($contains, $e->getMessage());
            return;
        }
        $this->fail("Dijangka ditolak: $contains");
    }

    public function test_gp_is_only_taken_on_approval_and_xp_and_goals_are_untouched(): void
    {
        $goal = Rewards::save($this->fid, $this->pid, ['scope' => 'individual', 'title' => 'S', 'reward' => 'R', 'icon' => '🎁', 'target_gp' => 150,
            'period' => 'week', 'starts_on' => today_str(), 'count_deductions' => 1], [$this->ali => null]);
        $this->asParent()->post('/ibubapa/kedai/baru', ['name' => 'Pilih menu makan malam', 'icon' => '🍽️', 'price' => 100, 'children' => [$this->ali, $this->siti]])
            ->assertRedirect('/ibubapa/kedai')->assertSessionHas('success');
        $item = (int) DB::table('shop_items')->value('id');

        $this->asChild($this->ali)->get('/anak/kedai')->assertOk()->assertSee('Pilih menu makan malam')->assertSee('Hantar permohonan');
        $this->post('/anak/kedai', ['item' => $item, 'note' => 'Nasi lemak!'])->assertSessionHas('success');
        $this->assertSame(['gp' => 150, 'held' => 100, 'free' => 50], Shop::balance($this->ali));
        $this->get('/anak')->assertSee('1 permohonan menunggu jawapan');
        $req = (int) DB::table('shop_requests')->value('id');

        $this->asParent()->get('/ibubapa')->assertSee('1 permohonan kedai ganjaran');
        $this->get('/ibubapa/pengesahan')->assertSee('1 permohonan kedai ganjaran');
        $this->get('/ibubapa/kedai')->assertSee('Nasi lemak!')->assertSee('tinggal 50 GP selepas ini');
        $this->post("/ibubapa/kedai/permohonan/$req", ['action' => 'approve', 'message' => 'Syabas'])->assertSessionHas('success');
        $this->assertSame(['xp' => 150, 'gp' => 50], Progress::totals($this->ali));
        $this->assertSame((int) $goal, (int) Rewards::board($this->fid)['waiting'][0]['goal']['id']);
        // Kelulusan kedua tidak menolak GP lagi
        $this->post("/ibubapa/kedai/permohonan/$req", ['action' => 'approve'])->assertSessionHas('danger');
        $this->assertSame(50, Progress::totals($this->ali)['gp']);

        $this->assertSame(['pending' => 0, 'owed' => 1], Shop::waiting($this->fid));
        $this->asChild($this->ali)->get('/anak')->assertSee('1 ganjaran diluluskan');
        $this->asParent()->post("/ibubapa/kedai/permohonan/$req/serah")->assertSessionHas('success');
        $this->assertSame(['pending' => 0, 'owed' => 0], Shop::waiting($this->fid));
        $this->asChild($this->ali)->get('/anak/kedai')->assertSee('Telah diserahkan')->assertSee('Syabas');
    }

    public function test_child_cannot_promise_more_gp_than_available(): void
    {
        [$a, $b] = [$this->item(), $this->item(['name' => 'Buku', 'price' => 60])];
        Shop::request($this->fid, $this->ali, $a, null);
        $this->assertSame('short', $this->state($b));
        $this->refused(fn () => Shop::request($this->fid, $this->ali, $b, null), '10 GP lagi');
        $this->refused(fn () => Shop::request($this->fid, $this->ali, $a, null), 'sudah memohon');
        $this->refused(fn () => Shop::request($this->fid, $this->siti, $a, null), 'belum cukup');
    }

    public function test_approval_is_refused_if_balance_dropped(): void
    {
        $req = Shop::request($this->fid, $this->ali, $this->item(), null);
        $this->gp($this->ali, -80, 'deduction');
        $this->asParent()->get('/ibubapa/kedai')->assertSee('tidak lagi mencukupi');
        $this->post("/ibubapa/kedai/permohonan/$req", ['action' => 'approve'])->assertSessionHas('danger');
        $this->assertSame(70, Progress::totals($this->ali)['gp']);
        $this->assertSame('pending', DB::table('shop_requests')->value('status'));
    }

    public function test_rejection_needs_a_reason_and_costs_nothing(): void
    {
        $item = $this->item();
        $req = Shop::request($this->fid, $this->ali, $item, null);
        $this->asParent()->post("/ibubapa/kedai/permohonan/$req", ['action' => 'reject', 'message' => ' '])->assertSessionHas('danger');
        $this->post("/ibubapa/kedai/permohonan/$req", ['action' => 'reject', 'message' => 'Minggu depan ya'])->assertSessionHas('success');
        $this->assertSame(['gp' => 150, 'held' => 0, 'free' => 150], Shop::balance($this->ali));
        $this->assertSame('open', $this->state($item));
        // Sebab tidak dipaparkan di Utama, hanya di halaman kedai anak itu
        $this->asChild($this->ali)->get('/anak')->assertSee('Ada pesanan ayah atau ibu')->assertDontSee('Minggu depan ya');
        $this->get('/anak/kedai')->assertSee('Minggu depan ya');
    }

    public function test_refund_returns_gp_once_and_frees_the_limit(): void
    {
        $item = $this->item(['limit_per' => 'once']);
        $req = Shop::request($this->fid, $this->ali, $item, null);
        Shop::decide($this->fid, $this->pid, $req, true, null);
        Shop::give($this->fid, $req);
        $this->assertSame('limit', $this->state($item));
        $this->asParent()->post("/ibubapa/kedai/permohonan/$req/batal")->assertSessionHas('success');
        $this->post("/ibubapa/kedai/permohonan/$req/batal")->assertSessionHas('danger');
        $this->assertSame(['xp' => 150, 'gp' => 150], Progress::totals($this->ali));
        $this->assertSame(2, DB::table('point_transactions')->where('ref_key', "redeem:$req")->count());
        $this->assertSame('open', $this->state($item));
    }

    public function test_weekly_and_monthly_limits_reset(): void
    {
        $this->travelTo('2026-12-30 09:00:00'); // Rabu
        $this->gp($this->ali, 1000);
        [$w, $m] = [$this->item(['limit_per' => 'week']), $this->item(['limit_per' => 'month'])];
        $rows = fn () => DB::table('shop_requests');
        foreach ([$w, $m] as $i) {
            Shop::decide($this->fid, $this->pid, Shop::request($this->fid, $this->ali, $i, null), true, null);
        }
        $now = Shop::forChild($this->fid, $this->ali)['items'];
        $this->assertSame(['limit', 'limit'], [$now[$w]['state'], $now[$m]['state']]);
        $this->refused(fn () => Shop::request($this->fid, $this->ali, $w, null), 'sudah kamu tebus');
        // Had dikira menurut tarikh permohonan: minggu bermula Isnin, bulan bermula 1 hari bulan
        $rows()->where('item_id', $w)->update(['created_at' => date('Y-m-d', strtotime('monday this week')) . ' 00:00:01']);
        $rows()->where('item_id', $m)->update(['created_at' => date('Y-m-01') . ' 00:00:01']);
        $this->assertSame(['limit', 'limit'], [$this->state($w), $this->state($m)]);
        $rows()->where('item_id', $w)->update(['created_at' => date('Y-m-d', strtotime('monday this week -1 day')) . ' 23:59:00']);
        $rows()->where('item_id', $m)->update(['created_at' => date('Y-m-d', strtotime(date('Y-m-01') . ' -1 day')) . ' 23:59:00']);
        $this->assertSame(['open', 'open'], [$this->state($w), $this->state($m)]);
    }

    public function test_price_is_fixed_when_requested_and_hidden_items_stay_answerable(): void
    {
        $id = $this->item();
        $req = Shop::request($this->fid, $this->ali, $id, null);
        $this->asParent()->post("/ibubapa/kedai/$id/edit", ['name' => 'Menu', 'icon' => '🍕', 'price' => 140, 'children' => [$this->siti]])->assertSessionHas('success');
        $this->assertNull($this->state($id));
        $this->assertSame('short', $this->state($id, $this->siti));
        $this->post("/ibubapa/kedai/$id/papar")->assertSessionHas('success');
        $this->assertNull($this->state($id, $this->siti));
        $this->post("/ibubapa/kedai/$id/padam")->assertSessionHas('danger');
        Shop::decide($this->fid, $this->pid, $req, true, null);
        $this->assertSame(50, Progress::totals($this->ali)['gp']);
    }

    public function test_child_can_withdraw_only_own_pending_request(): void
    {
        $this->gp($this->siti, 200);
        $id = $this->item();
        $mine = Shop::request($this->fid, $this->ali, $id, null);
        $hers = Shop::request($this->fid, $this->siti, $id, 'Rahsia Siti');
        $this->asChild($this->ali)->get('/anak/kedai')->assertDontSee('Rahsia Siti');
        $this->post("/anak/kedai/$hers/tarik")->assertSessionHas('danger');
        $this->post("/anak/kedai/$mine/tarik")->assertSessionHas('success');
        $this->post("/anak/kedai/$mine/tarik")->assertSessionHas('danger');
        $this->assertSame(150, Shop::balance($this->ali)['free']);
        $this->assertSame('pending', DB::table('shop_requests')->where('id', $hers)->value('status'));
    }

    public function test_families_are_isolated_and_children_cannot_manage(): void
    {
        $o = FamilyService::create('Keluarga Lain', 'Ibu', 'ibu@contoh.my', 'rahsia123', 'ibu');
        $umar = $this->child($o['family_id'], 'Umar');
        $foreign = Shop::save($o['family_id'], $o['user_id'], ['name' => 'Rahsia', 'price' => 1], [$umar]);
        Sql::insert('point_transactions', ['family_id' => $o['family_id'], 'child_id' => $umar, 'xp' => 5, 'gp' => 5, 'source' => 'bonus', 'reason' => 'x']);
        $req = Shop::request($o['family_id'], $umar, $foreign, null);

        $this->asParent()->get('/ibubapa/kedai')->assertOk()->assertDontSee('Rahsia');
        $this->get("/ibubapa/kedai/$foreign/edit")->assertNotFound();
        $this->post("/ibubapa/kedai/$foreign/padam")->assertNotFound();
        foreach (["/ibubapa/kedai/permohonan/$req" => ['action' => 'approve'], "/ibubapa/kedai/permohonan/$req/serah" => [], "/ibubapa/kedai/permohonan/$req/batal" => []] as $url => $d) {
            $this->post($url, $d)->assertSessionHas('danger');
        }
        $this->post('/ibubapa/kedai/baru', ['name' => 'X', 'price' => 5, 'children' => [$umar]])->assertSessionHas('danger');
        $this->assertSame(5, Progress::totals($umar)['gp']);

        $this->asChild($this->ali)->post('/anak/kedai', ['item' => $foreign])->assertSessionHas('danger');
        $mine = Shop::request($this->fid, $this->ali, $this->item(), null);
        $this->post("/ibubapa/kedai/permohonan/$mine", ['action' => 'approve'])->assertRedirect('/anak');
        $this->assertSame(150, Progress::totals($this->ali)['gp']);
    }

    public function test_items_for_all_include_children_added_later(): void
    {
        [$all, $one] = [$this->item(), $this->item([], [$this->ali])];
        $new = $this->child($this->fid, 'Hana');
        $this->assertSame([$all], array_keys(Shop::forChild($this->fid, $new)['items']));
        $this->assertSame([$all, $one], array_keys(Shop::forChild($this->fid, $this->ali)['items']));
        $this->asParent()->get("/ibubapa/kedai/$one/edit")->assertOk();
        $this->get('/ibubapa/kedai/baru')->assertOk()->assertSee('Pilih menu makan malam');
        $this->post("/ibubapa/kedai/$one/padam")->assertSessionHas('success');
    }
}
