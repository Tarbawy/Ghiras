<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FamilyService;
use App\Services\Progress;
use App\Services\Settings;
use App\Support\Sql;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** PIN sendiri, perasaan, profil diri, borang khas, nota, gambar dan jurnal. */
class ChildModulesTest extends TestCase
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
        Storage::fake('local');
        $r = FamilyService::create('Keluarga Ujian', 'Ayah', 'ayah@contoh.my', 'rahsia123', 'ayah');
        [$this->fid, $this->pid] = [$r['family_id'], $r['user_id']];
        $this->cid = $this->child($this->fid, 'Abdullah');
    }

    private function child(int $fid, string $name): int
    {
        $id = Sql::insert('users', ['name' => $name, 'username' => strtolower($name), 'pin_hash' => Hash::make('1234')]);
        Sql::insert('family_members', ['family_id' => $fid, 'user_id' => $id, 'role' => 'child', 'relation' => 'anak']);
        Sql::insert('child_profiles', ['user_id' => $id, 'family_id' => $fid]);
        foreach (DB::table('activities')->where('family_id', $fid)->pluck('id') as $a) {
            Sql::insert('activity_assignments', ['family_id' => $fid, 'activity_id' => $a, 'child_id' => $id]);
        }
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

    private function act(string $name): int
    {
        return (int) DB::table('activities')->where('family_id', $this->fid)->where('name', $name)->value('id');
    }

    private function log(int $act): ?object
    {
        return DB::table('activity_logs')->where('child_id', $this->cid)->where('activity_id', $act)->orderByDesc('id')->first();
    }

    public function test_child_changes_own_pin_and_parent_can_still_reset_it(): void
    {
        $this->asChild();
        $this->get('/anak/saya')->assertOk()->assertSee('Tukar PIN');
        $pin = fn () => DB::table('users')->where('id', $this->cid)->value('pin_hash');
        $post = fn ($cur, $new, $conf = null) => $this->post('/anak/pin', ['current_pin' => $cur, 'pin' => $new, 'pin_confirmation' => $conf ?? $new]);

        $post('9999', '2580')->assertSessionHas('danger');
        $post('1234', '2580', '2581')->assertSessionHasErrors('pin');
        $post('1234', '12')->assertSessionHasErrors('pin');
        $post('1234', '1111')->assertSessionHas('danger');
        $post('1234', '4567')->assertSessionHas('danger');
        $post('1234', '1234')->assertSessionHas('danger');
        $this->assertTrue(Hash::check('1234', $pin()));
        $post('1234', '2580')->assertSessionHas('success');
        $this->assertTrue(Hash::check('2580', $pin()));
        $this->assertDatabaseHas('audit_logs', ['action' => 'child.pin_change', 'user_id' => $this->cid]);

        for ($i = 0; $i < 5; $i++) {
            $post('0000', '7412');
        }
        $post('2580', '7412')->assertSessionHas('danger');
        $this->assertTrue(Hash::check('2580', $pin()));

        $this->asParent()->post("/ibubapa/anak/{$this->cid}/edit", ['name' => 'Abdullah', 'username' => 'abdullah', 'avatar' => '👦', 'pin' => '8080', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('8080', $pin()));
    }

    public function test_feelings_are_saved_once_a_day_and_parent_replies(): void
    {
        $this->asChild();
        $this->get('/anak')->assertOk()->assertSee('Perasaan saya hari ini');
        $this->get('/anak/perasaan?pilih=sedih')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->post('/anak/perasaan', ['mood' => 'entah'])->assertSessionHasErrors('mood');
        $this->post('/anak/perasaan', ['mood' => 'gembira', 'note' => 'Main bola'])->assertSessionHas('success');
        $this->post('/anak/perasaan', ['mood' => 'sedih', 'note' => 'Mainan <b>rosak</b>', 'wants_talk' => '1'])->assertSessionHas('success');
        $this->assertSame(1, DB::table('child_feelings')->count());
        $this->assertSame(0, Progress::totals($this->cid)['xp']); // tiada mata untuk perasaan

        $this->asParent();
        $this->get('/ibubapa')->assertOk()->assertSee('Abdullah mahu berbual')->assertDontSee('rosak');
        $this->get("/ibubapa/anak/{$this->cid}/perasaan")->assertOk()->assertSee('Mainan &lt;b&gt;rosak', false);
        $id = DB::table('child_feelings')->value('id');
        $this->post("/ibubapa/anak/{$this->cid}/perasaan/$id", ['reply' => 'Jom baiki sama-sama'])->assertSessionHas('success');
        $this->get('/ibubapa')->assertDontSee('mahu berbual');
        $this->asChild()->get('/anak/perasaan')->assertSee('Jom baiki sama-sama');
    }

    public function test_child_writes_profile_and_parent_reads_it(): void
    {
        $this->asChild();
        $this->get('/anak/profil')->assertOk()->assertSee('Cita-cita saya');
        $this->post('/anak/profil', ['about' => ['cita_cita' => 'Doktor', 'makanan_tak_suka' => 'Peria', 'hobi' => ' ', 'lain' => 'x']])->assertSessionHas('success');
        $this->assertSame(['cita_cita' => 'Doktor', 'makanan_tak_suka' => 'Peria'], \App\Services\ChildAbout::get($this->cid));
        $this->post('/anak/profil', ['about' => ['cita_cita' => str_repeat('a', 301)]])->assertSessionHasErrors();
        $this->asParent()->get("/ibubapa/anak/{$this->cid}/profil")->assertOk()->assertSee('Doktor')->assertSee('Peria');
    }

    public function test_vocab_form_counts_words_and_fills_journal(): void
    {
        $a = $this->act('Menghafal perkataan baharu');
        DB::table('activity_assignments')->where('activity_id', $a)->update(['target_qty' => 2]);
        $this->asChild();
        $this->get('/anak/amalan')->assertOk();
        $this->get("/anak/amalan/$a")->assertOk()->assertSee('Contoh ayat');

        // Tidak boleh ditanda tanpa mengisi borang
        $this->postJson('/anak/rekod', ['activity_id' => $a, 'date' => today_str(), 'mode' => 'done', 'qty' => 50])->assertStatus(422);
        $this->post("/anak/amalan/$a", ['date' => today_str(), 'f' => ['bahasa' => 'Arab'], 'r' => []])->assertSessionHasErrors('r');

        $one = [['perkataan' => 'كتاب', 'makna' => 'buku']];
        $this->post("/anak/amalan/$a", ['date' => today_str(), 'qty' => 50, 'f' => ['bahasa' => 'Arab'], 'r' => $one])->assertSessionHas('success');
        $this->assertSame(['partial', 1], [$this->log($a)->status, $this->log($a)->quantity]);
        $this->post("/anak/amalan/$a", ['date' => today_str(), 'f' => ['bahasa' => 'Arab', 'sumber' => 'Buku teks'], 'r' => [...$one, ['perkataan' => 'قلم', 'makna' => 'pen']]]);
        $this->assertSame(['done', 2], [$this->log($a)->status, $this->log($a)->quantity]);
        $this->assertSame(4, Progress::totals($this->cid)['xp']);

        $this->get('/anak/jurnal')->assertOk()->assertSee('قلم')->assertSee('Buku teks');
        $this->get("/anak/amalan/$a")->assertOk()->assertSee('كتاب');
        $this->asParent()->get("/ibubapa/anak/{$this->cid}/jurnal?jenis=vocab")->assertOk()->assertSee('كتاب');
        $this->get("/ibubapa/anak/{$this->cid}")->assertOk()->assertSee('قلم');
    }

    public function test_quran_reading_and_study_forms_reach_parent_approval(): void
    {
        $this->asChild();
        $hafaz = $this->act('Menghafaz al-Quran');
        $study = $this->act('Mengulang kaji / kerja sekolah');
        $book = $this->act('Membaca buku');
        foreach ([$hafaz, $study, $book] as $a) {
            $this->get("/anak/amalan/$a")->assertOk();
        }
        $q = ['date' => today_str(), 'f' => ['cara' => 'Menghafal'], 'r' => [['surah' => 67, 'dari' => 1, 'hingga' => 3]]];
        $this->post("/anak/amalan/$hafaz", $q)->assertSessionHas('success');
        $this->post("/anak/amalan/$study", ['date' => today_str(), 'f' => ['keliru' => 'Pecahan'], 'r' => [['subjek' => 'Matematik', 'tajuk' => 'Pecahan']]])->assertSessionHasNoErrors();
        $this->post("/anak/amalan/$book", ['date' => today_str(), 'qty' => 2, 'f' => ['tajuk' => 'Sang Kancil', 'sinopsis' => 'Kancil menipu buaya']])->assertSessionHasNoErrors();
        $this->assertSame(20, Progress::totals($this->cid)['xp']); // buku sahaja; dua lagi menunggu
        $this->get('/anak/amalan')->assertSee('Sang Kancil')->assertSee('Al-Mulk 1–3');

        $this->asParent()->get('/ibubapa/pengesahan')->assertOk()->assertSee('Al-Mulk 1–3')->assertSee('Matematik');
        $this->post('/ibubapa/pengesahan', ['ids' => [$this->log($hafaz)->id], 'action' => 'approve'])->assertSessionHas('success');
        $this->assertSame(35, Progress::totals($this->cid)['xp']);

        // Rekod yang telah disahkan tidak boleh diubah oleh anak
        $this->asChild()->get("/anak/amalan/$hafaz")->assertOk()->assertSee('tidak boleh diubah');
        $this->post("/anak/amalan/$hafaz", ['r' => [['surah' => 2, 'dari' => 1, 'hingga' => 286]]] + $q)->assertSessionHas('danger');
        $this->assertSame(35, Progress::totals($this->cid)['xp']);
        foreach (['quran', 'reading', 'study'] as $t) {
            $this->get("/anak/jurnal?jenis=$t")->assertOk()->assertDontSee('Belum ada catatan');
        }
    }

    public function test_note_and_photo_are_private_reencoded_and_deleted_with_record(): void
    {
        $a = $this->act('Membantu ibu bapa');
        $sib = $this->child($this->fid, 'Aisyah');
        $this->asChild();
        $up = fn ($note, $file) => $this->post("/anak/amalan/$a", ['date' => today_str(), 'qty' => 1, 'note' => $note, 'photo' => $file]);
        $up('Tolong Ayah basuh kereta', UploadedFile::fake()->image('kereta.jpg', 2000, 1000))->assertSessionHas('success');
        $log = $this->log($a);
        $this->assertSame('Tolong Ayah basuh kereta', $log->note);
        Storage::disk('local')->assertExists($log->photo_path);
        $img = $this->get("/anak/gambar/{$log->id}")->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame([1280, 640], array_slice(getimagesizefromstring($img->getContent()), 0, 2));
        $this->get('/anak/amalan')->assertSee('basuh kereta');

        // Bukan gambar ditolak; tiada rekod baharu
        $up('x', UploadedFile::fake()->createWithContent('jahat.jpg', '<?php echo 1;'))->assertSessionHas('danger');
        $this->assertSame(1, DB::table('activity_logs')->count());

        // Adik-beradik dan keluarga lain tidak boleh melihat
        $this->asChild($sib)->get("/anak/gambar/{$log->id}")->assertNotFound();
        $o = FamilyService::create('Lain', 'B', 'b@contoh.my', 'rahsia123', 'ibu');
        $this->asParent($o['user_id'], $o['family_id']);
        $this->get("/ibubapa/gambar/{$log->id}")->assertNotFound();
        foreach (['profil', 'perasaan', 'jurnal'] as $p) {
            $this->get("/ibubapa/anak/{$this->cid}/$p")->assertNotFound();
        }
        $this->asParent()->get("/ibubapa/gambar/{$log->id}")->assertOk();
        $this->get('/ibubapa/pengesahan')->assertOk()->assertSee("/ibubapa/gambar/{$log->id}", false);

        // Ganti gambar → fail lama dipadam; padam rekod → fail dipadam
        $this->asChild()->post("/anak/amalan/$a", ['date' => today_str(), 'log_id' => $log->id, 'photo' => UploadedFile::fake()->image('b.png', 50, 50)])->assertSessionHas('success');
        Storage::disk('local')->assertMissing($log->photo_path);
        $new = $this->log($a)->photo_path;
        $this->post('/anak/rekod', ['activity_id' => $a, 'date' => today_str(), 'mode' => 'undo', 'log_id' => $log->id, 'from' => 'entry'])->assertRedirect(route('child.activities') . "#amalan-$a");
        Storage::disk('local')->assertMissing($new);

        // Ibu bapa padam gambar sahaja
        $up('lagi', UploadedFile::fake()->image('c.jpg', 60, 60));
        $log = $this->log($a);
        $this->asParent()->post("/ibubapa/gambar/{$log->id}/padam")->assertSessionHas('success');
        Storage::disk('local')->assertMissing($log->photo_path);
        $this->assertDatabaseHas('activity_logs', ['id' => $log->id, 'photo_path' => null, 'note' => 'lagi']);
    }

    public function test_child_undoes_mistaken_extra_activity(): void
    {
        $a = $this->act('Membantu ibu bapa');
        DB::table('activities')->where('id', $a)->update(['verification' => 'self', 'points' => 5, 'per_unit' => 0]);
        $this->asChild();
        $rec = fn (string $mode, ?int $log = null, ?string $date = null) => $this->post('/anak/rekod',
            ['activity_id' => $a, 'date' => $date ?? today_str(), 'mode' => $mode, 'log_id' => $log]);
        $xp = fn () => Progress::totals($this->cid)['xp'];

        // Dua kali tertekan: batalkan satu sahaja, rekod yang satu lagi kekal
        $rec('done');
        $first = $this->log($a)->id;
        $rec('done');
        $second = $this->log($a)->id;
        $this->assertSame(10, $xp());
        $this->get('/anak/amalan')->assertOk()->assertSee('Batalkan Membantu ibu bapa');
        $rec('undo', $second)->assertSessionHas('success');
        $this->assertDatabaseMissing('activity_logs', ['id' => $second]);
        $this->assertDatabaseHas('activity_logs', ['id' => $first]);
        $this->assertSame(5, $xp());
        $this->assertSame(0, (int) DB::table('point_transactions')->where('ref_key', "log:$second")->sum('gp'));
        $this->assertSame(2, DB::table('point_transactions')->where('ref_key', "log:$second")->count());

        // Adik-beradik tidak boleh membatalkan rekod orang lain
        $this->asChild($this->child($this->fid, 'Aisyah'));
        $rec('undo', $first);
        $this->assertDatabaseHas('activity_logs', ['id' => $first]);

        // Rekod lama tidak boleh dibatalkan dengan menghantar tarikh hari ini
        $this->asChild();
        DB::table('activity_logs')->where('id', $first)->update(['log_date' => date('Y-m-d', strtotime('-30 days'))]);
        $rec('undo', $first);
        $this->assertDatabaseHas('activity_logs', ['id' => $first]);

        // Menunggu pengesahan boleh dibatalkan; selepas disahkan tidak lagi
        DB::table('activities')->where('id', $a)->update(['verification' => 'approval']);
        $rec('done');
        $rec('undo', $this->log($a)->id)->assertSessionHas('success');
        $this->assertSame(1, DB::table('activity_logs')->count());
        $rec('done');
        $log = $this->log($a)->id;
        \App\Services\Tracker::decide($this->fid, $this->pid, $log, true);
        $this->get('/anak/amalan')->assertOk()->assertDontSee('Batalkan Membantu ibu bapa');
        $rec('undo', $log)->assertSessionHas('danger');
        $this->assertDatabaseHas('activity_logs', ['id' => $log, 'status' => 'done']);
    }

    public function test_extra_activity_updates_in_place_without_losing_scroll_position(): void
    {
        $a = $this->act('Membantu ibu bapa');
        DB::table('activities')->where('id', $a)->update(['verification' => 'self', 'per_unit' => 0, 'form_type' => 'general']);
        $this->asChild();
        $this->get('/anak/amalan')->assertOk()->assertSee('id="kebaikan-tambahan"', false)
            ->assertSee('data-refresh="#kebaikan-tambahan"', false)->assertSee("id=\"amalan-$a\"", false);
        $body = ['activity_id' => $a, 'date' => today_str(), 'mode' => 'done'];
        $this->postJson('/anak/rekod', $body)->assertOk()->assertJson(['ok' => true, 'status' => 'done', 'message' => 'MasyaAllah, teruskan! 🌱']);
        $this->postJson('/anak/rekod', ['mode' => 'undo', 'log_id' => $this->log($a)->id] + $body)->assertOk()->assertJson(['message' => 'Rekod dibatalkan.']);

        // Tanpa JavaScript, dan selepas borang nota: kembali terus pada amalan itu
        $this->from('/anak/amalan')->post('/anak/rekod', $body)->assertRedirect(url('/anak/amalan') . "#amalan-$a");
        $this->post("/anak/amalan/$a", ['date' => today_str(), 'note' => 'Basuh kereta'])->assertRedirect(route('child.activities') . "#amalan-$a");
    }

    public function test_parent_configures_form_type_and_photo_rule(): void
    {
        $this->asParent()->get('/ibubapa/amalan')->assertOk()->assertSee('?jenis=vocab', false);
        $this->get('/ibubapa/amalan/baru?jenis=vocab')->assertOk()->assertSee('Menghafal perkataan baharu');
        $dom = DB::table('domains')->where('family_id', $this->fid)->value('id');
        $base = ['name' => 'Basuh pinggan', 'domain_id' => $dom, 'kind' => 'scheduled', 'points' => 5, 'verification' => 'self', 'assign' => [$this->cid]];
        $this->post('/ibubapa/amalan/baru', $base + ['form_type' => 'entah'])->assertSessionHasErrors('form_type');
        $this->post('/ibubapa/amalan/baru', $base + ['form_type' => 'general', 'photo_mode' => 'required'])->assertSessionHasNoErrors();
        $a = $this->act('Basuh pinggan');
        $this->asChild()->postJson('/anak/rekod', ['activity_id' => $a, 'date' => today_str(), 'mode' => 'done'])->assertStatus(422);
        $this->post("/anak/amalan/$a", ['date' => today_str()])->assertSessionHas('danger');

        // Borang pilihan: anak kecil masih boleh menanda dengan sekali tekan
        $this->asParent()->post("/ibubapa/amalan/$a/edit", $base + ['form_type' => 'reading', 'photo_mode' => 'off'])->assertSessionHasNoErrors();
        $this->asChild()->postJson('/anak/rekod', ['activity_id' => $a, 'date' => today_str(), 'mode' => 'done'])->assertOk()->assertJson(['status' => 'done']);
    }
}
