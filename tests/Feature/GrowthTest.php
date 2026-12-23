<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FamilyService;
use App\Services\Growth;
use App\Services\Progress;
use App\Services\Settings;
use App\Support\Hijri;
use App\Support\Sql;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Jejak Tumbesaran: ukuran, analisis WHO, umur dua kalendar dan tarikh baligh. */
class GrowthTest extends TestCase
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
        $this->cid = $this->child($this->fid, 'Abdullah', date('Y-m-d', strtotime('-12 years')), 'L');
    }

    private function child(int $fid, string $name, ?string $birth, ?string $gender): int
    {
        $id = Sql::insert('users', ['name' => $name, 'username' => strtolower($name), 'pin_hash' => Hash::make('1234')]);
        Sql::insert('family_members', ['family_id' => $fid, 'user_id' => $id, 'role' => 'child', 'relation' => 'anak']);
        Sql::insert('child_profiles', ['user_id' => $id, 'family_id' => $fid, 'birth_date' => $birth, 'gender' => $gender]);
        return $id;
    }

    private function asChild(?int $id = null): static
    {
        return $this->actingAs(User::find($id ?? $this->cid))->withSession(['fid' => $this->fid, 'role' => 'child']);
    }

    private function asParent(?int $id = null, ?int $fid = null): static
    {
        return $this->actingAs(User::find($id ?? $this->pid))->withSession(['fid' => $fid ?? $this->fid, 'role' => 'parent']);
    }

    private function ago(string $s): string
    {
        return date('Y-m-d', strtotime("-$s"));
    }

    public function test_child_records_corrects_and_deletes_own_measurements(): void
    {
        $this->asChild();
        $this->get('/anak/saya')->assertOk()->assertSee('Jejak Tumbesaran');
        $this->get('/anak/tumbesaran')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('Belum ada ukuran')->assertSee('12 tahun')->assertDontSee('Lilitan kepala');
        $this->post('/anak/tumbesaran', ['measured_on' => today_str()])->assertSessionHas('danger');
        $this->post('/anak/tumbesaran', ['measured_on' => today_str(), 'height_cm' => '1.45'])->assertSessionHasErrors('height_cm');
        $this->post('/anak/tumbesaran', ['measured_on' => date('Y-m-d', strtotime('+1 day')), 'height_cm' => '145'])->assertSessionHasErrors('measured_on');
        $this->post('/anak/tumbesaran', ['measured_on' => $this->ago('20 years'), 'height_cm' => '145'])->assertSessionHasErrors('measured_on');

        $this->post('/anak/tumbesaran', ['measured_on' => $this->ago('1 year'), 'height_cm' => '140'])->assertSessionHas('success');
        $this->post('/anak/tumbesaran', ['measured_on' => today_str(), 'height_cm' => '146,5'])->assertSessionHas('success');
        // Tarikh sama: dilengkapkan, bukan digandakan
        $this->post('/anak/tumbesaran', ['measured_on' => today_str(), 'weight_kg' => '60', 'shoe_size' => '36 <b>'])->assertSessionHas('success');
        $this->assertSame(2, DB::table('child_measurements')->count());
        $r = DB::table('child_measurements')->where('measured_on', today_str())->first();
        $this->assertSame([146.5, 60.0], [(float) $r->height_cm, (float) $r->weight_kg]);

        // Anak nampak pertambahan tinggi, tetapi tiada BMI atau label berat
        $this->get('/anak/tumbesaran')->assertOk()->assertSee('6.5 cm')->assertSee('36 &lt;b&gt;', false)->assertDontSee('BMI')->assertDontSee('Obesiti')->assertDontSee('ersentil');
        $this->assertSame(0, Progress::totals($this->cid)['xp']);

        $this->get("/anak/tumbesaran?ubah={$r->id}")->assertOk()->assertSee('Betulkan ukuran');
        $this->post('/anak/tumbesaran', ['record_id' => $r->id, 'measured_on' => $this->ago('1 year'), 'height_cm' => '1'])->assertSessionHasErrors();
        $this->post('/anak/tumbesaran', ['record_id' => $r->id, 'measured_on' => $this->ago('1 year'), 'height_cm' => '147'])->assertSessionHas('danger');
        $this->post('/anak/tumbesaran', ['record_id' => $r->id, 'measured_on' => today_str(), 'height_cm' => '147', 'weight_kg' => ''])->assertSessionHas('success');
        $this->assertDatabaseHas('child_measurements', ['id' => $r->id, 'height_cm' => 147, 'weight_kg' => null]);
        $this->post("/anak/tumbesaran/{$r->id}/padam")->assertSessionHas('success');
        $this->assertSame(1, DB::table('child_measurements')->count());
    }

    public function test_child_cannot_touch_parent_records_or_siblings(): void
    {
        $sis = $this->child($this->fid, 'Aisyah', $this->ago('10 years'), 'P');
        $this->asParent()->post("/ibubapa/anak/{$this->cid}/tumbesaran", ['measured_on' => today_str(), 'height_cm' => '146'])->assertSessionHas('success');
        $id = DB::table('child_measurements')->value('id');

        $this->asChild();
        $this->post('/anak/tumbesaran', ['measured_on' => today_str(), 'height_cm' => '180'])->assertSessionHas('danger');
        $this->post('/anak/tumbesaran', ['record_id' => $id, 'measured_on' => today_str(), 'height_cm' => '180'])->assertSessionHas('danger');
        $this->post("/anak/tumbesaran/$id/padam")->assertNotFound();
        $this->get("/ibubapa/anak/{$this->cid}/tumbesaran")->assertRedirect();

        $this->asChild($sis);
        $this->get("/anak/tumbesaran?ubah=$id&child={$this->cid}")->assertOk()->assertDontSee('146')->assertDontSee('Betulkan ukuran');
        $this->post("/anak/tumbesaran/$id/padam")->assertNotFound();

        $o = FamilyService::create('Keluarga Lain', 'Ibu', 'ibu@contoh.my', 'rahsia123', 'ibu');
        $this->asParent($o['user_id'], $o['family_id']);
        foreach (['tumbesaran', 'baligh'] as $p) {
            $this->get("/ibubapa/anak/{$this->cid}/$p")->assertNotFound();
            $this->post("/ibubapa/anak/{$this->cid}/$p", ['measured_on' => today_str(), 'height_cm' => 99, 'calendar' => 'masihi', 'date' => today_str()])->assertNotFound();
        }
        $this->post("/ibubapa/anak/{$this->cid}/tumbesaran/$id/padam")->assertNotFound();
        $this->post("/ibubapa/anak/{$this->cid}/baligh/padam")->assertNotFound();
        $this->assertDatabaseHas('child_measurements', ['id' => $id, 'height_cm' => 146]);
    }

    public function test_who_reference_and_parent_analysis(): void
    {
        $boy = ['birth_date' => '2016-01-01', 'gender' => 'L', 'birth_hijri_adj' => 0];
        $ten = '2026-01-01';
        $z = fn ($k, $v) => Growth::zscore($k, $boy, $ten, $v);
        // WHO 2007, lelaki 10 tahun: median tinggi 137.8 cm; BMI median 16.4, +1SD 18.5, +2SD 21.4
        $this->assertEqualsWithDelta(0, $z('height', 137.8), 0.02);
        $this->assertEqualsWithDelta(1, $z('bmi', 18.5), 0.05);
        $this->assertEqualsWithDelta(2, $z('bmi', 21.4), 0.05);
        $this->assertSame([50, 84, 2], [Growth::percentile(0), Growth::percentile(1), Growth::percentile(-2)]);
        $this->assertNull(Growth::zscore('bmi', ['gender' => null] + $boy, $ten, 18));
        $this->assertNull(Growth::zscore('bmi', $boy, '2036-01-01', 18)); // melebihi 19 tahun
        $this->assertSame('Dalam julat sihat', Growth::bmiLabel(1.5, true)[0]);
        $this->assertSame('Berlebihan berat', Growth::bmiLabel(1.5, false)[0]);

        $this->asParent();
        $url = "/ibubapa/anak/{$this->cid}/tumbesaran";
        $this->post($url, ['measured_on' => $this->ago('1 year'), 'height_cm' => '143', 'weight_kg' => '36']);
        $this->post($url, ['measured_on' => today_str(), 'height_cm' => '149', 'weight_kg' => '40']);
        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('Dalam julat sihat')->assertSee('6 <span class="fs-6">cm setahun', false)->assertSee('Median WHO');
        $this->post($url, ['measured_on' => today_str(), 'weight_kg' => '70']);
        $this->get($url)->assertOk()->assertSee('Obesiti')->assertSee('Elakkan komen');
        // Tiada nombor atau label badan di papan pemuka
        $this->get('/ibubapa')->assertOk()->assertDontSee('Obesiti')->assertDontSee('149');

        $no = $this->child($this->fid, 'Umar', null, null);
        $this->post("/ibubapa/anak/$no/tumbesaran", ['measured_on' => today_str(), 'height_cm' => '100', 'weight_kg' => '16'])->assertSessionHas('success');
        $this->get("/ibubapa/anak/$no/tumbesaran")->assertOk()->assertSee('Lengkapkan tarikh lahir');
        $this->get("/ibubapa/anak/$no/baligh")->assertOk();
        $this->asChild($no)->get('/anak/tumbesaran')->assertOk()->assertSee('Minta ayah atau ibu')->assertDontSee('Catatan peribadi');
    }

    public function test_baligh_date_in_either_calendar_is_private_and_age_appropriate(): void
    {
        $this->asChild();
        $this->get('/anak/tumbesaran')->assertSee('Catatan peribadi')->assertDontSee('baligh');
        $this->get('/anak/catatan-peribadi')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('genap 15 tahun Hijrah');
        $this->post('/anak/catatan-peribadi', ['calendar' => 'masihi', 'date' => $this->ago('5 years')])->assertSessionHasErrors('date');
        $this->post('/anak/catatan-peribadi', ['calendar' => 'masihi', 'date' => date('Y-m-d', strtotime('+2 days'))])->assertSessionHasErrors('date');
        $this->post('/anak/catatan-peribadi', ['calendar' => 'masihi'])->assertSessionHasErrors('date');
        $this->post('/anak/catatan-peribadi', ['calendar' => 'hijri', 'hd' => 31, 'hm' => 1, 'hy' => 1448])->assertSessionHasErrors('hd');

        $y = Hijri::from(today_str())[0] - 1;
        $this->post('/anak/catatan-peribadi', ['calendar' => 'hijri', 'hd' => 3, 'hm' => 5, 'hy' => $y, 'adj' => '1'])->assertSessionHas('success');
        $date = Hijri::toGregorian($y, 5, 3, 1);
        $this->assertDatabaseHas('child_profiles', ['user_id' => $this->cid, 'baligh_date' => $date, 'baligh_hijri_adj' => 1]);
        $this->get('/anak/catatan-peribadi')->assertOk()->assertSee("3 Jamadilawal {$y}H")->assertSee(tarikh($date, false))->assertSee('mukalaf');
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'growth.private_save')->whereNotNull('details')->count());

        $this->asParent();
        $this->get("/ibubapa/anak/{$this->cid}/baligh")->assertOk()->assertSee("3 Jamadilawal {$y}H");
        foreach (['/ibubapa', "/ibubapa/anak/{$this->cid}", "/ibubapa/anak/{$this->cid}/tumbesaran"] as $u) {
            $this->get($u)->assertOk()->assertDontSee("Jamadilawal {$y}H");
        }
        $this->post("/ibubapa/anak/{$this->cid}/baligh/padam")->assertSessionHas('success');
        $this->assertDatabaseHas('child_profiles', ['user_id' => $this->cid, 'baligh_date' => null]);

        $small = $this->child($this->fid, 'Maryam', $this->ago('6 years'), 'P');
        $this->asChild($small);
        $this->get('/anak/tumbesaran')->assertOk()->assertDontSee('Catatan peribadi');
        $this->get('/anak/catatan-peribadi')->assertNotFound();
        $this->post('/anak/catatan-peribadi', ['calendar' => 'masihi', 'date' => today_str()])->assertNotFound();
    }

    public function test_parent_adjusts_hijri_birth_date_after_maghrib(): void
    {
        $this->asParent()->post("/ibubapa/anak/{$this->cid}/edit", ['name' => 'Abdullah', 'username' => 'abdullah', 'avatar' => '👦', 'birth_date' => '2014-12-24', 'birth_hijri_adj' => '1', 'gender' => 'L', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->get("/ibubapa/anak/{$this->cid}/tumbesaran")->assertOk()->assertSee(Hijri::format('2014-12-25'));
        $this->get("/ibubapa/anak/{$this->cid}/edit")->assertOk()->assertSee('selepas Maghrib');
        $this->get("/ibubapa/anak/{$this->cid}")->assertOk()->assertSee('tahun Hijrah');
    }
}
