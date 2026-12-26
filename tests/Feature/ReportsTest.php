<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FamilyService;
use App\Services\Messages;
use App\Services\Muhasabah;
use App\Services\Reports;
use App\Services\Settings;
use App\Services\Tracker;
use App\Support\Arabic;
use App\Support\Pdf;
use App\Support\Sql;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use ZipArchive;

/** Fasa 3: laporan, eksport, muhasabah dan pesanan ibu bapa. */
class ReportsTest extends TestCase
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
        Sql::insert('child_profiles', ['user_id' => $id, 'family_id' => $fid]);
        return $id;
    }

    /** Dua amalan sahaja, ditetapkan sejak lama: Subuh (ibadah) dan mengemas tempat tidur (tanggungjawab). */
    private function assign(int $child): array
    {
        $ids = [];
        foreach (['Solat Subuh', 'Mengemas tempat tidur'] as $name) {
            $ids[] = $id = (int) DB::table('activities')->where('family_id', $this->fid)->where('name', $name)->value('id');
            Sql::insert('activity_assignments', ['family_id' => $this->fid, 'activity_id' => $id, 'child_id' => $child, 'created_at' => '2025-01-01 08:00:00']);
        }
        return $ids;
    }

    private function set(int $act, string $date, string $status): void
    {
        Tracker::parentSet($this->fid, $this->pid, $this->cid, $act, $date, $status);
    }

    private function asParent(): static
    {
        return $this->actingAs(User::find($this->pid))->withSession(['fid' => $this->fid, 'role' => 'parent']);
    }

    private function asChild(?int $id = null): static
    {
        return $this->actingAs(User::find($id ?? $this->cid))->withSession(['fid' => $this->fid, 'role' => 'child']);
    }

    private function build(string $type, string $date): array
    {
        return Reports::build($this->fid, FamilyService::child($this->fid, $this->cid), $type, $date);
    }

    public function test_monthly_report_compares_the_child_with_the_previous_month_and_ignores_excused(): void
    {
        [$subuh, $bed] = $this->assign($this->cid);
        // Oktober 2025: semua Subuh, tiada kemas katil. November: Subuh uzur 10 hari, selebihnya selesai; katil separuh bulan.
        for ($d = 1; $d <= 31; $d++) {
            $this->set($subuh, sprintf('2025-10-%02d', $d), 'done');
        }
        for ($d = 1; $d <= 30; $d++) {
            $this->set($subuh, sprintf('2025-11-%02d', $d), $d <= 10 ? 'excused' : 'done');
            if ($d > 15) {
                $this->set($bed, sprintf('2025-11-%02d', $d), 'done');
            }
        }
        $r = $this->build('bulan', '2025-11-20');
        $this->assertSame(['2025-11-01', '2025-11-30', 'November 2025', 'Oktober 2025'], [$r['from'], $r['to'], $r['label'], $r['prev_label']]);
        $d = array_column($r['domains'], null, 'name');
        $prayer = reset($r['domains']);
        $this->assertSame([100, 100, 0], [$prayer['pct'], $prayer['prev'], $prayer['delta']]);
        $room = end($r['domains']);
        $this->assertSame([50, 0, 50], [$room['pct'], $room['prev'], $room['delta']]);
        $this->assertCount(2, $d);
        $this->assertSame([15, 15], [$r['hit'], $r['best']]);
        $this->assertGreaterThan(0, $r['gp']);
        $this->assertCount(30, $r['points']);

        $year = $this->build('tahun', '2025-06-01');
        $this->assertCount(12, $year['points']);
        $this->assertSame($r['pct'], $year['points'][10]['v']);
        $this->assertNull($year['points'][0]['v'], 'Bulan sebelum rekod pertama tidak dikira sebagai sifar');
        $week = $this->build('minggu', '2025-11-20');
        $this->assertSame(['2025-11-17', '2025-11-23', 100], [$week['from'], $week['to'], $week['pct']]);
    }

    public function test_today_is_shown_but_not_averaged_until_it_ends(): void
    {
        [$subuh, $bed] = $this->assign($this->cid);
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $this->set($subuh, $yesterday, 'done');
        $this->set($bed, $yesterday, 'done');
        $r = $this->build('minggu', $yesterday);
        $this->assertSame(100, $r['days'][$yesterday]);
        if (isset($r['days'][today_str()])) {
            $this->assertSame(0, $r['days'][today_str()]);
        }
        $this->assertSame(1, $r['hit']);
    }

    public function test_parent_opens_report_and_downloads_without_private_details(): void
    {
        [$subuh, $bed] = $this->assign($this->cid);
        $this->set($subuh, '2025-11-02', 'excused');
        $this->set($bed, '2025-11-02', 'done');
        $this->set($bed, '2025-11-03', 'done');
        DB::table('activities')->where('id', $bed)->update(['name' => '=HYPERLINK("x") <b>كتاب</b> 🛏️']);
        $this->asParent()->get('/ibubapa/laporan')->assertOk()->assertSee('Aisyah');
        foreach (array_keys(Reports::TYPES) as $t) {
            $this->get("/ibubapa/anak/{$this->cid}/laporan?jenis=$t&tarikh=2025-11-02")->assertOk()->assertSee('Keseimbangan domain')->assertDontSee('Dikecualikan');
        }
        $this->get("/ibubapa/anak/{$this->cid}/laporan?jenis=x&tarikh=2099-01-01")->assertOk();

        $pdf = $this->get("/ibubapa/anak/{$this->cid}/laporan/pdf?jenis=bulan&tarikh=2025-11-01")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertStringContainsString('Ghiras-aisyah-2025-11.pdf', $pdf->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $pdf->headers->get('Cache-Control'));

        $xl = $this->get("/ibubapa/anak/{$this->cid}/laporan/excel?jenis=bulan&tarikh=2025-11-01")->assertOk();
        $f = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($f, $xl->getContent());
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($f));
        $all = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $xml = $zip->getFromIndex($i);
            $this->assertNotFalse(simplexml_load_string($xml), $zip->getNameIndex($i));
            $all .= $xml;
        }
        unlink($f);
        $this->assertStringContainsString('=HYPERLINK', $all);
        $this->assertStringNotContainsString('<f>', $all);
        $this->assertStringNotContainsString('uzur', $all);
    }

    public function test_reports_are_limited_to_own_family_and_parents(): void
    {
        $other = FamilyService::create('Keluarga Lain', 'Ibu', 'ibu@contoh.my', 'rahsia123', 'ibu');
        $stranger = $this->child($other['family_id'], 'Umar');
        $this->asParent();
        foreach (['laporan', 'laporan/pdf', 'laporan/excel', 'muhasabah'] as $p) {
            $this->get("/ibubapa/anak/$stranger/$p")->assertNotFound();
        }
        $this->asChild()->get("/ibubapa/anak/{$this->cid}/laporan/pdf")->assertRedirect();
        $this->get('/anak/prestasi')->assertOk();
    }

    public function test_child_progress_is_gentle_about_decline(): void
    {
        [$subuh] = $this->assign($this->cid);
        for ($d = 1; $d <= 31; $d++) {
            $this->set($subuh, sprintf('2025-10-%02d', $d), 'done');
        }
        $this->set($subuh, '2025-11-01', 'done');
        $this->asChild()->get('/anak/prestasi?jenis=bulan&tarikh=2025-11-10')->assertOk()->assertSee('mulakan semula hari ini')->assertDontSee('▼')->assertDontSee('Excel');
    }

    public function test_private_reflection_never_reaches_parents(): void
    {
        $this->asChild()->get('/anak/muhasabah')->assertOk()->assertSee('Siapa yang boleh membaca');
        $save = fn (array $d) => $this->post('/anak/muhasabah', $d + ['date' => today_str()]);
        $save(['grateful' => 'Rahsia hati'])->assertSessionHasErrors('share');
        $save(['share' => '0'])->assertSessionHas('danger');
        $save(['grateful' => 'Rahsia hati', 'resolve' => 'Azam rahsia', 'share' => '0', 'mood' => 'tenang'])->assertSessionHas('success');
        $this->assertSame('tenang', DB::table('child_feelings')->value('mood'));
        $this->get('/anak/muhasabah')->assertSee('Rahsia hati');
        $save(['grateful' => 'x', 'share' => '1', 'date' => date('Y-m-d', strtotime('-5 days'))])->assertSessionHas('danger');

        $id = DB::table('reflections')->value('id');
        $this->asParent()->get("/ibubapa/anak/{$this->cid}/muhasabah")->assertOk()->assertDontSee('Rahsia hati');
        $this->post("/ibubapa/anak/{$this->cid}/muhasabah/$id", ['reply' => 'Hai'])->assertNotFound();
        $this->get('/ibubapa')->assertDontSee('Muhasabah yang dikongsi');
        $this->post(route('parent.children.view', $this->cid));
        $this->get('/anak/muhasabah')->assertOk()->assertDontSee('Rahsia hati')->assertDontSee('Azam rahsia')->assertSee('disimpan untuk diri sendiri');

        // Azam semalam yang peribadi juga tidak dipaparkan sebagai soalan kepada ibu bapa
        DB::table('reflections')->update(['reflect_date' => date('Y-m-d', strtotime('-1 day'))]);
        $this->get('/anak/muhasabah')->assertDontSee('Azam rahsia');
        $this->session(['view_child' => null]);
        session()->forget('view_child');
        $this->asChild()->get('/anak/muhasabah')->assertSee('Azam rahsia')->assertSee('Adakah kamu berjaya');
    }

    public function test_shared_reflection_is_answered_and_announced(): void
    {
        $this->travelTo(now()->setTime(21, 0));
        $this->asChild()->get('/anak')->assertSee('Tiga soalan ringkas');
        Settings::set($this->fid, 'muhasabah_reminder', '0');
        $this->get('/anak')->assertDontSee('Tiga soalan ringkas');
        Muhasabah::save($this->fid, $this->cid, today_str(), ['grateful' => 'Ibu sihat'], true);
        $id = DB::table('reflections')->value('id');
        $this->asParent()->get('/ibubapa')->assertSee('Muhasabah yang dikongsi');
        $this->post("/ibubapa/anak/{$this->cid}/muhasabah/$id", ['reply' => 'Alhamdulillah, sayang'])->assertSessionHas('success');
        $this->get('/ibubapa')->assertDontSee('Muhasabah yang dikongsi');
        $this->asChild()->get('/anak')->assertSee('Muhasabah kamu dibalas')->assertDontSee('Alhamdulillah, sayang');
        $this->get('/anak/muhasabah')->assertSee('Alhamdulillah, sayang');
        $this->assertSame(0, DB::table('point_transactions')->count());
    }

    public function test_messages_reach_only_the_chosen_children(): void
    {
        $umar = $this->child($this->fid, 'Umar');
        $lain = FamilyService::create('Keluarga Lain', 'Ibu', 'ibu@contoh.my', 'rahsia123', 'ibu');
        $stranger = $this->child($lain['family_id'], 'Zaid');
        $this->asParent()->get('/ibubapa/pesanan')->assertOk();
        $this->post('/ibubapa/pesanan', ['children' => [$stranger], 'kind' => 'doa', 'body' => 'Hai'])->assertSessionHas('danger');
        $this->post('/ibubapa/pesanan', ['kind' => 'doa', 'body' => 'Hai'])->assertSessionHasErrors('children');
        $this->post('/ibubapa/pesanan', ['children' => [$this->cid, $stranger], 'kind' => 'hargai', 'body' => 'Syabas {nama}!'])->assertSessionHas('success');
        $this->assertSame(1, DB::table('messages')->count());

        $this->asChild($umar)->get('/anak')->assertDontSee('baharu untuk kamu');
        $id = DB::table('messages')->value('id');
        $this->post("/anak/pesanan/$id", ['reaction' => 'terima'])->assertNotFound();
        $this->asChild()->get('/anak')->assertSee('baharu untuk kamu')->assertDontSee('Syabas Aisyah');
        $this->get('/anak/pesanan')->assertSee('Syabas Aisyah!')->assertSee('Ayah');
        $this->assertCount(1, Messages::unread($this->fid, $this->cid));
        $this->post("/anak/pesanan/$id", ['reaction' => 'terima'])->assertSessionHas('success');
        $this->get('/anak')->assertDontSee('baharu untuk kamu');
        $this->asParent()->get('/ibubapa/pesanan')->assertSee('Terima kasih');
        $this->assertStringNotContainsString('Syabas', (string) DB::table('audit_logs')->pluck('details')->implode(' '));
        $this->post("/ibubapa/pesanan/$id/padam")->assertSessionHas('success');
        $this->assertSame(0, DB::table('messages')->count());
    }

    public function test_pdf_text_is_escaped_and_arabic_is_shaped(): void
    {
        $this->assertSame('Solat &lt;b&gt;', Pdf::text('🕌 Solat <b>'));
        // سلام: sin awal, lam-alif bersambung, mim tunggal; susunan visual dari kiri
        $this->assertSame([0xFEE1, 0xFEFC, 0xFEB3], array_map('mb_ord', mb_str_split(Arabic::visual('سلام'))));
        $this->assertStringContainsString('class="uni"', Pdf::text('Kitab كتاب'));
    }
}
