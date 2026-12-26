<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FamilyService;
use App\Services\Garden;
use App\Services\Progress;
use App\Services\Settings;
use App\Services\Tracker;
use App\Support\Sql;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GardenTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private int $fid;
    private int $pid;
    private int $act;
    private int $kid;
    private int $sibling;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flush();
        ['family_id' => $this->fid, 'user_id' => $this->pid] = FamilyService::create('Keluarga', 'Ayah', 'a@contoh.my', 'rahsia123', 'ayah');
        $this->act = (int) DB::table('activities')->where('family_id', $this->fid)->where('kind', 'scheduled')->where('per_unit', 0)->value('id');
        $this->kid = $this->child($this->fid, 'Abdullah', $this->act);
        $this->sibling = $this->child($this->fid, 'Aisyah', $this->act);
    }

    private function child(int $fid, string $name, int $act): int
    {
        $id = Sql::insert('users', ['name' => $name, 'username' => strtolower($name)]);
        Sql::insert('family_members', ['family_id' => $fid, 'user_id' => $id, 'role' => 'child', 'relation' => 'anak']);
        Sql::insert('child_profiles', ['user_id' => $id, 'family_id' => $fid]);
        Sql::insert('activity_assignments', ['family_id' => $fid, 'activity_id' => $act, 'child_id' => $id, 'created_at' => now()->subDays(100)]);
        return $id;
    }

    private function as(int $id, string $role): static
    {
        return $this->actingAs(User::find($id))->withSession(['fid' => $this->fid, 'role' => $role]);
    }

    private function day(int $ago): string
    {
        return date('Y-m-d', strtotime("-$ago days"));
    }

    private function mark(int $child, int $ago, string $status = 'done'): void
    {
        Tracker::parentSet($this->fid, $this->pid, $child, $this->act, $this->day($ago), $status, 1);
    }

    private function flowers(): array
    {
        return Garden::forChild($this->fid, $this->kid)['bloom'];
    }

    public function test_each_consistent_day_grows_a_flower_and_one_miss_does_not_clear_them(): void
    {
        $this->assertSame([], $this->flowers()['dates']);
        $this->as($this->kid, 'child')->get('/anak/kebun')->assertOk()->assertSee('Bunga pertama sedang menunggu kamu')->assertDontSee('g-bloom');

        foreach ([5, 4, 3, 1] as $d) {
            $this->mark($this->kid, $d);
        }
        $this->mark($this->kid, 2, 'not_done');
        $b = $this->flowers();
        $this->assertSame([$this->day(5), $this->day(4), $this->day(3), $this->day(1)], $b['dates']);
        $this->assertFalse($b['today']);
        $this->assertSame([2, 'lebah'], $b['next']);

        $this->mark($this->kid, 0);
        $this->assertTrue($this->flowers()['today']);
        $r = $this->get('/anak/kebun')->assertOk()->assertSee('5 kuntum sedang mekar, satu daripadanya mekar hari ini!');
        $this->assertSame(5, substr_count($r->getContent(), 'class="g-bloom'));
        $this->assertSame(1, substr_count($r->getContent(), 'g-bloom is-new'));
        $this->get('/anak')->assertOk()->assertSee('g-bloom is-new');
    }

    public function test_flowers_are_capped_and_excused_days_are_skipped_silently(): void
    {
        for ($d = 40; $d >= 1; $d--) {
            $this->mark($this->kid, $d, $d <= 7 ? 'excused' : 'done');
        }
        $b = $this->flowers();
        $this->assertCount(Garden::WINDOW, $b['dates']);
        $this->assertSame($this->day(8), end($b['dates']));
        $this->assertSame(['lebah', 'rama', 'burung'], $b['guests']);
        $this->assertNull($b['next']);
        $this->as($this->kid, 'child')->get('/anak/kebun')->assertOk()->assertDontSee('uzur')->assertDontSee('Uzur');
    }

    public function test_family_garden_shows_only_the_shared_total(): void
    {
        $this->mark($this->kid, 0);
        $this->mark($this->sibling, 0);
        $g = Garden::family($this->fid);
        $this->assertSame([2, 2], [$g['flowers'], $g['today']]);
        $this->assertSame([6, 4], [$g['next']['need'], $g['next']['left']]);

        $r = $this->as($this->kid, 'child')->get('/anak/kebun/keluarga')->assertOk()
            ->assertSee('2 kuntum bunga bulan ini')->assertSee('Abdullah')->assertSee('Aisyah')->assertDontSee('XP')->assertDontSee('Tahap');
        $this->assertSame(2, substr_count($r->getContent(), 'class="g-bloom'));
        $this->as($this->pid, 'parent')->get('/ibubapa/kebun')->assertOk()->assertSee('Kebun setiap anak')->assertSee('2 kuntum bunga bulan ini');
        $this->get('/ibubapa')->assertOk()->assertSee('Kebun keluarga');
    }

    public function test_other_families_and_roles_are_kept_apart(): void
    {
        $other = FamilyService::create('Lain', 'Ibu', 'b@contoh.my', 'rahsia123', 'ibu');
        $act = (int) DB::table('activities')->where('family_id', $other['family_id'])->where('kind', 'scheduled')->value('id');
        $stranger = $this->child($other['family_id'], 'Zaid', $act);
        Tracker::parentSet($other['family_id'], $other['user_id'], $stranger, $act, today_str(), 'done', 1);
        $this->assertSame(0, Garden::family($this->fid)['flowers']);
        $this->as($this->kid, 'child')->get('/anak/kebun/keluarga')->assertOk()->assertDontSee('Zaid');
        $this->get('/ibubapa/kebun')->assertRedirect();
    }

    public function test_opening_gardens_changes_nothing(): void
    {
        $this->mark($this->kid, 1);
        $before = [Progress::totals($this->kid), DB::table('activity_logs')->count(), DB::table('point_transactions')->count()];
        $this->as($this->kid, 'child')->get('/anak/kebun')->assertOk();
        $this->get('/anak/kebun/keluarga')->assertOk();
        $this->as($this->pid, 'parent')->withSession(['view_child' => $this->kid])->get('/anak/kebun/keluarga')->assertOk()->assertSee('Anda sedang melihat paparan');
        $this->assertSame($before, [Progress::totals($this->kid), DB::table('activity_logs')->count(), DB::table('point_transactions')->count()]);
    }

    public function test_family_without_children_or_activities_opens(): void
    {
        DB::table('activity_assignments')->delete();
        $this->as($this->kid, 'child')->get('/anak/kebun/keluarga')->assertOk()->assertSee('Kebun baharu menunggu bunga pertama');
        DB::table('family_members')->where('role', 'child')->delete();
        $this->as($this->pid, 'parent')->get('/ibubapa/kebun')->assertOk()->assertSee('Belum ada profil anak');
    }

    public function test_sky_follows_the_clock_and_moon_follows_the_hijri_day(): void
    {
        foreach (['05:59' => 'malam', '06:00' => 'fajar', '07:30' => 'siang', '17:29' => 'siang', '17:30' => 'senja', '19:29' => 'senja', '19:30' => 'malam'] as $t => $phase) {
            $this->assertSame($phase, Garden::phase(strtotime("2026-12-26 $t")), $t);
        }
        // Hari Hijrah bermula pada waktu maghrib
        $noon = Garden::moon(strtotime('2026-12-26 12:00'));
        $night = Garden::moon(strtotime('2026-12-26 21:00'));
        $this->assertSame($noon['day'] + 1, $night['day']);
        $this->assertStringContainsString('Rejab', $night['label']);
    }
}
