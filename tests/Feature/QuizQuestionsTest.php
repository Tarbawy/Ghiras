<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FamilyService;
use App\Services\QuizBank;
use App\Services\QuizFiles;
use App\Services\QuizQuestions;
use App\Services\Settings;
use App\Services\Together;
use App\Support\Sql;
use App\Support\Xlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/** Bank soalan kuiz keluarga: urus, import, eksport dan penggunaannya dalam permainan. */
class QuizQuestionsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const URL = '/ibubapa/kedai/bersama/soalan';
    private const PLACE = ['topic' => 'umum', 'level' => 0];

    private int $fid;
    private int $pid;
    private int $ali;
    private int $siti;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flush();
        $this->travelTo(now()->setTime(16, 0));
        ['family_id' => $this->fid, 'user_id' => $this->pid] = FamilyService::create('Keluarga Ujian', 'Ayah', 'ayah@contoh.my', 'rahsia123', 'ayah');
        $this->ali = $this->child('Ali', 8);
        $this->siti = $this->child('Siti', 15);
        $this->asParent();
    }

    private function child(string $name, int $age): int
    {
        $id = Sql::insert('users', ['name' => $name, 'username' => strtolower($name)]);
        Sql::insert('family_members', ['family_id' => $this->fid, 'user_id' => $id, 'role' => 'child', 'relation' => 'anak']);
        Sql::insert('child_profiles', ['user_id' => $id, 'family_id' => $this->fid, 'birth_date' => date('Y-m-d', strtotime("-$age years -1 month"))]);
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

    private static function q(string $question, string $answer = 'Ya', array $others = ['Tidak'], string $topic = 'umum', int $level = 0): array
    {
        return compact('topic', 'level', 'question', 'answer', 'others');
    }

    private function add(array ...$q): void
    {
        $this->assertSame(count($q), QuizQuestions::import($this->fid, $this->pid, $q));
    }

    private function parse(string $text): array
    {
        return QuizFiles::parse($text, self::PLACE)['items'];
    }

    public function test_parent_adds_edits_closes_and_deletes_questions(): void
    {
        $form = ['topic' => 'sains', 'level' => 1, 'question' => ' Apakah  gas yang kita hirup? ', 'answer' => 'Oksigen', 'others' => ['Helium', '', 'Neon', ''], 'is_active' => 1];
        $this->get(self::URL)->assertOk()->assertSee('Belum ada soalan keluarga');
        $this->post(self::URL . '/baru', $form + ['next' => 'again'])->assertRedirect(self::URL . '/baru');
        $this->get(self::URL . '/baru')->assertOk()->assertSee('value="sains" selected', false);
        $q = QuizQuestions::all($this->fid)[0];
        $this->assertSame(['Apakah gas yang kita hirup?', ['Helium', 'Neon'], 1, true], [$q['question'], $q['others'], $q['level'], $q['is_active']]);
        $this->get(self::URL)->assertSee('Apakah gas yang kita hirup?');
        $this->post(self::URL . '/baru', ['others' => ['oksigen']] + $form)->assertSessionHas('danger', 'Ada dua pilihan yang sama.');
        $this->post(self::URL . '/baru', ['others' => ['']] + $form)->assertSessionHas('danger');
        $this->post(self::URL . '/baru', ['topic' => 'campur'] + $form)->assertSessionHasErrors('topic');

        $this->get(self::URL . "/{$q['id']}")->assertOk()->assertSee('Oksigen');
        $this->post(self::URL . "/{$q['id']}", ['question' => 'Gas apa?', 'is_active' => 0] + $form)->assertSessionHas('success');
        $this->assertSame([['Gas apa?', false]], array_map(fn ($q) => [$q['question'], $q['is_active']], QuizQuestions::all($this->fid)));
        $this->assertSame([], QuizQuestions::active($this->fid));
        $this->post(self::URL, ['do' => 'open', 'ids' => [$q['id']]])->assertSessionHas('success');
        $this->assertCount(1, QuizQuestions::active($this->fid));
        $this->post(self::URL, ['do' => 'delete'])->assertSessionHasErrors('ids');
        $this->post(self::URL . "/{$q['id']}/padam")->assertSessionHas('success');
        $this->assertSame(0, QuizQuestions::count($this->fid));
    }

    public function test_editing_an_original_sirah_question_replaces_it(): void
    {
        $this->get(self::URL . '/baru?asal=ibu')->assertOk()->assertSee(QuizBank::sirah()['ibu'][1]);
        $this->post(self::URL . '/baru', self::q('Siapakah nama ibu Nabi ﷺ?', 'Aminah', ['Halimah'], 'sirah', 1) + ['is_active' => 1, 'from' => 'ibu'])->assertSessionHas('success');
        $this->assertSame(['ibu'], QuizBank::closedSirah($this->fid));
        $this->assertSame(1, QuizQuestions::count($this->fid));
        // Semua soalan asal ditutup: topik sirah kekal dengan soalan keluarga
        Together::saveSirah($this->fid, []);
        $this->assertSame('Aminah', ($q = QuizBank::make($this->fid, $this->ali, 8, 'sirah', 0, []))['o'][$q['a']]);
        $this->assertArrayHasKey('sirah', QuizBank::topicsFor($this->fid, 8));
        $this->assertArrayNotHasKey('sirah', QuizBank::topicsFor($this->fid, 15));
    }

    public function test_other_families_cannot_touch_the_questions(): void
    {
        $this->add(self::q('Soalan rahsia?'));
        $id = QuizQuestions::all($this->fid)[0]['id'];
        $o = FamilyService::create('Keluarga Lain', 'Ibu', 'ibu@contoh.my', 'rahsia123', 'ibu');
        $this->actingAs(User::find($o['user_id']))->withSession(['fid' => $o['family_id'], 'role' => 'parent']);
        $this->get(self::URL)->assertDontSee('Soalan rahsia?');
        $this->get(self::URL . "/$id")->assertNotFound();
        $this->post(self::URL . "/$id", self::q('Diubah?'))->assertNotFound();
        $this->post(self::URL . "/$id/padam")->assertNotFound();
        $this->post(self::URL, ['do' => 'delete', 'ids' => [$id]]);
        $this->get(self::URL . '/eksport?format=aiken')->assertSessionHas('danger');
        $this->assertSame('Soalan rahsia?', QuizQuestions::find($this->fid, $id)['question']);
        $this->asChild($this->ali)->get(self::URL)->assertStatus(302);
    }

    public function test_aiken_is_read_with_its_mistakes_reported(): void
    {
        $items = $this->parse("\xEF\xBB\xBF1. Apakah ibu negara\r\nMalaysia?\r\nA. Ipoh\r\nB) Kuala Lumpur\r\nc. Melaka\r\n\r\nANSWER: B\r\n\r\nTiada jawapan?\nA. Satu\nB. Dua\n\nما معنى كتاب؟\nA. Buku\nB. Pen\nJAWAPAN: A\n\nSalah huruf?\nA. Satu\nB. Dua\nANSWER: D\n\nSemua?\nA. Satu\nB. Semua di atas\nANSWER: B");
        $this->assertSame(['Apakah ibu negara Malaysia?', 'Kuala Lumpur', ['Ipoh', 'Melaka']], [$items[0]['q']['question'], $items[0]['q']['answer'], $items[0]['q']['others']]);
        $this->assertSame([null, 'Baris ANSWER tiada.', null, 'ANSWER: D tidak sepadan dengan mana-mana pilihan.', null], array_column($items, 'error'));
        $this->assertSame([1, 9, 13, 18, 23], array_column($items, 'line'));
        $this->assertSame('ما معنى كتاب؟', $items[2]['q']['question']);
        $this->assertCount(1, $items[4]['notes']);
        $this->assertSame('Buku', $this->parse(mb_convert_encoding("\u{FEFF}Apa?\r\nA. Buku\r\nB. Pen\r\nANSWER: A", 'UTF-16LE', 'UTF-8'))[0]['q']['answer']);
    }

    public function test_gift_is_read_and_unsupported_types_are_reported(): void
    {
        $items = $this->parse(<<<'G'
            // ulasan
            $CATEGORY: $course$/Sains/13 tahun ke atas

            ::S1:: Berapakah 2 \= 1 \+ \{x\}? {
            =1 #betul
            ~%-50%2 # salah
            ~3
            }

            [html]<p>Air mendidih pada 100&deg;C.</p>{TRUE}

            Ibu negara Malaysia ialah {~Ipoh =Kuala Lumpur} sejak dahulu.

            Dua betul? {=a =b ~c}

            Padankan. {=a -> b =c -> d}

            Tulis karangan. {}

            Berapa? {#5}
            G);
        $q = array_column($items, 'q');
        $this->assertSame(['sains', 3, 'Berapakah 2 = 1 \+ {x}?', '1', ['2', '3']], array_values($q[0]));
        $this->assertSame(['Air mendidih pada 100°C.', 'Betul', ['Salah']], [$q[1]['question'], $q[1]['answer'], $q[1]['others']]);
        $this->assertSame('Ibu negara Malaysia ialah _____ sejak dahulu.', $q[2]['question']);
        $this->assertSame([true, true, true, false, false, false, false], array_map(fn ($i) => $i['error'] === null, $items));
    }

    public function test_tables_are_read_from_excel_and_csv(): void
    {
        $csv = $this->parse("Soalan;Jawapan betul;Pilihan 1;Pilihan 2;Topik;Umur\n\"Apa; itu?\";Ya;Tidak;Mungkin;Matematik;2\nLagi?;Ya;Tidak;;Muzik;\n");
        $this->assertSame(['sifir', 2, 'Apa; itu?', 'Ya', ['Tidak', 'Mungkin']], array_values($csv[0]['q']));
        $this->assertSame(['umum', 'Topik “Muzik” tidak dikenali.'], [$csv[1]['q']['topic'], $csv[1]['notes'][0]]);
        // Sel yang disalin daripada Excel, tanpa baris tajuk
        $this->assertSame(['sains', 0, 'Berapa?', '3', ['4']], array_values($this->parse("Sains\t\tBerapa?\t3\t4\t\t")[0]['q']));
        // Fail yang disimpan oleh Excel: teks dikongsi, sel kosong tidak ditulis, dan nombor
        $path = tempnam(sys_get_temp_dir(), 'uji');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
        $zip->addFromString('xl/sharedStrings.xml', "<sst $ns><si><t>Soalan</t></si><si><t>Jawapan betul</t></si><si><t>Pilihan lain 1</t></si><si><r><t>0.1 + </t></r><r><t>0.2?</t></r></si></sst>");
        $zip->addFromString('xl/worksheets/sheet1.xml', "<worksheet $ns><sheetData><row r=\"1\"><c r=\"B1\" t=\"s\"><v>0</v></c><c r=\"D1\" t=\"s\"><v>1</v></c><c r=\"E1\" t=\"s\"><v>2</v></c></row>"
            . '<row r="4"><c r="B4" t="s"><v>3</v></c><c r="D4"><v>0.30000000000000004</v></c><c r="E4"><v>3</v></c></row></sheetData></worksheet>');
        $zip->close();
        $item = $this->parse(file_get_contents($path))[0];
        $this->assertSame(['0.1 + 0.2?', '0.3', ['3'], 4], [$item['q']['question'], $item['q']['answer'], $item['q']['others'], $item['line']]);
        $zip->open($path);
        $zip->addFromString('xl/worksheets/sheet1.xml', '<!DOCTYPE x [<!ENTITY a "b">]><worksheet/>');
        $zip->close();
        try {
            Xlsx::read($path);
            $this->fail('DOCTYPE mesti ditolak.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tidak sah', $e->getMessage());
        } finally {
            unlink($path);
        }
    }

    public function test_exports_can_be_imported_again_unchanged(): void
    {
        $list = [self::q('Berapakah 3 = {x} ~ #1: \\ y?', '=SUM(1)', ['~2', '{3}', 'a:b', 'A. lima'], 'sifir', 3), self::q('ما معنى «كتاب»؟', 'Buku', ['Pen'], 'arab', 1),
            self::q("Haji Wada’ & <b>?", 'Ya', ['Tidak', '50%']), ...QuizFiles::SAMPLES];
        foreach (['gift', 'xlsx'] as $f) {
            $items = QuizFiles::parse(QuizFiles::export($list, $f)[0], ['topic' => 'sirah', 'level' => 2])['items'];
            $this->assertSame($list, array_column($items, 'q'), $f);
        }
        $aiken = $this->parse(QuizFiles::export($list, 'aiken')[0]);
        $this->assertSame(array_map(fn ($q) => [$q['question'], $q['answer'], $q['others']], $list), array_map(fn ($i) => [$i['q']['question'], $i['q']['answer'], $i['q']['others']], $aiken));
        // Soalan sirah asal
        $res = $this->get(self::URL . '/eksport?format=gift&sirah=1&topic=sirah')->assertOk();
        $this->assertCount(count(QuizBank::sirah()), $this->parse($res->getContent()));
        foreach (array_keys(QuizFiles::FORMATS) as $f) {
            $this->assertCount(3, $this->parse($this->get(self::URL . "/contoh/$f")->assertOk()->getContent()));
        }
    }

    public function test_import_is_previewed_then_saved_without_duplicates(): void
    {
        $this->add(self::q('Sudah ada?'));
        $text = "Sudah ada\nA. Ya\nB. Tidak\nANSWER: A\n\nBaharu <i>?\nA. Ya\nB. Tidak\nANSWER: B\n\nRosak?\nA. Ya";
        $this->get(self::URL . '/import')->assertOk();
        $res = $this->post(self::URL . '/import', ['file' => UploadedFile::fake()->createWithContent('soalan.txt', $text)] + self::PLACE)->assertOk()
            ->assertSee('1 soalan baharu, 1 sudah ada, 1 bermasalah')->assertSee('Baharu &lt;i&gt;?', false)->assertSee('Baris 11');
        $this->assertSame(1, QuizQuestions::count($this->fid));
        preg_match_all('/name="pick\[\]" value="([^"]*)"/', $res->getContent(), $m);
        $pick = array_map('html_entity_decode', $m[1]);
        $this->assertCount(2, $pick);
        $this->post(self::URL . '/import/simpan', ['pick' => $pick])->assertSessionHas('success', '1 soalan diimport.');
        $this->post(self::URL . '/import/simpan', ['pick' => $pick])->assertSessionHas('danger'); // dihantar dua kali
        $this->assertSame(['Sudah ada?', 'Baharu <i>?'], array_column(QuizQuestions::all($this->fid), 'question'));
        $this->post(self::URL . '/import/simpan', ['pick' => ['{"topic":"campur","question":"x"}', '5']])->assertSessionHas('danger');

        $this->post(self::URL . '/import', self::PLACE)->assertSessionHasErrors('file');
        $this->post(self::URL . '/import', ['text' => 'bukan soalan'] + self::PLACE)->assertSessionHas('danger');
        $this->post(self::URL . '/import', ['file' => UploadedFile::fake()->createWithContent('a.php', $text)] + self::PLACE)->assertSessionHasErrors('file');
        $this->post(self::URL . '/import', ['file' => UploadedFile::fake()->createWithContent('a.xlsx', "PK\x03\x04rosak")] + self::PLACE)->assertSessionHas('danger');
        DB::table('quiz_questions')->insert(array_map(fn ($i) => ['family_id' => $this->fid, 'topic' => 'umum', 'question' => "S$i", 'answer' => 'a', 'others' => '["b"]'], range(1, QuizQuestions::MAX_FAMILY - 2)));
        $this->post(self::URL . '/import/simpan', ['pick' => [json_encode(self::q('Lebih?'))]])->assertSessionHas('danger');
        $this->get(self::URL)->assertOk();
    }

    public function test_family_questions_appear_in_games_by_topic_and_age(): void
    {
        $list = array_map(fn ($i) => self::q("Sains $i?", 'Ya', ['Tidak'], 'sains', 1), range(1, 5));
        $this->add(...array_slice($list, 0, 4));
        $this->asChild($this->ali)->get('/anak/bersama')->assertOk()->assertDontSee('Sains');
        $this->post('/anak/bersama', ['game' => 'kuiz', 'topic' => 'sains'])->assertSessionHasErrors('topic');
        $this->asParent()->add($list[4]);
        $this->asChild($this->ali)->get('/anak/bersama')->assertSee('Sains');
        $this->asChild($this->siti)->get('/anak/bersama')->assertDontSee('Sains');
        $this->post('/anak/bersama', ['game' => 'kuiz', 'topic' => 'sains'])->assertSessionHasNoErrors(); // "Main sekali lagi" oleh kakak

        $used = [];
        for ($i = 0; $i < 10; $i++) {
            $q = QuizBank::make($this->fid, $this->ali, 8, 'sains', $i, $used);
            $this->assertStringStartsWith('q:', $q['k']);
            $this->assertSame('Ya', $q['o'][$q['a']]);
            $this->assertSame($i >= 5, in_array($q['k'], $used, true)); // berulang hanya selepas semuanya ditanya
            $used = [...array_diff($used, [$q['k']]), $q['k']];
        }
        // Kakak yang tiada soalan sains untuk umurnya mendapat kira-kira
        $this->assertStringStartsWith('m:', QuizBank::make($this->fid, $this->siti, 15, 'sains', 0, [])['k']);
        // Campur: satu daripada tiga
        $this->assertSame('Sains', QuizBank::make($this->fid, $this->ali, 8, 'campur', 2, [])['ask']);
        $this->assertNotSame('Sains', QuizBank::make($this->fid, $this->ali, 8, 'campur', 1, [])['ask']);
        // Topik terbina: soalan keluarga turut muncul, dengan tulisan Arab dikenali
        $this->asParent()->add(self::q('كتاب', 'قلم', ['بيت', 'باب', 'ولد', 'بنت'], 'arab', 1));
        $seen = array_map(fn () => QuizBank::make($this->fid, $this->ali, 8, 'arab', 0, []), range(1, 40));
        $own = array_values(array_filter($seen, fn ($q) => str_starts_with($q['k'], 'q:')));
        $this->assertNotEmpty($own);
        $this->assertLessThan(40, count($own));
        $this->assertSame([true, true, 5], [$own[0]['ar'], $own[0]['oar'], count($own[0]['o'])]);
        $this->assertSame([0, 8], [Together::reading('Pendek?'), Together::reading(str_repeat('a', 200))]);
    }

    public function test_fifth_option_can_be_answered(): void
    {
        $this->add(...array_map(fn ($i) => self::q("Umum $i?", 'e', ['a', 'b', 'c', 'd']), range(1, 5)));
        $room = Together::create($this->fid, $this->ali, 'kuiz', 'umum');
        Together::join($this->fid, $room, $this->siti);
        $this->asChild($this->ali)->postJson("/anak/bersama/$room", ['action' => 'start'])->assertOk();
        $this->travel(Together::COUNTDOWN)->seconds();
        $this->postJson("/anak/bersama/$room", ['action' => 'next', 'player' => $this->ali])->assertJsonCount(5, 'question.o');
        $q = json_decode(DB::table('party_players')->where('child_id', $this->ali)->value('question'), true);
        [$q['o'][$q['a']], $q['o'][4], $q['a']] = [$q['o'][4], $q['o'][$q['a']], 4];
        DB::table('party_players')->where('child_id', $this->ali)->update(['question' => json_encode($q)]);
        $this->postJson("/anak/bersama/$room", ['action' => 'answer', 'player' => $this->ali, 'n' => 0, 'choice' => 4])->assertOk()->assertJsonPath('result.ok', true);
    }
}
