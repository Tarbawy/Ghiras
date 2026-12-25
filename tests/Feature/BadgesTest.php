<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Badges;
use App\Services\FamilyService;
use App\Services\Progress;
use App\Services\Settings;
use App\Services\Tracker;
use App\Support\Sql;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/** Lencana sahsiah, ciptaan keluarga dan automatik. */
class BadgesTest extends TestCase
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

    /** Tetapkan amalan templat kepada Ali dan pulangkan idnya. */
    private function assign(string $name, int $mask = 127): int
    {
        $aid = (int) Sql::value('SELECT id FROM activities WHERE family_id = ? AND name = ?', [$this->fid, $name]);
        Sql::insert('activity_assignments', ['family_id' => $this->fid, 'activity_id' => $aid, 'child_id' => $this->ali, 'days_mask' => $mask,
            'created_at' => now()->subDays(200)]);
        return $aid;
    }

    private function log(int $aid, int $daysAgo, string $status = 'done', array $extra = []): void
    {
        Sql::insert('activity_logs', $extra + ['family_id' => $this->fid, 'child_id' => $this->ali, 'activity_id' => $aid,
            'log_date' => date('Y-m-d', strtotime("-$daysAgo days")), 'status' => $status, 'logged_by' => $this->pid]);
    }

    private function badge(string $code, ?int $child = null): ?array
    {
        return Badges::forChild($this->fid, $child ?? $this->ali)[$code] ?? null;
    }

    public function test_give_raise_dim_and_revive_keeps_level_and_points(): void
    {
        $url = route('parent.badges.show', [$this->ali, 'berani']);
        $this->asParent()->post(route('parent.badges.give'), ['children' => [$this->ali], 'code' => 'berani', 'note' => 'Berani keluar malam'])
            ->assertRedirect(route('parent.badges'));
        $this->asParent()->post($url, ['action' => 'up', 'note' => 'Berterusan'])->assertRedirect($url);
        $this->assertSame([2, false], [$this->badge('berani')['level'], $this->badge('berani')['dim']]);

        $this->asParent()->post($url, ['action' => 'dim', 'note' => 'Jom cuba lagi'])->assertRedirect($url);
        $this->assertSame([2, true], [$this->badge('berani')['level'], $this->badge('berani')['dim']]);
        $this->asParent()->post($url, ['action' => 'up', 'note' => 'x'])->assertSessionHas('danger');
        $this->asChild($this->ali)->get(route('child.badges'))->assertOk()->assertSee('Jom hidupkan semula')->assertSee('Jom cuba lagi')->assertSee('Berani keluar malam');

        $this->asParent()->post($url, ['action' => 'revive', 'note' => 'Hebat'])->assertRedirect($url);
        $this->assertSame([2, false], [$this->badge('berani')['level'], $this->badge('berani')['dim']]);
        $this->assertSame(['xp' => 0, 'gp' => 0], Progress::totals($this->ali));
    }

    public function test_gold_is_the_top_and_story_is_required(): void
    {
        $this->asParent()->post(route('parent.badges.give'), ['children' => [$this->ali], 'code' => 'jujur'])->assertSessionHasErrors('note');
        Badges::give($this->fid, $this->pid, [$this->ali], 'jujur', 'x');
        Badges::change($this->fid, $this->pid, $this->ali, 'jujur', 'up', 'x');
        Badges::change($this->fid, $this->pid, $this->ali, 'jujur', 'up', 'x');
        $this->asParent()->get(route('parent.badges.show', [$this->ali, 'jujur']))->assertOk()->assertDontSee('Naikkan ke');
        $this->expectException(RuntimeException::class);
        Badges::change($this->fid, $this->pid, $this->ali, 'jujur', 'up', 'x');
    }

    public function test_undo_removes_only_the_last_step_even_when_pressed_twice(): void
    {
        Badges::give($this->fid, $this->pid, [$this->ali], 'sabar', 'x');
        Badges::change($this->fid, $this->pid, $this->ali, 'sabar', 'dim', 'silap');
        $undo = route('parent.badges.undo', [$this->ali, 'sabar']);
        $last = end($this->badge('sabar')['events'])['id'];
        $this->asParent()->post($undo, ['event' => $last])->assertSessionHas('success');
        $this->assertFalse($this->badge('sabar')['dim']);
        $this->asParent()->post($undo, ['event' => $last])->assertSessionHas('danger');
        $this->assertNotNull($this->badge('sabar'));
        $this->asParent()->post($undo, ['event' => $this->badge('sabar')['events'][0]['id']])->assertRedirect(route('parent.badges'));
        $this->assertNull($this->badge('sabar'));
    }

    public function test_giving_to_several_children_is_all_or_nothing(): void
    {
        Badges::give($this->fid, $this->pid, [$this->siti], 'amanah', 'x');
        $this->asParent()->post(route('parent.badges.give'), ['children' => [$this->ali, $this->siti], 'code' => 'amanah', 'note' => 'y'])->assertSessionHas('danger');
        $this->assertNull($this->badge('amanah'));
    }

    public function test_custom_badges_are_hidden_not_lost_once_given(): void
    {
        $this->asParent()->post(route('parent.badges.custom'), ['icon' => 'abc', 'name' => 'Chef'])->assertSessionHasErrors('icon');
        $this->asParent()->post(route('parent.badges.custom'), ['icon' => '🍳', 'name' => 'Chef Cilik'])->assertSessionHas('success');
        $id = (int) DB::table('badges')->value('id');
        Badges::give($this->fid, $this->pid, [$this->ali], "k$id", 'Sarapan');
        $this->asParent()->post(route('parent.badges.custom.remove', $id));
        $this->assertSame('Chef Cilik', $this->badge("k$id")['name']);
        $this->asParent()->get(route('parent.badges.give'))->assertDontSee('Chef Cilik');
        $this->asParent()->post(route('parent.badges.custom.restore', $id));
        $this->asParent()->get(route('parent.badges.give'))->assertSee('Chef Cilik');
        $unused = Badges::saveCustom($this->fid, $this->pid, ['icon' => '⭐', 'name' => 'Lain']);
        $this->assertTrue(Badges::removeCustom($this->fid, $unused));
    }

    public function test_family_and_sibling_isolation(): void
    {
        $o = FamilyService::create('Keluarga Lain', 'Ibu', 'ibu@contoh.my', 'rahsia123', 'ibu');
        $kid = $this->child($o['family_id'], 'Zaid');
        $theirs = Badges::saveCustom($o['family_id'], $o['user_id'], ['icon' => '🦄', 'name' => 'Rahsia']);
        Badges::give($o['family_id'], $o['user_id'], [$kid], 'berani', 'cerita lain');
        $event = end($this->ownedBy($o['family_id'], $kid)['events'])['id'];

        $this->asParent()->get(route('parent.badges.show', [$kid, 'berani']))->assertNotFound();
        $this->asParent()->post(route('parent.badges.show', [$kid, 'berani']), ['action' => 'dim', 'note' => 'x'])->assertSessionHas('danger');
        $this->asParent()->post(route('parent.badges.undo', [$kid, 'berani']), ['event' => $event])->assertSessionHas('danger');
        $this->asParent()->post(route('parent.badges.give'), ['children' => [$kid], 'code' => 'jujur', 'note' => 'x'])->assertSessionHas('danger');
        $this->asParent()->post(route('parent.badges.give'), ['children' => [$this->ali], 'code' => "k$theirs", 'note' => 'x'])->assertSessionHas('danger');
        $this->asParent()->get(route('parent.badges.custom.edit', $theirs))->assertNotFound();
        $this->asParent()->post(route('parent.badges.custom.edit', $theirs), ['icon' => '⭐', 'name' => 'Curi'])->assertSessionHas('danger');
        $this->assertCount(1, $this->ownedBy($o['family_id'], $kid)['events']);

        Badges::give($this->fid, $this->pid, [$this->siti], 'santun', 'cerita Siti');
        $this->asChild($this->ali)->get(route('child.badges'))->assertDontSee('cerita Siti');
        $this->asChild($this->ali)->post(route('parent.badges.give'), ['children' => [$this->ali], 'code' => 'jujur', 'note' => 'x']);
        $this->assertNull($this->badge('jujur'));
    }

    private function ownedBy(int $fid, int $child): array
    {
        return Badges::forChild($fid, $child)['berani'];
    }

    public function test_home_announces_new_badges_but_not_dimmed_ones(): void
    {
        Badges::give($this->fid, $this->pid, [$this->ali], 'berani', 'x');
        $this->asChild($this->ali)->get(route('child.home'))->assertSee('Kamu mendapat lencana!');
        Badges::change($this->fid, $this->pid, $this->ali, 'berani', 'dim', 'pesan peribadi');
        $this->asChild($this->ali)->get(route('child.home'))->assertDontSee('Keberanian')->assertDontSee('pesan peribadi');
    }

    public function test_subuh_badge_is_awarded_by_recording_and_withdrawn_when_the_record_is_corrected(): void
    {
        $aid = $this->assign('Solat Subuh');
        for ($i = 6; $i >= 1; $i--) {
            $this->log($aid, $i);
        }
        Badges::sync($this->fid, $this->ali);
        $this->assertNull($this->badge('a_subuh'));
        Tracker::childRecord($this->fid, $this->ali, $aid, today_str(), 'done');
        $this->assertSame(1, $this->badge('a_subuh')['level']);
        Badges::sync($this->fid, $this->ali);
        $this->assertCount(1, $this->badge('a_subuh')['events']);

        Tracker::childRecord($this->fid, $this->ali, $aid, today_str(), 'undo');
        $this->assertNull($this->badge('a_subuh'));

        // Selepas tempoh pembetulan, pencapaian kekal
        Tracker::childRecord($this->fid, $this->ali, $aid, today_str(), 'done');
        DB::table('badge_events')->update(['created_at' => now()->subDays(8)]);
        Tracker::childRecord($this->fid, $this->ali, $aid, today_str(), 'undo');
        $this->assertSame(1, $this->badge('a_subuh')['level']);
    }

    public function test_streak_skips_excused_and_unscheduled_days_but_breaks_on_missed_days(): void
    {
        $aid = $this->assign('Solat Subuh');
        foreach ([9, 8, 7, 5, 4, 3, 2] as $d) {
            $this->log($aid, $d);
        }
        $this->assertSame(4, Badges::stats($this->fid, $this->ali)['a_subuh']);
        $this->log($aid, 6, 'excused');
        $this->assertSame(7, Badges::stats($this->fid, $this->ali)['a_subuh']);

        // Digital: tidak dijadualkan pada hari ke-3 yang lalu
        $off = date('Y-m-d', strtotime('-3 days'));
        $dig = $this->assign('Mematuhi had masa peranti', 127 & ~day_bit($off));
        foreach ([5, 4, 2, 1] as $d) {
            $this->log($dig, $d);
        }
        $this->assertSame(4, Badges::stats($this->fid, $this->ali)['a_digital']);
    }

    public function test_counted_badges_use_accepted_records_only(): void
    {
        $help = $this->assign('Membantu ibu bapa');
        $this->log($help, 1, 'done', ['quantity' => 49]);
        $this->log($help, 1, 'pending', ['quantity' => 20]);
        $give = $this->assign('Bersedekah');
        $this->log($give, 1);
        $book = $this->assign('Membaca buku');
        foreach (['Sirah', ' sirah ', 'Kancil'] as $t) {
            $this->log($book, 1, 'done', ['details' => json_encode(['type' => 'reading', 'fields' => ['tajuk' => $t]])]);
        }
        $quran = $this->assign('Membaca al-Quran');
        $this->log($quran, 1, 'partial');
        $s = Badges::stats($this->fid, $this->ali);
        $this->assertSame([49, 1, 2, 1, 0], [$s['a_rumah'], $s['a_mulia'], $s['a_ilmu'], $s['a_quran'], $s['a_hafaz']]);
        $this->assertSame([0, 1, 2, 3], array_map(fn ($v) => Badges::autoLevel('a_rumah', $v), [49, 50, 150, 999]));

        // Lulus amalan yang menunggu mencukupkan syarat
        $log = (int) Sql::value('SELECT id FROM activity_logs WHERE status = "pending"');
        Tracker::decide($this->fid, $this->pid, $log, true);
        $this->assertSame(1, $this->badge('a_rumah')['level']);
    }

    public function test_istiqamah_monthly_badge_and_old_records_are_picked_up_on_the_parent_page(): void
    {
        $aid = $this->assign('Solat Zuhur');
        for ($i = 70; $i >= 1; $i--) {
            $this->log($aid, $i);
        }
        $this->asParent()->get(route('parent.badges'))->assertOk()->assertSee('Bintang Keluarga');
        $this->assertSame(2, $this->badge('a_istiqamah')['level']);
        $this->assertSame(1, $this->badge('a_bintang')['level']);
        // Lencana automatik tidak boleh dimalapkan atau dibatalkan secara manual
        $url = route('parent.badges.show', [$this->ali, 'a_istiqamah']);
        $this->asParent()->get($url)->assertOk()->assertDontSee('Malapkan');
        $this->asParent()->post($url, ['action' => 'dim', 'note' => 'x'])->assertSessionHas('danger');
        $this->asParent()->post(route('parent.badges.give'), ['children' => [$this->siti], 'code' => 'a_istiqamah', 'note' => 'x'])->assertSessionHas('danger');
    }

    public function test_parent_viewing_child_and_empty_pages_render(): void
    {
        $this->asChild($this->ali)->get(route('child.badges'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->asParent()->withSession(['view_child' => $this->ali])->get(route('child.badges'))->assertOk()->assertSee('lihat sahaja');
        foreach ([route('parent.badges'), route('parent.badges.custom'), route('parent.home'), route('parent.children.show', $this->ali), route('parent.badges.give', ['anak' => $this->ali])] as $u) {
            $this->asParent()->get($u)->assertOk();
        }
    }
}
