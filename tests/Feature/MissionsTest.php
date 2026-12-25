<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Badges;
use App\Services\FamilyService;
use App\Services\Missions;
use App\Services\Progress;
use App\Services\Rewards;
use App\Services\Settings;
use App\Services\Tracker;
use App\Support\Hijri;
use App\Support\Sql;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/** Misi khas: tugasan, uzur, misi bersama, pengesahan dan lencana Wira Ramadan. */
class MissionsTest extends TestCase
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

    private function task(array $o = []): array
    {
        return $o + ['name' => 'Subuh berjemaah', 'icon' => '🌅', 'measure' => 'daily', 'target' => null, 'unit' => null];
    }

    /** Cipta misi; $from dan $to ialah bilangan hari dari hari ini. */
    private function mission(array $tasks, int $from = -2, int $to = 0, array $o = [], ?array $kids = null): array
    {
        $id = Missions::save($this->fid, $this->pid, $o + ['scope' => 'individual', 'title' => 'Misi Ujian', 'icon' => '🎯',
            'starts_on' => $this->day($from), 'ends_on' => $this->day($to), 'bonus' => 50, 'tasks' => $tasks], $kids ?? [$this->ali]);
        return Missions::find($this->fid, $id);
    }

    private function tick(array $m, int $offset, string $status = 'done', int $qty = 1, ?int $kid = null, int $n = 0): void
    {
        Missions::tick($this->fid, $this->pid, true, $kid ?? $this->ali, array_keys($m['tasks'])[$n], $this->day($offset), $status, $qty);
    }

    /** Tetapkan amalan templat kepada anak-anak dan pulangkan idnya. */
    private function assign(string $name, array $kids, int $mask = 127): int
    {
        $aid = (int) Sql::value('SELECT id FROM activities WHERE family_id = ? AND name = ?', [$this->fid, $name]);
        foreach ($kids as $k) {
            Sql::insert('activity_assignments', ['family_id' => $this->fid, 'activity_id' => $aid, 'child_id' => $k, 'days_mask' => $mask, 'target_qty' => 2, 'created_at' => now()->subDays(60)]);
        }
        return $aid;
    }

    private function state(?int $child = null): array
    {
        return array_map('count', Missions::board($this->fid, $child));
    }

    private function progress(array $m, int $n = 0): array
    {
        $p = array_values(Missions::forChild($m, $this->ali)['tasks'])[$n];
        return [$p['have'], $p['need'], $p['ok']];
    }

    public function test_parent_creates_child_ticks_and_confirmation_pays_once(): void
    {
        $this->asParent()->post(route('parent.missions.create'), ['scope' => 'individual', 'title' => 'Dua Hari', 'icon' => '🌅', 'children' => [$this->ali, $this->siti],
            'starts_on' => $this->day(-1), 'ends_on' => today_str(), 'bonus' => 40, 't' => [['name' => 'Subuh berjemaah', 'icon' => '🌅', 'measure' => 'daily']]])
            ->assertRedirect(route('parent.missions'))->assertSessionHas('success');
        $mid = (int) DB::table('missions')->value('id');
        $tid = (int) DB::table('mission_tasks')->value('id');

        $this->asChild($this->ali)->get(route('child.missions'))->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('Subuh berjemaah')->assertDontSee('Siti');
        $this->postJson(route('child.missions'), ['task' => $tid, 'date' => $this->day(-1), 'status' => 'done'])->assertOk()->assertJson(['ok' => true, 'status' => 'done']);
        $this->assertSame(0, $this->state()['waiting']);
        $this->asParent()->post(route('parent.missions.confirm', $mid), ['child_id' => $this->ali])->assertSessionHas('danger');
        $this->asChild($this->ali)->postJson(route('child.missions'), ['task' => $tid, 'date' => today_str(), 'status' => 'done'])->assertOk();
        $this->get(route('child.home'))->assertOk()->assertSee('Misi cukup');
        $this->assertSame(['xp' => 0, 'gp' => 0], Progress::totals($this->ali));

        $this->asParent()->get(route('parent.home'))->assertSee('1 misi telah cukup');
        $this->post(route('parent.missions.confirm', $mid), ['child_id' => $this->ali, 'message' => 'Bangga dengan Ali'])->assertSessionHas('success');
        $this->post(route('parent.missions.confirm', $mid), ['child_id' => $this->ali])->assertSessionHas('danger');
        $this->assertSame(['xp' => 40, 'gp' => 40], Progress::totals($this->ali));
        $this->assertSame(['xp' => 0, 'gp' => 0], Progress::totals($this->siti));
        $this->get(route('parent.missions'))->assertOk()->assertSee('Bangga dengan Ali');
        $this->asChild($this->siti)->get(route('child.missions'))->assertDontSee('Bangga dengan Ali');
        $this->asChild($this->ali)->get(route('child.missions'))->assertSee('Bangga dengan Ali');
        $this->postJson(route('child.missions'), ['task' => $tid, 'date' => today_str(), 'status' => 'clear'])->assertStatus(422);

        // Batal: bonus ditarik balik, misi kembali menunggu, dan boleh disahkan semula
        $this->asParent()->post(route('parent.missions.unconfirm', $mid), ['child_id' => $this->ali])->assertSessionHas('success');
        $this->assertSame(['xp' => 0, 'gp' => 0], Progress::totals($this->ali));
        $this->assertSame(1, $this->state()['waiting']);
        Missions::confirm($this->fid, $this->pid, $mid, $this->ali, null);
        $this->assertSame(['xp' => 40, 'gp' => 40], Progress::totals($this->ali));
    }

    public function test_excused_days_reduce_the_need_but_an_all_excused_mission_is_not_done(): void
    {
        $m = $this->mission([$this->task()]);
        foreach ([-2, -1, 0] as $d) {
            $this->tick($m, $d, 'excused');
        }
        $this->assertSame(0, $this->state()['waiting']);
        $this->tick($m, 0);
        $this->assertSame([1, 1, true], $this->progress($m));
        $this->assertSame(1, $this->state()['waiting']);
        $this->tick($m, -1, 'clear');
        $this->assertSame([1, 2, false], $this->progress($m));
    }

    public function test_streak_breaks_on_missed_days_and_survives_excused_days(): void
    {
        $m = $this->mission([$this->task(['measure' => 'streak', 'target' => 3])], -5, 1);
        foreach ([-5, -4, -2, -1] as $d) {
            $this->tick($m, $d);
        }
        $this->assertSame([2, 3, false], $this->progress($m));
        $this->tick($m, -3, 'excused');
        $this->assertSame([4, 3, true], $this->progress($m));
    }

    public function test_total_and_once_tasks(): void
    {
        $m = $this->mission([$this->task(['name' => 'Surah al-Mulk', 'measure' => 'total', 'target' => 30, 'unit' => 'ayat']), $this->task(['name' => 'Baca buku', 'measure' => 'once'])]);
        $this->tick($m, -2, 'done', 20);
        $this->tick($m, -2, 'done', 15); // menggantikan jumlah hari itu, bukan menambah
        $this->assertSame([15, 30, false], $this->progress($m));
        $this->assertSame(25, Missions::board($this->fid)['running'][0]['pct']);
        $this->tick($m, 0, 'done', 15);
        $this->assertSame([30, 30, true], $this->progress($m));
        $this->assertSame(0, $this->state()['waiting']);
        $this->tick($m, -1, n: 1);
        $this->assertSame(1, $this->state()['waiting']);
        $this->assertSame(today_str(), Missions::board($this->fid)['waiting'][0]['completed_on']);
    }

    public function test_linked_activity_counts_accepted_records_on_scheduled_days(): void
    {
        $off = $this->day(-1);
        $aid = $this->assign('Menghafaz al-Quran', [$this->ali], 127 & ~day_bit($off));
        $m = $this->mission([$this->task(['activity_id' => $aid]), $this->task(['activity_id' => $aid, 'measure' => 'total', 'target' => 5])]);
        $this->assertSame('Menghafaz al-Quran', array_values($m['tasks'])[0]['name']);
        $this->assertSame('ayat', array_values($m['tasks'])[1]['unit']);
        $this->assertSame([0, 2, false], $this->progress($m));
        Tracker::parentSet($this->fid, $this->pid, $this->ali, $aid, $this->day(-2), 'done', 4);
        // Menunggu pengesahan belum dikira
        Tracker::childRecord($this->fid, $this->ali, $aid, today_str(), 'done', 2, null, null,
            ['details' => ['type' => 'quran', 'fields' => [], 'rows' => [['surah' => 67, 'dari' => 1, 'hingga' => 2]]]]);
        $this->assertSame([1, 2, false], $this->progress($m));
        $this->assertSame([4, 5, false], $this->progress($m, 1));
        $this->asChild($this->ali)->get(route('child.missions'))->assertOk()->assertSee('Rekod di Amalan');
        Tracker::decide($this->fid, $this->pid, (int) DB::table('activity_logs')->where('status', 'pending')->value('id'), true);
        $this->assertSame([2, 2, true], $this->progress($m));
        $this->assertSame([6, 5, true], $this->progress($m, 1));
        $this->expectException(RuntimeException::class);
        $this->tick($m, 0);
    }

    public function test_linked_activity_must_be_assigned_to_every_child(): void
    {
        $aid = $this->assign('Membaca al-Quran', [$this->ali]);
        try {
            $this->mission([$this->task(['activity_id' => $aid])], kids: [$this->ali, $this->siti]);
            $this->fail('Sepatutnya ditolak.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Siti', $e->getMessage());
            $this->assertStringNotContainsString('Ali', $e->getMessage());
        }
        $this->assertDatabaseCount('missions', 0);
    }

    public function test_group_mission_pools_totals_but_each_child_completes_daily_tasks(): void
    {
        $aid = $this->assign('Membaca al-Quran', [$this->ali, $this->siti]);
        $m = $this->mission([$this->task(['activity_id' => $aid, 'measure' => 'total', 'target' => 10]), $this->task(['name' => 'Kemas rumah', 'measure' => 'days', 'target' => 1])],
            o: ['scope' => 'group'], kids: [$this->ali, $this->siti]);
        Tracker::parentSet($this->fid, $this->pid, $this->ali, $aid, $this->day(-1), 'done', 9);
        Tracker::parentSet($this->fid, $this->pid, $this->siti, $aid, $this->day(-1), 'partial', 1);
        $this->tick($m, 0, n: 1);
        $u = Missions::board($this->fid)['running'][0];
        $this->assertSame([10, 10, true], [array_values($u['tasks'])[0]['have'], array_values($u['tasks'])[0]['need'], array_values($u['tasks'])[0]['ok']]);
        $this->assertSame(75, $u['pct']);
        $this->asChild($this->ali)->get(route('child.missions'))->assertOk()->assertSee('sumbangan saya 9')->assertSee('bahagian kamu cukup');
        $this->tick($m, 0, kid: $this->siti, n: 1);
        $before = [Progress::totals($this->ali)['xp'], Progress::totals($this->siti)['xp']];
        $this->asParent()->get(route('parent.missions'))->assertOk();
        $this->post(route('parent.missions.confirm', $m['id']))->assertSessionHas('success');
        $this->assertSame([$before[0] + 50, $before[1] + 50], [Progress::totals($this->ali)['xp'], Progress::totals($this->siti)['xp']]);
        $this->assertSame(0, $this->state()['waiting']);
        // Batal bagi seorang bermaksud batal bagi semua
        $this->post(route('parent.missions.unconfirm', $m['id']), ['child_id' => $this->ali]);
        $this->assertDatabaseCount('mission_awards', 0);
        $this->assertSame($before[1], Progress::totals($this->siti)['xp']);
    }

    public function test_child_limits_own_ticks_only_recent_days_and_not_parent_records(): void
    {
        $m = $this->mission([$this->task()], -10, 3);
        $tid = array_key_first($m['tasks']);
        $post = fn (int $d, string $s = 'done') => $this->asChild($this->ali)->postJson(route('child.missions'), ['task' => $tid, 'date' => $this->day($d), 'status' => $s]);
        $post(-10)->assertStatus(422);
        $post(1)->assertStatus(422);
        $post(0, 'excused')->assertStatus(422);
        $this->tick($m, 0, 'excused');
        $post(0)->assertStatus(422);
        $this->asChild($this->siti)->postJson(route('child.missions'), ['task' => $tid, 'date' => today_str(), 'status' => 'done'])->assertStatus(422);
        $this->assertDatabaseCount('mission_ticks', 1);
        // Ibu bapa melihat paparan anak tidak boleh menanda
        $this->asParent()->withSession(['view_child' => $this->ali])->postJson(route('child.missions'), ['task' => $tid, 'date' => $this->day(-1), 'status' => 'done'])->assertForbidden();
        $this->asParent()->withSession(['view_child' => $this->ali])->get(route('child.missions'))->assertOk();
    }

    public function test_families_are_isolated(): void
    {
        $o = FamilyService::create('Keluarga Lain', 'Ibu', 'ibu@contoh.my', 'rahsia123', 'ibu');
        $zaid = $this->child($o['family_id'], 'Zaid');
        $mid = Missions::save($o['family_id'], $o['user_id'], ['scope' => 'individual', 'title' => 'Rahsia', 'starts_on' => today_str(), 'ends_on' => today_str(), 'tasks' => [$this->task()]], [$zaid]);
        $tid = (int) DB::table('mission_tasks')->value('id');
        $mine = $this->mission([$this->task()]);
        $this->asParent();
        $this->get(route('parent.missions'))->assertDontSee('Rahsia');
        $this->get(route('parent.missions.edit', $mid))->assertNotFound();
        $this->get(route('parent.missions.create', ['salin' => $mid]))->assertNotFound();
        $this->get(route('parent.missions.show', [$mid, $zaid]))->assertNotFound();
        $this->get(route('parent.missions.show', [$mine['id'], $zaid]))->assertNotFound();
        $this->post(route('parent.missions.show', [$mine['id'], $this->ali]), ['task' => $tid, 'date' => today_str(), 'status' => 'done'])->assertNotFound();
        foreach (['stop', 'delete', 'confirm', 'unconfirm'] as $r) {
            $this->post(route("parent.missions.$r", $mid))->assertNotFound();
        }
        $this->post(route('parent.missions.create'), ['scope' => 'individual', 'title' => 'x', 'children' => [$zaid], 'starts_on' => today_str(), 'ends_on' => today_str(), 't' => [$this->task()]])->assertSessionHas('danger');
        $theirAct = (int) Sql::value('SELECT id FROM activities WHERE family_id = ? LIMIT 1', [$o['family_id']]);
        $this->post(route('parent.missions.create'), ['scope' => 'individual', 'title' => 'x', 'children' => [$this->ali], 'starts_on' => today_str(), 'ends_on' => today_str(), 't' => [$this->task(['activity_id' => $theirAct])]])->assertSessionHas('danger');
        $this->assertDatabaseCount('missions', 2);
        $this->asChild($this->ali)->postJson(route('child.missions'), ['task' => $tid, 'date' => today_str(), 'status' => 'done'])->assertStatus(422);
        $this->assertDatabaseCount('mission_ticks', 0);
    }

    public function test_editing_keeps_ticks_and_terms_lock_after_the_mission(): void
    {
        $m = $this->mission([$this->task(), $this->task(['name' => 'Dibuang'])], -2, 5);
        $tid = array_key_first($m['tasks']);
        $this->tick($m, 0);
        $form = ['scope' => 'individual', 'title' => 'Nama Baharu', 'children' => [$this->ali, $this->siti], 'starts_on' => $this->day(-2), 'ends_on' => $this->day(2), 'bonus' => 10,
            't' => [['id' => $tid, 'name' => 'Subuh', 'measure' => 'days', 'target' => 1]]];
        $this->asParent()->post(route('parent.missions.edit', $m['id']), $form)->assertSessionHas('success');
        $m = Missions::find($this->fid, (int) $m['id']);
        $this->assertSame([$tid], array_keys($m['tasks']));
        $this->assertSame([1, 1, true], $this->progress($m));
        $this->post(route('parent.missions.confirm', $m['id']), ['child_id' => $this->ali])->assertSessionHas('success');
        $this->post(route('parent.missions.edit', $m['id']), ['title' => 'Tukar', 'bonus' => 999] + $form)->assertSessionHas('success');
        $m = Missions::find($this->fid, (int) $m['id']);
        $this->assertSame(['Tukar', 10], [$m['title'], (int) $m['bonus']]);
        $this->get(route('parent.missions.edit', $m['id']))->assertOk()->assertSee('dikunci');
        $this->post(route('parent.missions.delete', $m['id']))->assertSessionHas('danger');
        // Siti belum cukup: berhenti tidak memaparkan misinya lagi
        $this->post(route('parent.missions.stop', $m['id']))->assertSessionHas('success');
        $this->assertSame(['upcoming' => 0, 'running' => 0, 'waiting' => 0, 'ended' => 0], $this->state($this->siti));
    }

    public function test_validation_messages(): void
    {
        $this->asParent();
        $base = ['scope' => 'individual', 'title' => 'x', 'children' => [$this->ali], 'starts_on' => today_str(), 'ends_on' => $this->day(6)];
        $this->post(route('parent.missions.create'), $base)->assertSessionHasErrors('t');
        $this->post(route('parent.missions.create'), $base + ['t' => [$this->task(['measure' => 'days', 'target' => 8])]])->assertSessionHas('danger');
        $this->post(route('parent.missions.create'), $base + ['t' => [$this->task(['measure' => 'total'])]])->assertSessionHas('danger');
        $this->post(route('parent.missions.create'), $base + ['t' => [$this->task(['name' => ''])]])->assertSessionHas('danger');
        $this->post(route('parent.missions.create'), ['scope' => 'group'] + $base + ['t' => [$this->task()]])->assertSessionHas('danger');
        $this->post(route('parent.missions.create'), ['ends_on' => $this->day(200)] + $base + ['t' => [$this->task()]])->assertSessionHas('danger');
        $this->assertDatabaseCount('missions', 0);
    }

    public function test_ended_missions_encourage_the_child_and_can_be_corrected_by_parent(): void
    {
        $m = $this->mission([$this->task()]);
        $this->tick($m, -2);
        DB::table('missions')->update(['starts_on' => $this->day(-3), 'ends_on' => $this->day(-1)]);
        $m = Missions::find($this->fid, (int) $m['id']);
        $this->assertSame(1, $this->state()['ended']);
        $this->asChild($this->ali)->get(route('child.missions'))->assertOk()->assertSee('Setiap usaha kamu tetap bernilai')->assertSee('1 / 3 hari');
        $this->get(route('child.home'))->assertDontSee('Misi Ujian');
        $url = route('parent.missions.show', [$m['id'], $this->ali]);
        $this->asParent()->get($url)->assertOk()->assertSee('Betulkan satu hari');
        foreach ([-3, -1] as $d) {
            $this->post($url, ['task' => array_key_first($m['tasks']), 'date' => $this->day($d), 'status' => 'done'])->assertSessionHas('success');
        }
        $this->post($url, ['task' => array_key_first($m['tasks']), 'date' => today_str(), 'status' => 'done'])->assertSessionHas('danger');
        $this->assertSame(1, $this->state()['waiting']);
    }

    public function test_bonus_counts_toward_reward_goal_on_the_completion_day(): void
    {
        $m = $this->mission([$this->task(['measure' => 'once'])], -5, 0);
        $this->tick($m, -3);
        Missions::confirm($this->fid, $this->pid, (int) $m['id'], $this->ali, null);
        $gp = Rewards::dailyGp($this->fid, $this->day(-5))[$this->ali];
        $this->assertSame([$this->day(-3) => ['earned' => 50, 'net' => 50]], $gp);
        Missions::unconfirm($this->fid, $this->pid, (int) $m['id'], $this->ali);
        $this->assertSame([], Rewards::dailyGp($this->fid, $this->day(-5)));
    }

    public function test_ramadan_mission_gives_the_badge_once_a_year(): void
    {
        [$start, $end] = Missions::ramadan();
        $this->assertSame([9, 1], array_slice(Hijri::from($start), 1));
        $this->assertSame(10, Hijri::from(date('Y-m-d', strtotime("$end +1 day")))[1]);
        $form = ['scope' => 'individual', 'title' => 'Ramadan', 'children' => [$this->ali], 'is_ramadan' => 1, 't' => [$this->task(['name' => 'Berpuasa', 'measure' => 'days', 'target' => 2])]];
        $this->asParent()->post(route('parent.missions.create'), $form + ['starts_on' => date('Y-m-d', strtotime("$end +5 days")), 'ends_on' => date('Y-m-d', strtotime("$end +30 days"))])->assertSessionHas('danger');

        // Dua misi dalam Ramadan yang sama dikira sekali sahaja
        foreach (['Ramadan', 'Ramadan kedua'] as $title) {
            $id = Missions::save($this->fid, $this->pid, ['title' => $title, 'starts_on' => $start, 'ends_on' => $end, 'tasks' => $form['t'], 'bonus' => 0] + $form, [$this->ali]);
            Sql::insert('mission_awards', ['family_id' => $this->fid, 'mission_id' => $id, 'child_id' => $this->ali, 'completed_on' => $start, 'bonus' => 0]);
            Badges::sync($this->fid, $this->ali);
        }
        $this->assertSame(1, Missions::ramadanCount($this->ali));
        $this->assertSame(1, Badges::forChild($this->fid, $this->ali)['a_ramadan']['level']);
        Missions::unconfirm($this->fid, $this->pid, $id, $this->ali);
        $this->assertArrayHasKey('a_ramadan', Badges::forChild($this->fid, $this->ali));
        Missions::unconfirm($this->fid, $this->pid, $id - 1, $this->ali);
        $this->assertArrayNotHasKey('a_ramadan', Badges::forChild($this->fid, $this->ali));
    }

    public function test_every_example_opens_and_can_be_saved(): void
    {
        $this->assign('Membaca al-Quran', [$this->ali, $this->siti]);
        foreach (Missions::ideas($this->fid) as $key => $i) {
            $this->asParent()->get(route('parent.missions.create', ['contoh' => $key]))->assertOk()->assertSee($i['title']);
            $this->post(route('parent.missions.create'), ['scope' => $i['scope'], 'title' => $i['title'], 'icon' => $i['icon'], 'children' => [$this->ali, $this->siti],
                'starts_on' => $i['starts_on'], 'ends_on' => $i['ends_on'], 'bonus' => 50, 'is_ramadan' => $i['is_ramadan'], 't' => $i['tasks']])->assertSessionHasNoErrors()->assertSessionMissing('danger');
        }
        $this->get(route('parent.missions'))->assertOk()->assertSee('Akan datang');
        $this->get(route('parent.missions.create', ['salin' => DB::table('missions')->value('id')]))->assertOk();
        $this->asChild($this->ali)->get(route('child.missions'))->assertOk();
    }
}
