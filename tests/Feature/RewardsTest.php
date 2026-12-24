<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FamilyService;
use App\Services\Progress;
use App\Services\Rewards;
use App\Services\Settings;
use App\Services\Tracker;
use App\Support\Sql;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Thawab: sasaran ganjaran perseorangan dan kumpulan. */
class RewardsTest extends TestCase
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

    private function day(int $offset): string
    {
        return date('Y-m-d', strtotime("$offset days"));
    }

    /** Beri GP pada tarikh tertentu. */
    private function gp(int $child, int $n, int $offset = 0, string $source = 'spontaneous', ?string $ref = null): int
    {
        return Sql::insert('point_transactions', ['family_id' => $this->fid, 'child_id' => $child, 'xp' => max(0, $n), 'gp' => $n,
            'source' => $source, 'ref_key' => $ref, 'reason' => 'ujian', 'created_at' => $this->day($offset) . ' 10:00:00']);
    }

    private function goal(array $o = [], ?array $children = null): int
    {
        return Rewards::save($this->fid, $this->pid, $o + ['scope' => 'individual', 'title' => 'Sasaran', 'reward' => 'Buku', 'icon' => '📚',
            'target_gp' => 100, 'period' => 'week', 'starts_on' => $this->day(0)], $children ?? [$this->ali => null]);
    }

    private function counts(): array
    {
        return array_map('count', Rewards::board($this->fid));
    }

    public function test_individual_goal_is_reached_given_once_and_costs_no_points(): void
    {
        $this->asParent();
        $this->post('/ibubapa/ganjaran/baru', ['scope' => 'individual', 'title' => 'Minggu Istiqamah', 'reward' => 'Pilih menu', 'icon' => '🍽️',
            'children' => [$this->ali, $this->siti], 'targets' => [$this->siti => 40], 'target_gp' => 100, 'period' => 'week', 'starts_on' => today_str()])
            ->assertSessionHas('success');
        $gid = (int) DB::table('reward_goals')->value('id');
        $this->gp($this->ali, 60);
        $this->gp($this->siti, 45);
        $this->gp($this->ali, 500, -1); // sebelum tempoh bermula

        $b = Rewards::board($this->fid);
        $this->assertSame([$this->siti], array_column($b['waiting'], 'child_id'));
        $this->assertSame(60, $b['running'][0]['gp']);

        $give = fn ($c) => $this->post("/ibubapa/ganjaran/$gid/serah", ['child_id' => $c, 'start' => today_str(), 'message' => 'Syabas Siti']);
        $give($this->ali)->assertSessionHas('danger');
        $give($this->siti)->assertSessionHas('success');
        $give($this->siti)->assertSessionHas('danger');
        $this->assertDatabaseCount('reward_awards', 1);
        $this->assertSame(['xp' => 45, 'gp' => 45], Progress::totals($this->siti));

        $this->get('/ibubapa/ganjaran')->assertOk()->assertSee('Minggu Istiqamah')->assertSee('Syabas Siti');
        $this->asChild($this->siti)->get('/anak/ganjaran')->assertOk()->assertSee('Syabas Siti');
        // Adik-beradik tidak melihat ganjaran perseorangan orang lain
        $this->asChild($this->ali)->get('/anak/ganjaran')->assertOk()->assertDontSee('Syabas Siti')->assertDontSee('Siti')->assertSee('60 / 100');
        $this->get('/anak')->assertOk()->assertSee('Minggu Istiqamah');

        $this->asParent()->post('/ibubapa/ganjaran/serahan/' . DB::table('reward_awards')->value('id') . '/batal')->assertSessionHas('success');
        $this->assertSame(1, $this->counts()['waiting']);
    }

    public function test_group_goal_sums_members_and_can_require_a_minimum_each(): void
    {
        $gid = $this->goal(['scope' => 'group', 'title' => 'Misi Berkelah', 'min_each' => 30], [$this->ali => null, $this->siti => null]);
        $this->gp($this->ali, 90);
        $this->gp($this->siti, 20);
        $u = Rewards::board($this->fid)['running'][0];
        $this->assertSame([110, 100, [$this->siti]], [$u['gp'], $u['pct'], $u['short']]);
        // Anak melihat sumbangannya sendiri dan jumlah, bukan angka adik-beradik
        $this->asChild($this->siti)->get('/anak/ganjaran')->assertSee('10 GP lagi')->assertDontSee('Ali 90');
        $this->asParent()->get('/ibubapa/ganjaran')->assertSee('Ali 90');

        $this->gp($this->siti, 10);
        $this->assertSame(1, $this->counts()['waiting']);
        $this->post("/ibubapa/ganjaran/$gid/serah", ['start' => today_str()])->assertSessionHas('success');
        $this->assertDatabaseHas('reward_awards', ['goal_id' => $gid, 'child_id' => null, 'gp' => 120]);
        foreach ([$this->ali, $this->siti] as $c) {
            $this->asChild($c)->get('/anak/ganjaran')->assertSee('bersama kumpulan');
        }
    }

    public function test_deductions_only_count_when_the_parent_chooses_so(): void
    {
        $this->goal();
        $this->goal(['count_deductions' => 1]);
        $this->gp($this->ali, 110);
        $tx = $this->gp($this->ali, -30, 0, 'deduction');
        $gp = fn () => collect(array_merge(...array_values(Rewards::board($this->fid))))->mapWithKeys(fn ($u) => [(int) $u['goal']['count_deductions'] => $u['gp']])->sortKeys()->all();
        $this->assertSame([110, 80], $gp());
        // Pemulihan tidak dikira sebagai GP baharu, tetapi menutup semula potongan
        Tracker::restore($this->fid, $this->pid, $tx, "Pemulihan: ujian");
        $this->assertSame([110, 110], $gp());
        // Pemulihan sebahagian dengan akhiran, dan pemulihan bagi potongan minggu lepas tidak menambah minggu ini
        $old = $this->gp($this->ali, -50, -9, 'deduction');
        $this->gp($this->ali, 50, 0, 'restore', "restore:$old:2");
        $this->assertSame([110, 110], $gp());
    }

    public function test_cancelled_bonus_leaves_the_period_it_was_given_in(): void
    {
        $this->goal();
        $this->gp($this->ali, 110);
        $tx = $this->gp($this->ali, 30);
        $old = $this->gp($this->ali, 50, -9);
        DB::table('point_transactions')->whereIn('id', [$tx, $old])->update(['source' => 'spontaneous']);
        Tracker::cancelBonus($this->fid, $this->pid, $tx);
        Tracker::cancelBonus($this->fid, $this->pid, $old); // markah minggu lepas: minggu ini tidak terjejas
        $this->assertSame(110, Rewards::board($this->fid)['waiting'][0]['gp']);
    }

    public function test_points_count_on_the_day_of_the_activity_not_the_day_recorded(): void
    {
        $act = (int) DB::table('activities')->where('family_id', $this->fid)->where('kind', 'scheduled')->where('per_unit', 0)->value('id');
        Sql::insert('activity_assignments', ['family_id' => $this->fid, 'activity_id' => $act, 'child_id' => $this->ali]);
        $points = (int) DB::table('activities')->where('id', $act)->value('points');
        $gid = $this->goal(['period' => 'days', 'days' => 1, 'target_gp' => $points]);
        // Tempoh sehari yang tamat semalam
        DB::table('reward_goals')->where('id', $gid)->update(['starts_on' => $this->day(-1)]);
        DB::table('activity_assignments')->update(['created_at' => $this->day(-2)]);
        $this->assertSame(1, $this->counts()['missed']);
        // Direkod sehari lewat: tempoh semalam menjadi tercapai (bonus harian turut dikira pada hari amalan)
        Tracker::parentSet($this->fid, $this->pid, $this->ali, $act, $this->day(-1), 'done');
        $this->assertSame($points + Settings::int($this->fid, 'daily_bonus'), Rewards::board($this->fid)['waiting'][0]['gp']);
        // Rekod dikosongkan: tidak lagi dikira
        Tracker::parentSet($this->fid, $this->pid, $this->ali, $act, $this->day(-1), 'clear');
        $this->assertSame(0, Rewards::board($this->fid)['missed'][0]['gp']);
    }

    public function test_periods_repeat_and_months_do_not_drift(): void
    {
        $m = ['period' => 'month', 'starts_on' => '2027-01-31', 'days' => null, 'ends_on' => null];
        $this->assertSame(['2027-01-31', '2027-02-27'], Rewards::period($m, 0));
        $this->assertSame(['2027-02-28', '2027-03-30'], Rewards::period($m, 1));
        $this->assertSame(['2027-03-31', '2027-04-29'], Rewards::period($m, 2));

        $gid = $this->goal(['starts_on' => $this->day(-8), 'is_recurring' => 1]);
        $this->gp($this->ali, 100, -5);
        $this->gp($this->ali, 40);
        $this->assertSame(['upcoming' => 0, 'running' => 1, 'waiting' => 1, 'missed' => 0], $this->counts());
        // Dihentikan: ganjaran yang sudah tercapai tetap terhutang
        Rewards::stop(Rewards::goal($this->fid, $gid));
        $this->assertSame(['upcoming' => 0, 'running' => 0, 'waiting' => 1, 'missed' => 0], $this->counts());

        $this->goal(['starts_on' => $this->day(3)]);
        $this->assertSame(1, $this->counts()['upcoming']);
    }

    public function test_terms_lock_after_first_period_and_given_goals_cannot_be_deleted(): void
    {
        $gid = $this->goal();
        $this->asParent();
        $form = ['scope' => 'individual', 'title' => 'Baharu', 'reward' => 'Basikal', 'icon' => '🚲', 'children' => [$this->ali], 'target_gp' => 70, 'period' => 'week', 'starts_on' => today_str()];
        $this->post("/ibubapa/ganjaran/$gid/edit", $form)->assertSessionHas('success');
        $this->assertDatabaseHas('reward_goals', ['id' => $gid, 'target_gp' => 70]);
        $this->gp($this->ali, 70);
        $this->post("/ibubapa/ganjaran/$gid/serah", ['child_id' => $this->ali, 'start' => today_str()])->assertSessionHas('success');
        $this->get("/ibubapa/ganjaran/$gid/edit")->assertOk()->assertSee('dikunci');
        $this->post("/ibubapa/ganjaran/$gid/edit", ['title' => 'Nama lain', 'target_gp' => 9999] + $form)->assertSessionHas('success');
        $this->assertDatabaseHas('reward_goals', ['id' => $gid, 'target_gp' => 70, 'title' => 'Nama lain']);
        $this->post("/ibubapa/ganjaran/$gid/padam")->assertSessionHas('danger');
        $this->assertDatabaseHas('reward_goals', ['id' => $gid]);
        $other = $this->goal();
        $this->post("/ibubapa/ganjaran/$other/padam")->assertSessionHas('success');
        $this->assertDatabaseMissing('reward_goals', ['id' => $other]);
    }

    public function test_validation_and_family_isolation(): void
    {
        $other = FamilyService::create('Lain', 'Ibu', 'ibu@contoh.my', 'rahsia123', 'ibu');
        $stranger = $this->child($other['family_id'], 'Zaid');
        $foreign = Rewards::save($other['family_id'], $other['user_id'], ['scope' => 'individual', 'title' => 'Rahsia', 'reward' => 'X', 'icon' => '🎁', 'target_gp' => 1, 'period' => 'week', 'starts_on' => today_str()], [$stranger => null]);
        $form = ['scope' => 'group', 'title' => 'T', 'reward' => 'R', 'target_gp' => 100, 'period' => 'week', 'starts_on' => today_str()];
        $this->asParent();
        $this->get('/ibubapa/ganjaran/baru?jenis=kumpulan')->assertOk();
        $this->post('/ibubapa/ganjaran/baru', $form + ['children' => [$this->ali, $stranger]])->assertSessionHas('danger');
        $this->post('/ibubapa/ganjaran/baru', $form + ['children' => [$this->ali]])->assertSessionHas('danger');
        $this->post('/ibubapa/ganjaran/baru', $form + ['children' => [$this->ali, $this->siti], 'min_each' => 60])->assertSessionHas('danger');
        $this->post('/ibubapa/ganjaran/baru', ['period' => 'date'] + $form + ['children' => [$this->ali, $this->siti]])->assertSessionHasErrors('ends_on');
        $this->post('/ibubapa/ganjaran/baru', ['period' => 'days'] + $form + ['children' => [$this->ali, $this->siti]])->assertSessionHasErrors('days');
        $this->assertDatabaseCount('reward_goals', 1);
        $this->get('/ibubapa/ganjaran')->assertDontSee('Rahsia');
        $this->get("/ibubapa/ganjaran/$foreign/edit")->assertNotFound();
        foreach (['henti', 'padam'] as $a) {
            $this->post("/ibubapa/ganjaran/$foreign/$a")->assertNotFound();
        }
        $this->post("/ibubapa/ganjaran/$foreign/serah", ['child_id' => $stranger, 'start' => today_str()])->assertNotFound();
        $this->asChild($this->ali)->get('/ibubapa/ganjaran')->assertRedirect();
    }
}
