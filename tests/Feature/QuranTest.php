<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FamilyService;
use App\Services\Progress;
use App\Services\QuranTasks;
use App\Services\QuranText;
use App\Services\Recordings;
use App\Services\Settings;
use App\Support\Sql;
use App\Support\Surah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Tugasan bacaan al-Quran dengan rakaman suara. */
class QuranTest extends TestCase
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
        Storage::fake('local');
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

    private function asParent(?int $id = null, ?int $fid = null): static
    {
        return $this->actingAs(User::find($id ?? $this->pid))->withSession(['fid' => $fid ?? $this->fid, 'role' => 'parent']);
    }

    private function asChild(int $id): static
    {
        return $this->actingAs(User::find($id))->withSession(['fid' => $this->fid, 'role' => 'child']);
    }

    /** Fail dengan pengepala WebM sebenar (EBML), kerana jenis fail disemak daripada kandungannya. */
    private function audio(): UploadedFile
    {
        return $this->file(hex2bin('1a45dfa39f4286810142f7810142f2810442f381084282847765626d42878104428581021853806701ffffffffffffff') . str_repeat("\0", 2000));
    }

    /** Fail sebenar, bukan fake(): fake() meneka jenis daripada nama fail. */
    private function file(string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'bacaan');
        file_put_contents($path, $content);
        return new UploadedFile($path, 'bacaan.webm', 'audio/webm', null, true);
    }

    private function task(array $o = [], ?array $kids = null): int
    {
        QuranTasks::assign($this->fid, $this->pid, $o + ['surah' => 112, 'from_ayah' => 1, 'to_ayah' => 4, 'read_on' => today_str(), 'note' => null,
            'record_mode' => 'required', 'points' => 10, 'split' => true], $kids ?? [$this->ali]);
        return (int) DB::table('quran_tasks')->max('id');
    }

    private function row(int $id): ?object
    {
        return DB::table('quran_tasks')->find($id);
    }

    // ================== Teks ==================

    public function test_teks_al_quran_tidak_diubah_dan_lengkap(): void
    {
        $this->assertSame(QuranText::SHA256, hash_file('sha256', resource_path(QuranText::FILE)));
        foreach (Surah::LIST as $no => $_) {
            foreach (QuranText::surah($no)['ayat'] as $n => $text) {
                $this->assertSame($text, strip_tags(QuranText::html($text)), "Paparan $no:$n mengubah teks.");
            }
        }
        $this->assertStringContainsString('CHANGING IT IS NOT ALLOWED', file_get_contents(resource_path(QuranText::FILE), length: 2000));
        $total = 0;
        foreach (Surah::LIST as $no => [$name, $n]) {
            $s = QuranText::surah($no);
            $this->assertSame(range(1, $n), array_keys($s['ayat']), $name);
            $this->assertSame(!in_array($no, [1, 9], true), $s['bismillah'] !== null, $name);
            $total += count(array_filter($s['ayat']));
        }
        $this->assertSame(6236, $total);
    }

    public function test_petikan_sedia_sah_dan_dipaparkan_tepat(): void
    {
        foreach (QuranText::PRESETS as $list) {
            foreach ($list as [, $name, $s, $a, $b]) {
                $this->assertTrue(QuranText::valid($s, $a, $b), $name);
            }
        }
        foreach (QuranText::PRESETS['Surah pendek'] as [, $name, $s, , $b]) {
            $this->assertSame([Surah::name($s), Surah::ayat($s)], [$name, $b]);
        }
        $html = $this->asChild($this->ali)->get(route('child.quran.show', $this->task(['surah' => 31, 'from_ayah' => 12, 'to_ayah' => 13])))->assertOk()
            ->assertSee('tanzil.net')->assertHeader('Cache-Control', 'no-store, private')->getContent();
        $xml = simplexml_load_file(resource_path(QuranText::FILE));
        $this->assertStringContainsString((string) $xml->sura[30]->aya[12]['text'], strip_tags($html));
        $this->assertStringNotContainsString('g-bismillah', $html); // petikan tidak bermula di awal surah
    }

    public function test_panjang_diukur_mengikut_teks_dan_pembahagian_tidak_meninggalkan_ayat(): void
    {
        // Satu ayat al-Baqarah 282 lebih panjang daripada seluruh al-Ikhlas hingga an-Nas
        $this->assertGreaterThan(QuranText::size(112, 1, 4) * 5, QuranText::size(2, 282, 282));
        foreach ([[2, 1, 286, 50], [31, 12, 19, 50], [18, 1, 110, 25], [2, 280, 284, 50], [112, 1, 4, 200]] as [$s, $a, $b, $limit]) {
            $next = $a;
            foreach (QuranText::split($s, $a, $b, $limit) as [$x, $y]) {
                $this->assertSame($next, $x);
                $this->assertTrue($x === $y || QuranText::size($s, $x, $y) <= $limit);
                $next = $y + 1;
            }
            $this->assertSame($b + 1, $next);
        }
    }

    // ================== Memberi tugasan ==================

    public function test_petikan_panjang_dibahagikan_mengikut_had_setiap_anak(): void
    {
        $this->asParent()->post(route('parent.quran.settings'), ['limit' => [$this->siti => 200], 'audio_days' => 30])->assertSessionHas('success');
        $data = ['surah' => 31, 'from_ayah' => 12, 'to_ayah' => 19, 'read_on' => today_str(), 'record_mode' => 'required', 'points' => 10, 'children' => [$this->ali, $this->siti]];
        $this->get(route('parent.quran.preview', $data))->assertOk()->assertSee('melebihi had satu sesi untuk Ali.')->assertSee('Ali: 3 sesi');
        $this->post(route('parent.quran.create'), $data)->assertRedirect(route('parent.quran'))->assertSessionHas('success');
        $ali = DB::table('quran_tasks')->where('child_id', $this->ali)->orderBy('id')->get();
        $this->assertCount(3, $ali);
        $this->assertSame([12, 19], [$ali[0]->from_ayah, $ali[2]->to_ayah]);
        $this->assertSame(date('Y-m-d', strtotime('+2 days')), $ali[2]->read_on);
        $this->assertSame(1, DB::table('quran_tasks')->where('child_id', $this->siti)->count());
        // Ibu bapa boleh meneruskan sebagai satu sesi
        $this->post(route('parent.quran.create'), ['split' => '0', 'children' => [$this->ali]] + $data)->assertSessionHas('success');
        $this->assertSame(4, DB::table('quran_tasks')->where('child_id', $this->ali)->count());
    }

    public function test_julat_ayat_salah_dan_anak_keluarga_lain_ditolak(): void
    {
        $o = FamilyService::create('Lain', 'Ibu', 'ibu@contoh.my', 'rahsia123', 'ibu');
        $other = $this->child($o['family_id'], 'Umar');
        $data = ['surah' => 112, 'from_ayah' => 1, 'to_ayah' => 4, 'read_on' => today_str(), 'record_mode' => 'required', 'points' => 10, 'children' => [$this->ali]];
        $this->asParent()->post(route('parent.quran.create'), ['to_ayah' => 5] + $data)->assertSessionHas('danger');
        $this->post(route('parent.quran.create'), ['from_ayah' => 3, 'to_ayah' => 2] + $data)->assertSessionHas('danger');
        $this->post(route('parent.quran.create'), ['children' => [$other]] + $data)->assertSessionHas('danger');
        $this->post(route('parent.quran.create'), ['surah' => 2, 'to_ayah' => 286] + $data)->assertSessionHas('danger'); // melebihi 30 sesi
        $this->assertSame(0, DB::table('quran_tasks')->count());
        $this->post(route('parent.quran.settings'), ['limit' => [$other => 200], 'audio_days' => 7])->assertRedirect();
        $this->assertSame(50, (int) DB::table('child_profiles')->where('user_id', $other)->value('quran_limit'));
    }

    // ================== Aliran penuh ==================

    public function test_anak_merakam_ibu_bapa_mendengar_dan_mengesahkan(): void
    {
        $id = $this->task();
        $this->asChild($this->ali)->get(route('child.home'))->assertOk()->assertSee('Al-Ikhlas (semua)');
        $this->postJson(route('child.quran.show', $id), [])->assertStatus(422)->assertJson(['ok' => false]);
        $this->postJson(route('child.quran.show', $id), ['audio' => $this->audio(), 'secs' => 42])->assertOk()->assertJson(['ok' => true]);
        $t = $this->row($id);
        $this->assertSame(['submitted', 42, 'audio/webm'], [$t->status, $t->audio_secs, $t->audio_mime]);
        $this->assertStringStartsWith("rakaman/{$this->fid}/", $t->audio_path);
        Storage::disk('local')->assertExists($t->audio_path);
        $this->assertSame(0, Progress::totals($this->ali)['xp']);

        $this->asParent()->get(route('parent.home'))->assertOk()->assertSee('1 bacaan al-Quran menunggu anda');
        $this->get(route('parent.approvals'))->assertOk()->assertSee('bacaan al-Quran menunggu');
        $this->get(route('parent.quran'))->assertOk()->assertSee('0:42');
        $this->get(route('parent.quran.show', $id))->assertOk();
        // Pemain audio iPhone memerlukan permintaan Range
        $this->get(route('parent.quran.audio', $id), ['Range' => 'bytes=0-99'])->assertStatus(206)
            ->assertHeader('Content-Type', 'audio/webm')->assertHeader('Content-Length', '100')->assertHeader('Cache-Control', 'no-store, private');

        $this->post(route('parent.quran.review', $id), ['action' => 'approve', 'comment' => 'Lancar!'])->assertSessionHas('success');
        $this->post(route('parent.quran.review', $id), ['action' => 'approve'])->assertSessionHas('danger');
        $tot = Progress::totals($this->ali);
        $this->assertSame([10, 10], [(int) $tot['xp'], (int) $tot['gp']]);
        $this->asChild($this->ali)->get(route('child.quran.show', $id))->assertOk()->assertSee('Lancar!')->assertDontSee('data-recorder', false);
        $this->postJson(route('child.quran.show', $id), ['audio' => $this->audio()])->assertStatus(422);
        $this->assertCount(1, Storage::disk('local')->allFiles('rakaman'));

        $this->asParent()->post(route('parent.quran.reopen', $id))->assertSessionHas('success');
        $this->assertSame(0, (int) Progress::totals($this->ali)['xp']);
        $this->assertSame('submitted', $this->row($id)->status);
        QuranTasks::review($this->fid, $this->pid, $id, true, null);
        $this->assertSame(10, (int) Progress::totals($this->ali)['xp']);
    }

    public function test_baca_semula_memerlukan_ulasan_dan_rakaman_baharu(): void
    {
        $id = $this->task();
        QuranTasks::submit($this->fid, $this->ali, $id, $this->audio(), 10);
        $first = $this->row($id)->audio_path;
        $this->asParent()->post(route('parent.quran.review', $id), ['action' => 'return'])->assertSessionHas('danger');
        $this->post(route('parent.quran.review', $id), ['action' => 'return', 'comment' => 'Ulang ayat 3'])->assertSessionHas('success');
        $this->asChild($this->ali)->get(route('child.quran.show', $id))->assertSee('Ulang ayat 3');
        $this->postJson(route('child.quran.show', $id))->assertStatus(422);
        $this->postJson(route('child.quran.show', $id), ['audio' => $this->audio()])->assertOk();
        Storage::disk('local')->assertMissing($first);
        $this->assertCount(1, Storage::disk('local')->allFiles('rakaman'));
    }

    public function test_tanpa_rakaman_pilihan_dan_pengesahan_terus(): void
    {
        $opt = $this->task(['record_mode' => 'optional']);
        $this->asChild($this->ali)->post(route('child.quran.show', $opt))->assertRedirect(route('child.quran'));
        $this->assertSame('submitted', $this->row($opt)->status);
        // Anak kecil membaca di hadapan ibu bapa
        $live = $this->task();
        $this->asParent()->post(route('parent.quran.review', $live), ['action' => 'approve'])->assertSessionHas('success');
        QuranTasks::reopen($this->fid, $this->pid, $live);
        $this->assertSame('assigned', $this->row($live)->status);
        // Tidak boleh dihantar sebelum tarikhnya
        $later = $this->task(['read_on' => date('Y-m-d', strtotime('+1 day')), 'record_mode' => 'off']);
        $this->asChild($this->ali)->post(route('child.quran.show', $later))->assertSessionHas('danger');
    }

    // ================== Privasi ==================

    public function test_rakaman_tidak_boleh_dibuka_oleh_adik_beradik_atau_keluarga_lain(): void
    {
        $id = $this->task();
        QuranTasks::submit($this->fid, $this->ali, $id, $this->audio(), 10);
        $this->asChild($this->ali)->get(route('child.quran.audio', $id))->assertOk();
        $this->asChild($this->siti)->get(route('child.quran.audio', $id))->assertNotFound();
        $this->get(route('child.quran.show', $id))->assertNotFound();
        $this->postJson(route('child.quran.show', $id), ['audio' => $this->audio()])->assertNotFound();
        $this->get(route('child.quran'))->assertOk()->assertDontSee('Al-Ikhlas');
        $o = FamilyService::create('Lain', 'Ibu', 'ibu@contoh.my', 'rahsia123', 'ibu');
        $this->asParent($o['user_id'], $o['family_id'])->get(route('parent.quran.audio', $id))->assertNotFound();
        $this->get(route('parent.quran.show', $id))->assertNotFound();
        $this->post(route('parent.quran.delete', $id))->assertSessionHas('danger');
        $this->post(route('parent.quran.review', $id), ['action' => 'approve'])->assertSessionHas('danger');
        $this->assertSame('submitted', $this->row($id)->status);
        auth()->logout();
        $this->flushSession();
        $this->get(route('parent.quran.audio', $id))->assertRedirect();
        // Ibu bapa dalam mod lihat sahaja boleh membuka halaman, tetapi tidak boleh menghantar
        $this->asParent()->withSession(['view_child' => $this->ali])->get(route('child.quran.show', $id))->assertOk();
        $this->postJson(route('child.quran.show', $id), ['audio' => $this->audio()])->assertStatus(403);
    }

    public function test_fail_bukan_audio_atau_terlalu_besar_ditolak(): void
    {
        $id = $this->task();
        $this->asChild($this->ali)->postJson(route('child.quran.show', $id), ['audio' => $this->file('<?php echo 1;')])->assertStatus(422);
        $this->postJson(route('child.quran.show', $id), ['audio' => UploadedFile::fake()->create('a.webm', Recordings::MAX_KB + 1)])->assertStatus(422);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame('assigned', $this->row($id)->status);
    }

    public function test_rakaman_lama_dipadam_kecuali_yang_disimpan_atau_belum_disemak(): void
    {
        [$old, $kept, $waiting] = [$this->task(), $this->task(), $this->task()];
        foreach ([$old, $kept, $waiting] as $id) {
            QuranTasks::submit($this->fid, $this->ali, $id, $this->audio(), 10);
        }
        QuranTasks::review($this->fid, $this->pid, $old, true, null);
        QuranTasks::review($this->fid, $this->pid, $kept, true, null, true);
        $path = $this->row($old)->audio_path;
        $this->travel(29)->days();
        DB::table('quran_tasks')->update(['submitted_at' => now()->subDays(90)]);
        DB::table('quran_tasks')->whereNotNull('reviewed_at')->update(['reviewed_at' => date('Y-m-d H:i:s', strtotime('-29 days'))]);
        $this->assertSame(0, QuranTasks::purge($this->fid));
        DB::table('quran_tasks')->whereNotNull('reviewed_at')->update(['reviewed_at' => date('Y-m-d H:i:s', strtotime('-31 days'))]);
        Settings::set($this->fid, 'quran_audio_days', '0');
        $this->assertSame(0, QuranTasks::purge($this->fid));
        Settings::set($this->fid, 'quran_audio_days', '30');
        $this->asParent()->get(route('parent.quran'))->assertOk();
        $this->assertNull($this->row($old)->audio_path);
        Storage::disk('local')->assertMissing($path);
        $this->assertNotNull($this->row($kept)->audio_path);
        $this->assertNotNull($this->row($waiting)->audio_path);
        $this->assertSame('done', $this->row($old)->status);
    }

    public function test_padam_tugasan_turut_memadam_rakaman_tetapi_bukan_yang_disahkan(): void
    {
        $id = $this->task();
        QuranTasks::submit($this->fid, $this->ali, $id, $this->audio(), 10);
        QuranTasks::review($this->fid, $this->pid, $id, true, null);
        $this->asParent()->post(route('parent.quran.delete', $id))->assertSessionHas('danger');
        QuranTasks::reopen($this->fid, $this->pid, $id);
        $this->post(route('parent.quran.delete', $id))->assertSessionHas('success');
        $this->assertNull($this->row($id));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_terjemahan_hanya_disimpan_jika_lengkap(): void
    {
        $path = QuranText::translationPath();
        $backup = is_file($path) ? file_get_contents($path) : null;
        @unlink($path);
        try {
            try {
                QuranText::saveTranslation("1|1|Satu\n1|2|Dua\n");
                $this->fail('Fail tidak lengkap sepatutnya ditolak.');
            } catch (RuntimeException) {
                $this->assertFalse(QuranText::hasTranslation());
            }
            $lines = '';
            foreach (Surah::LIST as $no => [, $n]) {
                for ($i = 1; $i <= $n; $i++) {
                    $lines .= "$no|$i|Maksud $no:$i\n";
                }
            }
            QuranText::saveTranslation($lines . "\n#=====\n# Source: Tanzil.net\n");
            $this->assertSame([18 => 'Maksud 31:18', 19 => 'Maksud 31:19'], QuranText::translation(31, 18, 19));
            $this->assertSame([6 => 'Maksud 114:6'], QuranText::translation(114, 6, 6));
            $id = $this->task();
            $this->asChild($this->ali)->get(route('child.quran.show', $id))->assertSee('Maksud 112:4')->assertSee('Basmeih')->assertSee('g-quran with-tr', false);
            $this->asParent()->get(route('parent.quran.show', $id))->assertSee('Maksud 112:4')->assertDontSee('belum dimuat turun');
            $this->asParent()->get(route('parent.quran.preview', ['surah' => 31, 'from_ayah' => 12, 'to_ayah' => 13]))->assertSee('Maksud 31:13')->assertSee('data-quran-tr=', false);
            unlink($path);
            $this->asParent()->get(route('parent.quran.show', $id))->assertOk()->assertSee('belum dimuat turun');
        } finally {
            @unlink($path);
            if ($backup !== null) {
                file_put_contents($path, $backup);
            }
        }
    }

    /** Di Pi, aplikasi berjalan di bawah /ghiras; pautan tanpa awalan itu pergi ke aplikasi lain. */
    public function test_pautan_relatif_mengekalkan_awalan_laluan(): void
    {
        $sub = ['SCRIPT_NAME' => '/ghiras/index.php', 'SCRIPT_FILENAME' => public_path('index.php'), 'PHP_SELF' => '/ghiras/index.php'];
        $id = $this->task(['surah' => 112, 'from_ayah' => 1, 'to_ayah' => 4]);
        $this->asChild($this->ali)->withServerVariables($sub)->get("http://localhost/ghiras/anak/bacaan/$id")->assertOk()
            ->assertSee('data-done="/ghiras/anak/bacaan"', false);
        $this->asParent()->withServerVariables($sub)->get('http://localhost/ghiras/ibubapa/bacaan/baru')->assertOk()
            ->assertSee('data-quran-form="/ghiras/ibubapa/bacaan/petikan"', false);
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS)) as $f) {
            $this->assertDoesNotMatchRegularExpression('/(?<!\w)route\((?:[^()]|\([^()]*\))*, false\)/', file_get_contents($f->getPathname()), $f->getPathname());
        }
    }
}
