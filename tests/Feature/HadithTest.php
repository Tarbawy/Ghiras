<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FamilyService;
use App\Services\Hadiths;
use App\Services\Progress;
use App\Services\Settings;
use App\Support\Sql;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Hadith Nabawi: kelulusan, latihan berperingkat, koleksi dan ulangan. */
class HadithTest extends TestCase
{
    use RefreshDatabase;

    /** Cap matan, perawi dan rujukan set permulaan. Tukar hanya selepas menyemak semula dengan halaman sumber. */
    private const STARTER_SHA256 = 'f301686d14228011d9e6f10633e4410118148952acec7ccdd6aab47c2b95834e';

    protected bool $seed = true;

    private int $fid;
    private int $pid;
    private int $ali;
    private int $siti;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flush();
        Storage::fake('local');
        $r = FamilyService::create('Keluarga Ujian', 'Ayah', 'ayah@contoh.my', 'rahsia123', 'ayah');
        [$this->fid, $this->pid] = [$r['family_id'], $r['user_id']];
        $this->ali = $this->child($this->fid, 'Ali');
        $this->siti = $this->child($this->fid, 'Siti');
        Hadiths::ensureStarter($this->fid);
    }

    private function child(int $fid, string $name): int
    {
        $id = Sql::insert('users', ['name' => $name, 'username' => strtolower($name)]);
        Sql::insert('family_members', ['family_id' => $fid, 'user_id' => $id, 'role' => 'child', 'relation' => 'anak']);
        Sql::insert('child_profiles', ['user_id' => $id, 'family_id' => $fid]);
        return $id;
    }

    private function asParent(?int $id = null, ?int $fid = null): static
    {
        return $this->actingAs(User::find($id ?? $this->pid))->withSession(['fid' => $fid ?? $this->fid, 'role' => 'parent']);
    }

    private function asChild(int $id): static
    {
        return $this->actingAs(User::find($id))->withSession(['fid' => $this->fid, 'role' => 'child']);
    }

    private function audio(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'hadith');
        file_put_contents($path, hex2bin('1a45dfa39f4286810142f7810142f2810442f381084282847765626d42878104428581021853806701ffffffffffffff') . str_repeat("\0", 2000));
        return new UploadedFile($path, 'bacaan.webm', 'audio/webm', null, true);
    }

    private function row(string $code = 'penyayang'): array
    {
        return Sql::one('SELECT * FROM hadiths WHERE family_id = ? AND code = ?', [$this->fid, $code]);
    }

    private function approved(string $code = 'penyayang'): int
    {
        $h = $this->row($code);
        return Hadiths::save($this->fid, $this->pid, (int) $h['id'], $h, true);
    }

    private function points(): array
    {
        return array_map(fn ($s) => $s[2], Hadiths::STAGES);
    }

    private function task(array $o = [], ?array $kids = null): int
    {
        Hadiths::assign($this->fid, $this->pid, $this->approved(), $o + ['start_on' => today_str(), 'note' => null, 'record_mode' => 'required', 'points' => $this->points()], $kids ?? [$this->ali]);
        return (int) DB::table('hadith_tasks')->max('id');
    }

    private function current(int $task): array
    {
        return Hadiths::find($this->fid, $task)['current'];
    }

    private function approve(int $task, int $times = 1): void
    {
        for ($i = 0; $i < $times; $i++) {
            Hadiths::review($this->fid, $this->pid, (int) $this->current($task)['id'], true, null);
        }
    }

    private function xp(int $child): int
    {
        return (int) Progress::totals($child)['xp'];
    }

    // ================== Kesahihan ==================

    public function test_set_permulaan_lengkap_dan_matannya_tidak_berubah(): void
    {
        $all = Hadiths::starter();
        $this->assertCount(20, $all);
        $lines = [];
        foreach ($all as $k => $h) {
            $lines[] = "$k|{$h['matn']}|{$h['narrator']}|{$h['source']}|{$h['number']}|{$h['page']}";
            $this->assertMatchesRegularExpression('#^(1681|711)/\d+$#', $h['page'], $k);
            $this->assertNotEmpty($h['translation'], $k);
            $this->assertNotEmpty($h['lesson'], $k);
            $this->assertTrue(is_emoji($h['icon']), $k);
            $this->assertSame($h['matn'], implode(' ', Hadiths::words($h['matn'])), $k);
            $this->assertLessThanOrEqual(Hadiths::LONG_WORDS, count(Hadiths::words($h['matn'])), $k);
        }
        $this->assertSame(self::STARTER_SHA256, hash('sha256', implode("\n", $lines)));
        // Pangkalan data dan paparan mengekalkan matan
        foreach ($all as $k => $h) {
            $this->assertSame($h['matn'], $this->row($k)['matn'], $k);
        }
        $html = $this->asParent()->get(route('parent.hadith.edit', $this->row('jangan-marah')['id']))->assertOk()->assertSee('ditulis oleh AI')->getContent();
        preg_match('/<div class="g-matn"[^>]*>(.*?)<\/div>/s', $html, $m);
        $this->assertSame($all['jangan-marah']['matn'], html_entity_decode(strip_tags($m[1])));
    }

    public function test_set_permulaan_ialah_draf_dan_disalin_sekali_sahaja(): void
    {
        $this->assertSame(20, DB::table('hadiths')->whereNull('approved_at')->count());
        $h = $this->row();
        Hadiths::save($this->fid, $this->pid, (int) $h['id'], ['title' => 'Tajuk saya'] + $h, false);
        $this->asParent()->get(route('parent.hadith'))->assertOk()->assertSee('20 hadith menunggu semakan anda');
        $this->assertSame([20, 'Tajuk saya'], [DB::table('hadiths')->count(), $this->row()['title']]);
    }

    public function test_draf_tidak_boleh_diberi_dan_kelulusan_memerlukan_semakan(): void
    {
        $h = $this->row();
        $give = ['hadith' => $h['id'], 'start_on' => today_str(), 'record_mode' => 'required', 'points' => $this->points(), 'children' => [$this->ali]];
        $this->asParent()->post(route('parent.hadith.assign'), $give)->assertSessionHas('danger');
        $this->assertSame(0, DB::table('hadith_tasks')->count());

        $form = array_filter($h, fn ($v, $k) => in_array($k, ['title', 'icon', 'matn', 'narrator', 'source', 'number', 'grade', 'source_url', 'translation', 'lesson'], true), ARRAY_FILTER_USE_BOTH);
        $edit = route('parent.hadith.edit', $h['id']);
        $this->post($edit, ['action' => 'approve'] + $form)->assertSessionHasErrors('checked');
        $this->post($edit, ['action' => 'approve', 'checked' => 1, 'lesson' => ''] + $form)->assertSessionHas('danger');
        $this->post($edit, ['action' => 'approve', 'checked' => 1, 'matn' => 'bukan Arab'] + $form)->assertSessionHas('danger');
        $this->assertNull($this->row()['approved_at']);
        $this->post($edit, ['action' => 'approve', 'checked' => 1, 'lesson' => 'Pengajaran ayah'] + $form)->assertSessionHas('success');
        $this->assertSame([$this->pid, 'Pengajaran ayah'], [(int) $this->row()['approved_by'], $this->row()['lesson']]);
        $this->post(route('parent.hadith.assign'), $give)->assertSessionHas('success');
        $this->post(route('parent.hadith.assign'), $give)->assertSessionHas('danger'); // sudah ada
        $this->assertSame(3, DB::table('hadith_steps')->count());
    }

    public function test_hadith_yang_kembali_menjadi_draf_tersembunyi_daripada_anak(): void
    {
        $id = $this->task();
        $step = (int) $this->current($id)['id'];
        $this->asChild($this->ali)->get(route('child.hadith.show', $id))->assertOk()->assertSee('يُرْحَمُ</span>', false);
        $h = $this->row();
        Hadiths::save($this->fid, $this->pid, (int) $h['id'], $h, false);
        $this->get(route('child.hadith.show', $id))->assertNotFound();
        $this->get(route('child.hadith'))->assertOk()->assertDontSee($h['title']);
        $this->get(route('child.home'))->assertOk()->assertDontSee($h['title']);
        $this->postJson(route('child.hadith.submit', $step), ['audio' => $this->audio()])->assertNotFound();
        $this->asParent()->get(route('parent.hadith.show', $id))->assertOk()->assertSee('masih draf');
        $this->post(route('parent.hadith.review', $step), ['action' => 'approve'])->assertSessionHas('danger');
        $this->assertSame(0, $this->xp($this->ali));
    }

    public function test_ibu_bapa_menambah_hadith_sendiri(): void
    {
        $d = ['action' => 'draft', 'title' => 'Hadith ayah', 'icon' => '📜', 'matn' => "الدِّينُ\n  النَّصِيحَةُ"];
        $this->asParent()->get(route('parent.hadith.create'))->assertOk();
        $this->post(route('parent.hadith.create'), $d)->assertSessionHas('success');
        $h = Sql::one('SELECT * FROM hadiths WHERE code IS NULL');
        $this->assertSame(['الدِّينُ النَّصِيحَةُ', null], [$h['matn'], $h['approved_at']]);
        $this->post(route('parent.hadith.create'), ['source_url' => 'javascript:alert(1)'] + $d)->assertSessionHasErrors('source_url');
        $this->post(route('parent.hadith.archive', $h['id']), ['on' => 1])->assertSessionHas('success');
        $this->get(route('parent.hadith.library'))->assertOk()->assertSee('Arkib');
    }

    // ================== Peringkat ==================

    public function test_baca_faham_hafal_kemudian_masuk_koleksi_dan_diulang(): void
    {
        $id = $this->task();
        $title = $this->row()['title'];
        $this->asChild($this->ali)->get(route('child.home'))->assertOk()->assertSee($title);
        $steps = array_column(Hadiths::find($this->fid, $id)['steps'], 'id');
        $this->postJson(route('child.hadith.submit', $steps[1]), ['answer' => 'Awal'])->assertStatus(422); // belum dibuka

        // Baca
        $this->get(route('child.hadith.show', $id))->assertOk()->assertSee('data-recorder', false)->assertDontSee('data-hafal-text', false)->assertDontSee('Pengajaran');
        $this->postJson(route('child.hadith.submit', $steps[0]))->assertStatus(422);
        $this->postJson(route('child.hadith.submit', $steps[0]), ['audio' => $this->audio(), 'secs' => 12])->assertOk();
        $this->asParent()->get(route('parent.home'))->assertOk()->assertSee('1 latihan hadith menunggu anda');
        $this->get(route('parent.approvals'))->assertOk()->assertSee('latihan hadith menunggu');
        $this->get(route('parent.hadith'))->assertOk()->assertSee('0:12');
        $this->get(route('parent.hadith.show', $id))->assertOk()->assertSee('Sahkan baca');
        $this->get(route('parent.hadith.audio', $steps[0]), ['Range' => 'bytes=0-99'])->assertStatus(206)->assertHeader('Cache-Control', 'no-store, private');
        $this->post(route('parent.hadith.review', $steps[0]), ['action' => 'approve', 'comment' => 'Jelas!'])->assertSessionHas('success');
        $this->post(route('parent.hadith.review', $steps[0]), ['action' => 'approve'])->assertSessionHas('danger');
        $this->assertSame(5, $this->xp($this->ali));

        // Faham
        $this->asChild($this->ali)->get(route('child.hadith.show', $id))->assertOk()->assertSee('Pengajaran')->assertSee('Jelas!')->assertDontSee('data-recorder', false);
        $this->post(route('child.hadith.submit', $steps[1]), ['answer' => ' '])->assertSessionHas('danger');
        $this->post(route('child.hadith.submit', $steps[1]), ['answer' => 'Saya akan sayang adik <b>'])->assertRedirect(route('child.hadith'));
        $this->asParent()->get(route('parent.hadith.show', $id))->assertOk()->assertSee('Saya akan sayang adik <b>');
        $this->post(route('parent.hadith.review', $steps[1]), ['action' => 'return'])->assertSessionHas('danger');
        $this->post(route('parent.hadith.review', $steps[1]), ['action' => 'return', 'comment' => 'Beri contoh'])->assertSessionHas('success');
        $this->asChild($this->ali)->get(route('child.hadith.show', $id))->assertSee('Beri contoh')->assertSee('Saya akan sayang adik');
        $this->post(route('child.hadith.submit', $steps[1]), ['answer' => 'Saya akan suapkan adik makan'])->assertSessionHas('success');
        $this->approve($id);

        // Hafal
        $this->get(route('child.hadith.show', $id))->assertOk()->assertSee('data-hafal-text', false)->assertSee('data-start="0"', false);
        $this->postJson(route('child.hadith.submit', $steps[2]), ['audio' => $this->audio(), 'secs' => 9])->assertOk();
        $this->approve($id);
        $this->assertSame(35, $this->xp($this->ali));
        $this->get(route('child.hadith'))->assertOk()->assertSee('Koleksi hadith saya (1)');
        $this->get(route('child.hadith.show', $id))->assertOk()->assertSee('dalam koleksi kamu')->assertSee('suapkan adik')->assertDontSee('data-recorder', false);

        // Ulangan: selepas 7 hari, kemudian 30 hari, dan seterusnya
        $r = $this->current($id);
        $this->assertSame(['revise', date('Y-m-d', strtotime('+7 days'))], [$r['stage'], $r['due_on']]);
        $this->postJson(route('child.hadith.submit', $r['id']), ['audio' => $this->audio()])->assertStatus(422);
        DB::table('hadith_steps')->where('id', $r['id'])->update(['due_on' => today_str()]);
        $this->get(route('child.hadith.show', $id))->assertOk()->assertSee('Masa untuk mengulang')->assertSee('data-start="4"', false);
        $this->postJson(route('child.hadith.submit', $r['id']), ['audio' => $this->audio()])->assertOk();
        foreach ([30, 90, 180, 180] as $days) {
            $this->approve($id);
            $this->assertSame(date('Y-m-d', strtotime("+$days days")), $this->current($id)['due_on']);
        }
        $this->assertSame(35 + 4 * 5, $this->xp($this->ali));
        $this->assertSame(['learning' => 0, 'memorised' => 1], Hadiths::counts($this->fid)[$this->ali]);
    }

    public function test_batal_pengesahan_menarik_balik_mata_dan_ulangan(): void
    {
        $id = $this->task();
        $this->approve($id, 3); // anak membaca di hadapan ibu bapa, tanpa rakaman
        $steps = Hadiths::find($this->fid, $id)['steps'];
        $this->assertCount(4, $steps);
        $this->asParent()->post(route('parent.hadith.reopen', $steps[1]['id']))->assertSessionHas('danger');
        $this->post(route('parent.hadith.reopen', $steps[2]['id']))->assertSessionHas('success');
        $this->assertSame([15, 3], [$this->xp($this->ali), DB::table('hadith_steps')->count()]);
        $this->approve($id);
        $this->assertSame([35, 4], [$this->xp($this->ali), DB::table('hadith_steps')->count()]);
        // Selepas anak memulakan ulangan, pengesahan hafazan tidak boleh dibatalkan
        DB::table('hadith_steps')->where('stage', 'revise')->update(['due_on' => today_str()]);
        Hadiths::submit($this->fid, $this->ali, (int) $this->current($id)['id'], $this->audio(), 5, null);
        $this->post(route('parent.hadith.reopen', $steps[2]['id']))->assertSessionHas('danger');
        $this->assertSame(35, $this->xp($this->ali));
    }

    public function test_henti_sambung_dan_padam(): void
    {
        $id = $this->task(['start_on' => date('Y-m-d', strtotime('+2 days'))]);
        $step = $this->current($id)['id'];
        $this->asChild($this->ali)->get(route('child.hadith.show', $id))->assertOk()->assertDontSee('data-recorder', false);
        $this->postJson(route('child.hadith.submit', $step), ['audio' => $this->audio()])->assertStatus(422);
        DB::table('hadith_steps')->update(['due_on' => today_str()]);
        $this->asParent()->post(route('parent.hadith.stop', $id), ['on' => 1])->assertSessionHas('success');
        $this->asChild($this->ali)->get(route('child.home'))->assertDontSee($this->row()['title']);
        $this->postJson(route('child.hadith.submit', $step), ['audio' => $this->audio()])->assertStatus(422);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->asParent()->post(route('parent.hadith.stop', $id), ['on' => 0]);
        Hadiths::submit($this->fid, $this->ali, (int) $step, $this->audio(), 5, null);
        $this->approve($id);
        $this->post(route('parent.hadith.delete', $id))->assertSessionHas('danger');
        Hadiths::reopen($this->fid, $this->pid, (int) $step);
        $this->post(route('parent.hadith.delete', $id))->assertSessionHas('success');
        $this->assertSame([0, 0, []], [DB::table('hadith_tasks')->count(), DB::table('hadith_steps')->count(), Storage::disk('local')->allFiles()]);
    }

    // ================== Privasi ==================

    public function test_adik_beradik_dan_keluarga_lain_tidak_boleh_membuka(): void
    {
        $id = $this->task();
        $step = (int) $this->current($id)['id'];
        Hadiths::submit($this->fid, $this->ali, $step, $this->audio(), 5, null);
        $this->asChild($this->ali)->get(route('child.hadith.audio', $step))->assertOk();
        $this->asChild($this->siti)->get(route('child.hadith.audio', $step))->assertNotFound();
        $this->get(route('child.hadith.show', $id))->assertNotFound();
        $this->postJson(route('child.hadith.submit', $step), ['audio' => $this->audio()])->assertNotFound();
        $this->get(route('parent.hadith'))->assertRedirect();

        $o = FamilyService::create('Lain', 'Ibu', 'ibu@contoh.my', 'rahsia123', 'ibu');
        $h = $this->row();
        $this->asParent($o['user_id'], $o['family_id'])->get(route('parent.hadith.audio', $step))->assertNotFound();
        foreach ([route('parent.hadith.show', $id), route('parent.hadith.edit', $h['id'])] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post(route('parent.hadith.edit', $h['id']), ['action' => 'draft', 'title' => 'x', 'matn' => 'س'])->assertNotFound();
        $this->post(route('parent.hadith.stop', $id), ['on' => 1])->assertNotFound();
        $this->post(route('parent.hadith.delete', $id))->assertSessionHas('danger');
        $this->post(route('parent.hadith.review', $step), ['action' => 'approve'])->assertSessionHas('danger');
        $give = ['start_on' => today_str(), 'record_mode' => 'off', 'points' => $this->points()];
        $this->post(route('parent.hadith.assign'), $give + ['hadith' => $h['id'], 'children' => [$this->ali]])->assertSessionHas('danger');
        $this->asParent()->post(route('parent.hadith.assign'), $give + ['hadith' => $h['id'], 'children' => [$this->child($o['family_id'], 'Umar')]])->assertSessionHas('danger');
        $this->assertSame(['submitted', 1], [$this->current($id)['status'], DB::table('hadith_tasks')->count()]);

        // Mod lihat sahaja
        $this->withSession(['view_child' => $this->ali])->get(route('child.hadith.show', $id))->assertOk();
        $this->get(route('child.hadith'))->assertOk()->assertSee($h['title']);
        $this->postJson(route('child.hadith.submit', $step), ['audio' => $this->audio()])->assertStatus(403);
    }

    public function test_rakaman_mengikut_tempoh_simpanan(): void
    {
        $id = $this->task();
        [$a, $b] = array_column(Hadiths::find($this->fid, $id)['steps'], 'id');
        Hadiths::submit($this->fid, $this->ali, (int) $a, $this->audio(), 5, null);
        $this->approve($id);
        DB::table('hadith_steps')->where('id', $a)->update(['reviewed_at' => date('Y-m-d H:i:s', strtotime('-31 days'))]);
        Hadiths::keep($this->fid, (int) $a, true);
        $this->assertSame(0, Hadiths::purge($this->fid));
        Hadiths::keep($this->fid, (int) $a, false);
        $this->asParent()->get(route('parent.home'))->assertOk();
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(5, $this->xp($this->ali));
    }

    /** Di Pi, aplikasi berjalan di bawah /ghiras. */
    public function test_pautan_relatif_mengekalkan_awalan_laluan(): void
    {
        $sub = ['SCRIPT_NAME' => '/ghiras/index.php', 'SCRIPT_FILENAME' => public_path('index.php'), 'PHP_SELF' => '/ghiras/index.php'];
        $id = $this->task();
        $step = $this->current($id)['id'];
        Hadiths::submit($this->fid, $this->ali, (int) $step, $this->audio(), 5, null);
        $this->asChild($this->ali)->withServerVariables($sub)->get("http://localhost/ghiras/anak/hadith/$id")->assertOk()
            ->assertSee('data-done="/ghiras/anak/hadith"', false)->assertSee("action=\"/ghiras/anak/hadith/peringkat/$step\"", false)->assertSee("src=\"/ghiras/anak/hadith/peringkat/$step/rakaman", false);
        $this->asParent()->withServerVariables($sub)->get("http://localhost/ghiras/ibubapa/hadith/$id")->assertOk()
            ->assertSee("src=\"/ghiras/ibubapa/hadith/peringkat/$step/rakaman", false)->assertSee($this->row()['translation']);
    }
}
