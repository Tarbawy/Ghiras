<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Boarding;
use App\Services\FamilyService;
use App\Services\Muhasabah;
use App\Services\OmrSheet;
use App\Services\Progress;
use App\Services\Settings;
use App\Services\Tracker;
use App\Support\Sql;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Mod Asrama: tempoh, borang OMR, simpan tanpa gandaan, dan kiraan hari asrama. */
class BoardingTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private int $fid;
    private int $pid;
    private int $cid;
    private array $act = [];

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flush();
        $r = FamilyService::create('Keluarga Ujian', 'Ayah', 'ayah@contoh.my', 'rahsia123', 'ayah');
        [$this->fid, $this->pid] = [$r['family_id'], $r['user_id']];
        $this->cid = $this->child($this->fid, 'Umar');
        foreach (['Solat Subuh' => 1, 'Solat berjemaah' => 1, 'Membaca al-Quran' => 2, 'Menghafaz al-Quran' => 10, 'Mengemas tempat tidur' => 1] as $name => $target) {
            $this->act[$name] = (int) DB::table('activities')->where('family_id', $this->fid)->where('name', $name)->value('id');
            Sql::insert('activity_assignments', ['family_id' => $this->fid, 'activity_id' => $this->act[$name], 'child_id' => $this->cid, 'target_qty' => $target, 'created_at' => '2025-01-01 08:00:00']);
        }
    }

    /** Hari ke-n daripada Isnin minggu lalu (0 = Isnin minggu lalu, 7 = Isnin minggu ini). */
    private function d(int $n): string
    {
        return date('Y-m-d', strtotime(Boarding::monday(today_str()) . ' ' . ($n - 7) . ' days'));
    }

    private function child(int $fid, string $name): int
    {
        $id = Sql::insert('users', ['name' => $name, 'username' => strtolower($name), 'pin_hash' => Hash::make('2580')]);
        Sql::insert('family_members', ['family_id' => $fid, 'user_id' => $id, 'role' => 'child', 'relation' => 'anak']);
        Sql::insert('child_profiles', ['user_id' => $id, 'family_id' => $fid]);
        return $id;
    }

    private function asParent(): static
    {
        return $this->actingAs(User::find($this->pid))->withSession(['fid' => $this->fid, 'role' => 'parent']);
    }

    private function asChild(?int $id = null): static
    {
        return $this->actingAs(User::find($id ?? $this->cid))->withSession(['fid' => $this->fid, 'role' => 'child']);
    }

    private function period(array $names = ['Solat Subuh' => 1, 'Solat berjemaah' => 5, 'Membaca al-Quran' => 3, 'Menghafaz al-Quran' => 2], ?string $from = null, ?string $to = null, ?int $id = null): array
    {
        $acts = [];
        foreach ($names as $n => $mode) {
            $acts[$this->act[$n]] = $mode;
        }
        return Boarding::find($this->fid, Boarding::savePeriod($this->fid, $this->pid, $this->cid, ['starts_on' => $from ?? $this->d(0), 'ends_on' => $to ?? $this->d(6), 'with_lines' => 1], $acts, $id));
    }

    private function first(array $p): array
    {
        return Boarding::findSheet($this->fid, 'id', Boarding::sheets($p)[0]['id']);
    }

    private function row(array $sheet, string $name): int
    {
        return array_search($this->act[$name], array_column($sheet['layout']['rows'], 'id'), true);
    }

    private function gp(): int
    {
        return Progress::totals($this->cid)['gp'];
    }

    public function test_period_makes_one_sheet_a_week_and_rejects_bad_input(): void
    {
        $p = $this->period(to: $this->d(8));
        $s = Boarding::sheets($p);
        $this->assertSame([$this->d(0), $this->d(7)], array_column($s, 'week_on'));
        $this->assertSame(3, $s[1]['layout']['days']); // Isnin dan Selasa sahaja
        $this->assertCount(4, $s[0]['layout']['rows']);

        foreach ([[$this->d(6), $this->d(16)], [$this->d(30), $this->d(20)], [$this->d(20), $this->d(300)]] as [$a, $b]) {
            try {
                $this->period(from: $a, to: $b);
                $this->fail("Tempoh $a hingga $b sepatutnya ditolak.");
            } catch (\RuntimeException) {
                $this->assertSame(1, DB::table('boarding_periods')->count());
            }
        }
    }

    public function test_blank_boarding_days_are_not_counted_and_do_not_break_the_streak(): void
    {
        $all = array_keys($this->act);
        $since = array_values(array_filter(array_map($this->d(...), range(7, 13)), fn ($d) => $d <= today_str())); // Isnin minggu ini hingga hari ini
        foreach ([$this->d(-3), $this->d(-2), $this->d(-1), ...$since] as $d) {
            foreach (array_diff($all, ['Solat berjemaah']) as $n) {
                Tracker::parentSet($this->fid, $this->pid, $this->cid, $this->act[$n], $d, 'done', 10);
            }
        }
        $this->assertSame(count($since), Progress::streak($this->cid, $this->fid));
        $this->period();
        $this->assertSame(count($since) + 3, Progress::streak($this->cid, $this->fid));
        $this->assertNull(Progress::day($this->cid, $this->d(1))['pct']);

        // Sebaik satu amalan direkod, hanya amalan pada borang dikira (Subuh, al-Quran, hafazan), bukan kemas katil
        Tracker::parentSet($this->fid, $this->pid, $this->cid, $this->act['Solat Subuh'], $this->d(1), 'done');
        $this->assertSame(3, Progress::day($this->cid, $this->d(1))['applicable']);
        $this->assertSame(Progress::day($this->cid, $this->d(1))['pct'], Progress::range($this->cid, $this->d(1), $this->d(1))[$this->d(1)]);
    }

    public function test_saving_the_same_sheet_twice_does_not_duplicate_records_or_points(): void
    {
        $s = $this->first($this->period());
        $cells = [$this->row($s, 'Solat Subuh') => [0 => 1, 1 => 1], $this->row($s, 'Solat berjemaah') => [0 => 4], $this->row($s, 'Membaca al-Quran') => [0 => 1, 1 => 3]];
        $post = fn (array $c) => $this->asParent()->post(route('parent.boarding.sheet', $s['id']), ['cells' => $c, 'method' => 'scan'])->assertRedirect(route('parent.boarding.scan'))->assertSessionHas('sheet_saved', $s['id']);
        $post($cells);
        $this->assertSame(8, DB::table('activity_logs')->count()); // 2 Subuh + 4 berjemaah + 2 al-Quran
        $this->assertSame(20 + 20 + 5 + 15, $this->gp());
        $this->assertSame('partial', DB::table('activity_logs')->where('activity_id', $this->act['Membaca al-Quran'])->where('log_date', $this->d(0))->value('status'));
        $tx = DB::table('point_transactions')->count();

        $post($cells);
        $this->assertSame(8, DB::table('activity_logs')->count());
        $this->assertSame($tx, DB::table('point_transactions')->count());

        // Anak menyimpan semula tanpa perubahan: borang masih dicatat sebagai diisi oleh ibu bapa
        $this->asChild()->post(route('child.boarding.sheet', $s['id']), ['cells' => $cells, 'method' => 'scan'])->assertSessionHas('sheet_saved', $s['id']);
        $this->assertSame($tx, DB::table('point_transactions')->count());
        $this->assertSame($this->pid, (int) DB::table('boarding_sheets')->where('id', $s['id'])->value('saved_by'));

        // Pembetulan: berjemaah 4 → 2, Subuh Selasa dikosongkan
        $cells[$this->row($s, 'Solat berjemaah')][0] = 2;
        $cells[$this->row($s, 'Solat Subuh')][1] = 0;
        $post($cells);
        $this->assertSame(5, DB::table('activity_logs')->count());
        $this->assertSame(10 + 10 + 5 + 15, $this->gp());
    }

    public function test_reprinted_sheet_for_the_same_week_shares_the_same_records(): void
    {
        $p = $this->period();
        $old = $this->first($p);
        Boarding::markPrinted([$old['id']]);
        $p = $this->period(['Solat berjemaah' => 5, 'Solat Subuh' => 1], id: $p['id']);
        $new = $this->first($p);
        $this->assertNotSame($old['code'], $new['code']);
        foreach ([$old, $new] as $s) {
            Boarding::save($s, $this->pid, true, [$this->row($s, 'Solat berjemaah') => [2 => 3]], [], [], 'scan');
        }
        $this->assertSame(3, DB::table('activity_logs')->count());
        $this->assertSame(15, $this->gp());
        $this->assertNotNull(Boarding::findSheet($this->fid, 'code', $old['code']), 'Borang lama yang dicetak masih boleh diimbas');
    }

    public function test_child_records_need_approval_and_cannot_change_what_parents_confirmed(): void
    {
        $s = $this->first($this->period());
        [$subuh, $hafaz] = [$this->row($s, 'Solat Subuh'), $this->row($s, 'Menghafaz al-Quran')];
        Tracker::parentSet($this->fid, $this->pid, $this->cid, $this->act['Solat Subuh'], $this->d(0), 'done');
        Tracker::parentSet($this->fid, $this->pid, $this->cid, $this->act['Solat Subuh'], $this->d(1), 'excused');
        $url = route('child.boarding.sheet', $s['id']);
        $this->asChild()->get($url)->assertOk()->assertDontSee('Uzur')->assertDontSee('name="excused', false);
        $this->asChild()->post($url, ['cells' => [$subuh => [0 => 0, 1 => 1, 2 => 1], $hafaz => [2 => 10]], 'stars' => [3], 'excused' => [4]])->assertRedirect(route('child.boarding'));
        $st = fn (string $a, string $d) => DB::table('activity_logs')->where('activity_id', $this->act[$a])->where('log_date', $d)->value('status');
        $this->assertSame('done', $st('Solat Subuh', $this->d(0)));
        $this->assertSame('excused', $st('Solat Subuh', $this->d(1)));
        $this->assertSame('done', $st('Solat Subuh', $this->d(2)));
        $this->assertSame('pending', $st('Menghafaz al-Quran', $this->d(2)));
        $this->assertNull($st('Solat Subuh', $this->d(4)));

        // Ibu bapa melihat tanda bintang, dan simpanannya mengesahkan rekod yang menunggu
        $this->asParent()->get(route('parent.boarding.sheet', $s['id']))->assertOk()->assertSee('Umar mahu berbincang');
        $this->asParent()->post(route('parent.boarding.sheet', $s['id']), ['cells' => [$subuh => [0 => 1, 2 => 1], $hafaz => [2 => 10]], 'excused' => [1]]);
        $this->assertSame('done', $st('Menghafaz al-Quran', $this->d(2)));
        $this->assertSame('excused', $st('Solat Subuh', $this->d(1)));
        $this->assertSame('excused', $st('Membaca al-Quran', $this->d(1)));
        $this->assertNull(Progress::day($this->cid, $this->d(1))['pct']);
        $this->assertSame(0, Tracker::pendingCount($this->fid));

        $this->assertStringNotContainsString('excused', (string) DB::table('audit_logs')->where('action', 'like', 'boarding%')->pluck('details')->implode(' '));
    }

    public function test_sheets_are_private_to_the_child_and_family(): void
    {
        $p = $this->period();
        $s = $this->first($p);
        $sister = $this->child($this->fid, 'Maryam');
        $this->asChild($sister)->getJson(route('child.boarding.lookup', $s['code']))->assertNotFound();
        $this->asChild($sister)->get(route('child.boarding.sheet', $s['id']))->assertNotFound();
        $this->asChild()->getJson(route('child.boarding.lookup', $s['code']))->assertOk()->assertJsonPath('id', $s['id'])->assertHeader('Cache-Control', 'no-store, private');

        $o = FamilyService::create('Lain', 'Ibu', 'lain@contoh.my', 'rahsia123', 'ibu');
        $other = fn () => $this->actingAs(User::find($o['user_id']))->withSession(['fid' => $o['family_id'], 'role' => 'parent']);
        $other()->getJson(route('parent.boarding.lookup', $s['code']))->assertNotFound();
        foreach (['show', 'edit', 'pdf', 'texts'] as $r) {
            $other()->get(route("parent.boarding.$r", $p['id']))->assertNotFound();
        }
        $other()->post(route('parent.boarding.create'), ['child' => $this->cid, 'starts_on' => $this->d(40), 'ends_on' => $this->d(45), 'on' => [$this->act['Solat Subuh']]]);
        $this->assertSame(1, DB::table('boarding_periods')->count());
    }

    public function test_child_window_closes_but_parents_can_still_fill(): void
    {
        $s = $this->first($this->period(from: $this->d(-21), to: $this->d(-15)));
        $this->asChild()->get(route('child.boarding.sheet', $s['id']))->assertNotFound();
        $this->asParent()->get(route('parent.boarding.sheet', $s['id']))->assertOk();
    }

    public function test_invalid_and_future_cells_are_not_saved(): void
    {
        $p = $this->period(to: $this->d(13));
        $s = Boarding::findSheet($this->fid, 'id', Boarding::sheets($p)[1]['id']); // minggu ini
        $r = $this->row($s, 'Solat Subuh');
        Boarding::save($s, $this->cid, false, [$r => array_fill(0, 7, 1)], [], null, 'scan');
        $n = (int) date('N');
        $this->assertSame([$n, today_str()], [DB::table('activity_logs')->count(), DB::table('activity_logs')->max('log_date')]);
        $this->asChild()->post(route('child.boarding.sheet', $s['id']), ['cells' => [$r => [0 => 7]]])->assertSessionHas('danger');
        $this->assertSame($n, DB::table('activity_logs')->count());
    }

    public function test_late_sheet_gives_streak_bonus_for_later_days_but_never_takes_one_back(): void
    {
        $this->period(['Solat Subuh' => 1], $this->d(-6), $this->d(-1));
        foreach ([$this->d(-7), $this->d(0), $this->d(1), $this->d(2)] as $d) {
            foreach (['Solat Subuh', 'Membaca al-Quran', 'Menghafaz al-Quran', 'Mengemas tempat tidur'] as $n) {
                Tracker::parentSet($this->fid, $this->pid, $this->cid, $this->act[$n], $d, 'done', 10);
            }
        }
        $bonus = fn () => DB::table('point_transactions')->where('ref_key', 'like', 'streak7:%')->groupBy('ref_key')->havingRaw('SUM(gp) > 0')->selectRaw('ref_key')->pluck('ref_key')->map(fn ($k) => substr($k, -10))->all();
        $this->assertSame([], $bonus());
        $s = $this->first(Boarding::forChild($this->fid, $this->cid)[0]);
        // Isnin + tiga hari baik di asrama + tiga hari di rumah = hari ketujuh
        Boarding::save($s, $this->pid, true, [0 => [2 => 1, 3 => 1, 4 => 1]], [], [], 'manual');
        $this->assertSame([$this->d(2)], $bonus());
        Boarding::save($s, $this->pid, true, [0 => [2 => 1]], [], [], 'manual');
        $this->assertSame([$this->d(2)], $bonus());
    }

    public function test_saved_weeks_keep_their_own_activity_list(): void
    {
        $p = $this->period(['Solat Subuh' => 1]);
        Boarding::save($this->first($p), $this->pid, true, [0 => [0 => 1]], [], [], 'manual');
        $this->assertSame(100, Progress::day($this->cid, $this->d(0))['pct']);
        $this->period(['Solat Subuh' => 1, 'Membaca al-Quran' => 3], id: $p['id']);
        $this->assertSame(100, Progress::day($this->cid, $this->d(0))['pct']);
        $this->asParent()->post(route('parent.boarding.delete', $p['id']))->assertSessionHas('danger');
        $this->assertSame(1, DB::table('boarding_periods')->count());
    }

    public function test_child_may_type_a_private_reflection_with_the_sheet(): void
    {
        $s = $this->first($this->period());
        $url = route('child.boarding.sheet', $s['id']);
        $this->asChild()->post($url, ['grateful' => 'Kawan sebilik membantu saya'])->assertSessionHas('danger');
        $this->asChild()->post($url, ['grateful' => 'Kawan sebilik membantu saya', 'share' => '0'])->assertSessionHas('success');
        $this->assertSame(0, (int) Muhasabah::on($this->cid, $this->d(6))['is_shared']);
        $this->asParent()->get(route('parent.boarding.sheet', $s['id']))->assertOk()->assertDontSee('Kawan sebilik');
    }

    public function test_printed_sheet_does_not_reveal_the_child_and_matches_the_reader(): void
    {
        $p = $this->period();
        $res = $this->asParent()->get(route('parent.boarding.pdf', ['period' => $p['id'], 'minggu' => $this->d(0)]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->assertStringNotContainsString('umar', strtolower($res->headers->get('Content-Disposition')));
        $this->assertNotNull(DB::table('boarding_sheets')->where('week_on', $this->d(0))->value('printed_at'));

        $s = $this->first($p);
        $html = view('pdf.omr', ['sheets' => [$s]])->render();
        $this->assertStringNotContainsString('Umar', $html);
        $this->assertDoesNotMatchRegularExpression('/uzur|haid/i', $html);
        $this->assertStringContainsString('Umar', view('pdf.omr', ['sheets' => [['layout' => ['name' => 'Umar'] + $s['layout']] + $s]])->render());

        // Setiap bulatan berada di dalam jadual dan tidak bertindih, walaupun borang penuh
        $rows = array_fill(0, OmrSheet::MAX_ROWS, ['id' => 1, 'name' => 'x', 'unit' => null, 'opts' => range(1, 5), 'mask' => 127]);
        $g = OmrSheet::geometry(['days' => 127, 'rows' => $rows]);
        $this->assertLessThan(230, $g['bottom']);
        foreach ($g['bubbles'] as $i => $b) {
            foreach (array_slice($g['bubbles'], $i + 1, 6) as $c) {
                $this->assertGreaterThan(OmrSheet::R * 2 + .5, hypot($b['x'] - $c['x'], $b['y'] - $c['y']));
            }
        }

        // Pengimbas menggunakan ukuran yang sama
        $js = file_get_contents(public_path('assets/js/omr.js'));
        $this->assertStringContainsString('const MARKS = ' . str_replace(',', ', ', json_encode(OmrSheet::MARKS)) . ';', $js);
        $this->assertStringContainsString(sprintf("const QR = { x: %d, y: %d, s: %d, prefix: '%s' };", OmrSheet::QR['x'], OmrSheet::QR['y'], OmrSheet::QR['s'], OmrSheet::QR_PREFIX), $js);
        // Susun atur versi 1 dibekukan: borang yang sudah dicetak bergantung padanya
        $this->assertSame('c647e477', hash('crc32b', json_encode($g)));
    }

    public function test_pages_open_for_parents_children_and_view_mode(): void
    {
        $p = $this->period();
        $s = $this->first($p);
        foreach ([route('parent.boarding'), route('parent.boarding.create', ['anak' => $this->cid]), route('parent.boarding.show', $p['id']), route('parent.boarding.edit', $p['id']),
            route('parent.boarding.texts', $p['id']), route('parent.boarding.scan'), route('parent.home'), route('parent.children.show', $this->cid)] as $u) {
            $this->asParent()->get($u)->assertOk();
        }
        foreach (['boarding', 'boarding.scan', 'home', 'me'] as $r) {
            $this->asChild()->get(route("child.$r"))->assertOk();
        }
        $this->asChild()->get(route('child.home'))->assertSee('borang asrama untuk diimbas');
        // Mod lihat paparan anak: boleh dibuka, tidak boleh disimpan
        $view = fn () => $this->actingAs(User::find($this->pid))->withSession(['fid' => $this->fid, 'role' => 'parent', 'view_child' => $this->cid]);
        $view()->get(route('child.boarding.sheet', $s['id']))->assertOk()->assertSee('fieldset disabled', false);
        $view()->post(route('child.boarding.sheet', $s['id']), ['cells' => [0 => [0 => 1]]]);
        $this->assertSame(0, DB::table('activity_logs')->count());
    }
}
