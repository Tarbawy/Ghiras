<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Boards\Checkers;
use App\Services\Duel;
use App\Services\FamilyService;
use App\Services\Games;
use App\Services\Progress;
use App\Services\QuizBank;
use App\Services\Rewards;
use App\Services\Settings;
use App\Services\SnakeQuiz;
use App\Services\Together;
use App\Support\Sql;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

/** Permainan bersama adik-beradik: hadiah daripada sistem, dalam had GP dan had masa sehari. */
class TogetherTest extends TestCase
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
        $this->travelTo(now()->setTime(16, 0));
        ['family_id' => $this->fid, 'user_id' => $this->pid] = FamilyService::create('Keluarga Ujian', 'Ayah', 'ayah@contoh.my', 'rahsia123', 'ayah');
        $this->ali = $this->child($this->fid, 'Ali', 8);
        $this->siti = $this->child($this->fid, 'Siti', 15);
    }

    private function child(int $fid, string $name, int $age): int
    {
        $id = Sql::insert('users', ['name' => $name, 'username' => strtolower($name), 'pin_hash' => Hash::make('1234')]);
        Sql::insert('family_members', ['family_id' => $fid, 'user_id' => $id, 'role' => 'child', 'relation' => 'anak']);
        Sql::insert('child_profiles', ['user_id' => $id, 'family_id' => $fid, 'birth_date' => date('Y-m-d', strtotime("-$age years -1 month"))]);
        return $id;
    }

    private function asChild(int $id, ?int $fid = null): static
    {
        return $this->actingAs(User::find($id))->withSession(['fid' => $fid ?? $this->fid, 'role' => 'child']);
    }

    private function asParent(): static
    {
        return $this->actingAs(User::find($this->pid))->withSession(['fid' => $this->fid, 'role' => 'parent']);
    }

    private function act(int $child, int $room, string $action, array $d = []): array
    {
        return Together::act($this->fid, $child, $room, ['action' => $action] + $d);
    }

    /** Bilik dengan Ali (tuan rumah) dan Siti, sudah bermula dan kiraan undur tamat. */
    private function started(string $game, string $topic = 'campur'): int
    {
        $room = Together::create($this->fid, $this->ali, $game, $topic);
        Together::join($this->fid, $room, $this->siti);
        $this->act($this->ali, $room, 'start');
        $this->travel(Together::COUNTDOWN)->seconds();
        return $room;
    }

    /** Jawab satu soalan; $by ialah peranti yang digunakan. */
    private function reply(int $room, int $child, bool $right, int $seconds = 2, ?int $by = null): array
    {
        $by ??= $child;
        $q = $this->act($by, $room, 'next', ['player' => $child])['question'];
        $this->travel($seconds)->seconds();
        $a = json_decode(DB::table('party_players')->where('room_id', $room)->where('child_id', $child)->value('question'), true)['a'];
        return $this->act($by, $room, 'answer', ['player' => $child, 'n' => $q['n'], 'choice' => $right ? $a : ($a + 1) % 4]);
    }

    private function gp(int $child): array
    {
        return Progress::totals($child);
    }

    private function refused(callable $fn, string $contains): void
    {
        try {
            $fn();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($contains, $e->getMessage());
            return;
        }
        $this->fail("Dijangka ditolak: $contains");
    }

    public function test_quiz_match_pays_winner_and_loser_from_the_system(): void
    {
        Sql::insert('point_transactions', ['family_id' => $this->fid, 'child_id' => $this->siti, 'xp' => 50, 'gp' => 50, 'source' => 'spontaneous', 'reason' => 'ujian']);
        $room = $this->started('kuiz');
        for ($i = 0; $i < 10; $i++) {
            $a = $this->reply($room, $this->ali, $i < 8);
            $s = $this->reply($room, $this->siti, $i < 5);
        }
        $this->assertSame('playing', $a['status']);
        $this->assertSame('done', $s['status']);
        // Ali menang 8 GP; Siti mendapat 3 GP dan GP asalnya tidak berkurang
        $this->assertSame(['xp' => 0, 'gp' => 8], $this->gp($this->ali));
        $this->assertSame(['xp' => 50, 'gp' => 53], $this->gp($this->siti));
        $this->assertSame([true, false], array_column($s['players'], 'winner'));
        // GP adik-beradik lain tidak didedahkan
        $this->assertArrayNotHasKey('gp', $s['players'][0]);
        $this->assertSame(3, $s['players'][1]['gp']);
        // Permintaan selepas tamat tidak memberi GP lagi
        $this->act($this->ali, $room, 'poll');
        $this->assertSame(8, $this->gp($this->ali)['gp']);
        // GP permainan tidak menolong mencapai sasaran ganjaran
        $this->assertSame([], Rewards::dailyGp($this->fid, today_str())[$this->ali] ?? []);
        $this->assertGreaterThan(30, (int) DB::table('game_days')->where('child_id', $this->ali)->value('seconds'));
    }

    public function test_speed_bonus_late_answers_and_repeated_submissions(): void
    {
        $room = $this->started('kuiz', 'sifir');
        $q = $this->act($this->ali, $room, 'next', ['player' => $this->ali])['question'];
        $this->assertArrayNotHasKey('a', $q);
        $this->assertSame([20, 0], [$q['limit'], $q['n']]);
        $this->travel(1)->seconds();
        // Meminta semula tidak menukar soalan atau memulangkan masa
        $again = $this->act($this->ali, $room, 'next', ['player' => $this->ali])['question'];
        $this->assertSame([$q['q'], 19000], [$again['q'], $again['left']]);
        $a = json_decode(DB::table('party_players')->where('child_id', $this->ali)->value('question'), true)['a'];
        $send = fn () => $this->act($this->ali, $room, 'answer', ['player' => $this->ali, 'n' => 0, 'choice' => $a]);
        $this->assertSame([true, 15], [$send()['result']['ok'], $send()['players'][0]['score']]); // dihantar dua kali, dikira sekali
        $this->assertSame(1, (int) DB::table('party_players')->where('child_id', $this->ali)->value('answered'));
        $late = $this->reply($room, $this->ali, true, 23);
        $this->assertSame([false, true, 15], [$late['result']['ok'], $late['result']['late'], $late['players'][0]['score']]);
        // Tidak boleh menjawab bagi pihak anak pada peranti lain
        $this->refused(fn () => $this->act($this->ali, $room, 'next', ['player' => $this->siti]), 'tidak dijumpai pada peranti');
    }

    public function test_mosque_needs_everyone_and_pays_more_than_a_match(): void
    {
        $room = $this->started('masjid', 'arab');
        for ($i = 0; $i < 15; $i++) {
            $r = $this->reply($room, $this->siti, true, 1);
        }
        // Lima bata terakhir disimpan untuk Ali
        $this->assertSame([15, 20, false], [$r['bricks'], $r['total'], $r['me'][0]['build']]);
        $this->assertArrayNotHasKey('question', $this->act($this->siti, $room, 'next', ['player' => $this->siti]));
        $this->assertArrayNotHasKey('correct', $r['players'][1]);
        $this->reply($room, $this->ali, false, 1);
        $this->assertSame(3000, $this->act($this->ali, $room, 'next', ['player' => $this->ali])['wait']);
        $this->travel(3)->seconds();
        for ($i = 0; $i < 5; $i++) {
            $r = $this->reply($room, $this->ali, true, 1);
        }
        $this->assertSame(['done', true], [$r['status'], $r['won']]);
        $this->assertSame([12, 12], [$this->gp($this->ali)['gp'], $this->gp($this->siti)['gp']]);
    }

    public function test_unfinished_mosque_and_idle_players(): void
    {
        $room = $this->started('masjid');
        for ($i = 0; $i < 4; $i++) {
            $this->reply($room, $this->ali, true);
        }
        $this->travel(Together::LENGTH)->seconds();
        // Kedua-dua telefon ditutup: anak lain yang membuka lobi menyelesaikan permainan itu
        $this->asChild($this->siti)->post('/anak/bersama/senarai')->assertOk();
        $this->assertSame([3, 0], [$this->gp($this->ali)['gp'], $this->gp($this->siti)['gp']]);
        $this->assertSame(0, (int) DB::table('party_rooms')->where('id', $room)->value('won'));
        // Masa dikira hanya sehingga telefon berhenti memberi khabar
        $this->assertLessThan(60, (int) DB::table('game_days')->where('child_id', $this->siti)->value('seconds'));
    }

    public function test_no_winner_when_rival_does_not_play_and_vanished_phone_is_not_waited_for(): void
    {
        $room = $this->started('kuiz');
        for ($i = 0; $i < 10; $i++) {
            $r = $this->reply($room, $this->ali, true, 4);
        }
        $this->assertSame('done', $r['status']); // Siti tidak memberi khabar selama lebih 30 saat
        $this->assertSame([false, 3], [$r['players'][0]['winner'], $r['players'][0]['gp']]);
        $this->assertSame(0, $this->gp($this->siti)['gp']);
    }

    public function test_daily_gp_cap_and_shared_time_limit(): void
    {
        Together::saveSettings($this->fid, ['on' => 1, 'from' => '08:00', 'until' => '21:00', 'cap' => 10, 'team' => 12, 'win' => 8, 'join' => 3]);
        $round = function () {
            $room = $this->started('kuiz');
            for ($i = 0; $i < 10; $i++) {
                $this->reply($room, $this->ali, true, 1);
                $this->reply($room, $this->siti, $i < 5, 1);
            }
        };
        $round();
        $this->assertSame([8, 3], [$this->gp($this->ali)['gp'], $this->gp($this->siti)['gp']]);
        $round();
        $this->assertSame([10, 6], [$this->gp($this->ali)['gp'], $this->gp($this->siti)['gp']]);
        $round();
        $this->assertSame([10, 9], [$this->gp($this->ali)['gp'], $this->gp($this->siti)['gp']]);
        $this->travel(1)->days();
        $round();
        $this->assertSame(18, $this->gp($this->ali)['gp']);

        // Had masa sehari yang sama dengan permainan dalam kedai
        Games::saveSettings($this->fid, true, [$this->ali => 5]);
        Games::addPlayed($this->ali, now()->toDateString(), 120);
        $this->assertSame('daily', Together::blocked($this->fid, $this->ali));
        $this->refused(fn () => Together::create($this->fid, $this->ali, 'kuiz', 'campur'), 'esok');
        Games::saveSettings($this->fid, false, []);
        $this->asChild($this->siti)->get('/anak/bersama')->assertRedirect('/anak');
        $this->get('/anak')->assertDontSee('Main bersama');
        Games::saveSettings($this->fid, true, []);
        $this->travelTo(now()->setTime(22, 0));
        $this->assertSame('hours', Together::blocked($this->fid, $this->siti));
        $this->get('/anak/bersama')->assertOk()->assertSee('bukan waktu bermain')->assertDontSee('Ajak adik-beradik');
    }

    public function test_children_meet_through_the_lobby(): void
    {
        $this->asChild($this->ali)->get('/anak')->assertSee('Main bersama');
        $this->get('/anak/kedai')->assertDontSee('Main bersama');
        $this->get('/anak/bersama')->assertOk()->assertSee('Bina Masjid')->assertSee('Kuiz Pantas');
        $this->post('/anak/bersama', ['game' => 'ludo', 'topic' => 'campur'])->assertSessionHasErrors('game');
        $res = $this->post('/anak/bersama', ['game' => 'kuiz', 'topic' => 'campur']);
        $room = (int) DB::table('party_rooms')->value('id');
        $res->assertRedirect("/anak/bersama/$room");
        $this->get("/anak/bersama/$room")->assertOk();
        $this->postJson("/anak/bersama/$room", ['action' => 'start'])->assertStatus(422)->assertJsonPath('error', 'Perlu sekurang-kurangnya dua orang untuk bermula.');

        $this->asChild($this->siti)->get('/anak')->assertSee('Ali mengajak kamu bermain');
        $this->get("/anak/bersama/$room")->assertRedirect('/anak/bersama'); // belum menyertai
        $this->post('/anak/bersama/senarai')->assertSee('Ali mengajak kamu bermain')->assertSee('Sertai');
        $this->post("/anak/bersama/$room/sertai")->assertRedirect("/anak/bersama/$room");
        $this->postJson("/anak/bersama/$room", ['action' => 'start'])->assertStatus(422); // bukan yang mengajak
        $this->postJson("/anak/bersama/$room", ['action' => 'poll'])->assertJsonCount(2, 'players')->assertJsonPath('host', false);
        $this->post('/anak/bersama', ['game' => 'kuiz', 'topic' => 'campur'])->assertSessionHas('danger'); // satu bilik pada satu masa
        // Telefon Siti terputus: dia tidak dibawa masuk
        $this->travel(25)->seconds();
        $this->asChild($this->ali)->postJson("/anak/bersama/$room", ['action' => 'start'])->assertStatus(422);
        $this->asChild($this->siti)->postJson("/anak/bersama/$room", ['action' => 'poll']);
        $this->asChild($this->ali)->postJson("/anak/bersama/$room", ['action' => 'start'])->assertOk()->assertJsonPath('status', 'playing')->assertJsonPath('starts_in', 4000);
        // Belum boleh menjawab semasa kiraan undur
        $this->postJson("/anak/bersama/$room", ['action' => 'next', 'player' => $this->ali])->assertJsonMissingPath('question');
    }

    public function test_two_children_share_one_device_with_pin(): void
    {
        $room = Together::create($this->fid, $this->ali, 'kuiz', 'sifir');
        $this->asChild($this->ali)->postJson("/anak/bersama/$room/kongsi", ['child' => $this->siti, 'pin' => '9999'])->assertStatus(422)->assertJsonPath('error', 'PIN tidak tepat. Cuba lagi ya!');
        $this->postJson("/anak/bersama/$room/kongsi", ['child' => $this->ali, 'pin' => '1234'])->assertStatus(422);
        $this->postJson("/anak/bersama/$room/kongsi", ['child' => $this->siti, 'pin' => '1234'])->assertOk()->assertJsonCount(2, 'me');
        $omar = $this->child($this->fid, 'Omar', 11);
        $this->postJson("/anak/bersama/$room/kongsi", ['child' => $omar, 'pin' => '1234'])->assertStatus(422);
        $this->act($this->ali, $room, 'start');
        $this->travel(Together::COUNTDOWN)->seconds();
        for ($i = 0; $i < 10; $i++) {
            $this->reply($room, $this->ali, $i < 4, 1);
            $r = $this->reply($room, $this->siti, true, 1, $this->ali);
        }
        $this->assertSame('done', $r['status']);
        $this->assertSame([3, 8], [$this->gp($this->ali)['gp'], $this->gp($this->siti)['gp']]);
    }

    public function test_leaving_closing_and_abandoned_rooms(): void
    {
        $room = Together::create($this->fid, $this->ali, 'kuiz', 'sifir');
        Together::join($this->fid, $room, $this->siti);
        $this->act($this->siti, $room, 'leave');
        $this->assertNull(Together::current($this->fid, $this->siti));
        $this->act($this->ali, $room, 'leave');
        $this->assertSame('cancelled', DB::table('party_rooms')->value('status'));
        $this->assertSame([], Together::open($this->fid));
        $room = Together::create($this->fid, $this->ali, 'kuiz', 'sifir');
        $this->travel(3)->minutes();
        $this->assertNull(Together::invitation($this->fid, $this->siti));
        $this->refused(fn () => Together::join($this->fid, $room, $this->siti), 'ditutup');
        $this->assertNotSame($room, Together::create($this->fid, $this->ali, 'masjid', 'sifir')); // bilik lama tidak menghalang
    }

    public function test_other_families_and_view_only_mode_are_kept_out(): void
    {
        $room = Together::create($this->fid, $this->ali, 'kuiz', 'sifir');
        $o = FamilyService::create('Keluarga Lain', 'Ibu', 'ibu@contoh.my', 'rahsia123', 'ibu');
        $umar = $this->child($o['family_id'], 'Umar', 9);
        $this->asChild($umar, $o['family_id'])->get("/anak/bersama/$room")->assertRedirect('/anak/bersama');
        $this->postJson("/anak/bersama/$room", ['action' => 'poll'])->assertStatus(422);
        $this->post("/anak/bersama/$room/sertai")->assertSessionHas('danger');
        $this->asChild($this->ali)->postJson("/anak/bersama/$room/kongsi", ['child' => $umar, 'pin' => '1234'])->assertStatus(422);
        $this->assertSame(1, DB::table('party_players')->count());
        $this->asParent()->withSession(['view_child' => $this->ali])->get('/anak/bersama')->assertOk();
        $this->get("/anak/bersama/$room")->assertRedirect('/anak/bersama');
        $this->postJson("/anak/bersama/$room", ['action' => 'start'])->assertForbidden();
    }

    public function test_parent_settings_and_sirah_review(): void
    {
        $form = ['on' => 1, 'from' => '09:00', 'until' => '20:00', 'cap' => 30, 'team' => 15, 'win' => 10, 'join' => 5];
        $this->asParent()->get('/ibubapa/kedai/bersama')->assertOk()->assertSee('Soalan kuiz');
        $this->get('/ibubapa/kedai/bersama/soalan')->assertOk()->assertSee('Semak soalan sirah');
        $this->post('/ibubapa/kedai/bersama', $form)->assertSessionHas('success');
        $this->assertSame(30, Settings::int($this->fid, 'party_cap'));
        $this->post('/ibubapa/kedai/bersama', ['team' => 9] + $form)->assertSessionHas('danger'); // misi bersama mesti memberi lebih
        $this->post('/ibubapa/kedai/bersama', ['until' => '08:00'] + $form)->assertSessionHas('danger');
        $this->post('/ibubapa/kedai/bersama/sirah', ['open' => ['ibu', 'bapa']])->assertSessionHas('success');
        for ($i = 0; $i < 10; $i++) {
            $this->assertContains(QuizBank::make($this->fid, $this->ali, 8, 'sirah', $i, [])['k'], ['s:ibu', 's:bapa']);
        }
        $this->post('/ibubapa/kedai/bersama/sirah', [])->assertSessionHas('success');
        $this->assertStringStartsWith('m:', QuizBank::make($this->fid, $this->ali, 8, 'sirah', 0, [])['k']);
        $this->asChild($this->ali)->get('/anak/bersama')->assertDontSee('Sirah');
        $this->asParent()->post('/ibubapa/kedai/bersama', ['on' => 0] + $form);
        $this->assertFalse(Together::available($this->fid, $this->ali));
    }

    public function test_questions_are_well_formed_and_use_the_childs_own_words(): void
    {
        foreach ([null, 5, 7, 9, 11, 16] as $age) {
            foreach (array_keys(QuizBank::TOPICS) as $topic) {
                $used = [];
                for ($i = 0; $i < 60; $i++) {
                    $q = QuizBank::make($this->fid, $this->ali, $age, $topic, $i, $used);
                    $this->assertCount(4, array_unique($q['o']), $q['q']);
                    $this->assertIsInt($q['a']);
                    if ($i < 10 && $topic !== 'sifir') {
                        $this->assertNotContains($q['k'], $used);
                    }
                    $used = [...array_diff($used, [$q['k']]), $q['k']];
                }
            }
        }
        foreach (QuizBank::sirah() as $code => [$level, , $right, $others]) {
            $this->assertContains($level, [1, 2, 3], $code);
            $this->assertCount(4, array_unique([$right, ...$others]), $code);
        }
        foreach (['arab', 'inggeris'] as $lang) {
            foreach ([1, 2, 3] as $level) {
                $w = QuizBank::words($lang, $level);
                $this->assertSame(count($w), count(array_unique($w)), "$lang $level");
            }
        }
        $act = (int) DB::table('activities')->where('family_id', $this->fid)->value('id');
        $log = fn (string $status, string $word) => Sql::insert('activity_logs', ['family_id' => $this->fid, 'child_id' => $this->ali, 'activity_id' => $act, 'log_date' => today_str(), 'status' => $status,
            'logged_by' => $this->ali, 'details' => json_encode(['type' => 'vocab', 'fields' => ['bahasa' => 'Arab'], 'rows' => [['perkataan' => $word, 'makna' => 'gajah']]])]);
        $log('done', 'فِيل');
        $log('pending', 'خطأ'); // belum disahkan: tidak ditanya
        $this->assertSame(['فِيل' => 'gajah'], QuizBank::ownWords($this->ali, 'arab'));
        $seen = [];
        for ($i = 0; $i < 40; $i++) {
            $q = QuizBank::make($this->fid, $this->ali, 8, 'arab', $i, []);
            $seen[$q['q']] = $q['o'][$q['a']];
        }
        $this->assertSame('gajah', $seen['فِيل'] ?? null);
    }

    // ================== Dam dan Catur ==================

    private function board(int $room): array
    {
        return json_decode(DB::table('party_rooms')->where('id', $room)->value('board'), true);
    }

    /** Buat langkah bagi anak yang mendapat giliran, cth. e2e4. */
    private function play(int $room, string $move, int $seconds = 1, ?int $by = null): array
    {
        $sq = fn (string $s) => (8 - (int) $s[1]) * 8 + ord($s[0]) - 97;
        $this->travel($seconds)->seconds();
        $b = $this->board($room);
        $who = $b['sides'][$b['turn']];
        return $this->act($by ?? $who, $room, 'move', ['player' => $who, 'n' => $b['n'], 'from' => $sq(substr($move, 0, 2)), 'to' => $sq(substr($move, 2, 2))]);
    }

    private function line(int $room, string $moves): array
    {
        foreach (explode(' ', $moves) as $m) {
            $r = $this->play($room, $m);
        }
        return $r;
    }

    public function test_chess_mate_pays_winner_and_loser(): void
    {
        $room = $this->started('catur', 'm5');
        $r = $this->line($room, 'e2e4 e7e5 d1h5 b8c6 f1c4 g8f6 h5f7'); // syahmat dalam empat langkah
        ['w' => $white, 'b' => $black] = $this->board($room)['sides'];
        $this->assertSame(['done', ['by' => 'mate', 'win' => 'w']], [$r['status'], $r['board']['over']]);
        $this->assertSame([['xp' => 0, 'gp' => 8], ['xp' => 0, 'gp' => 3]], [$this->gp($white), $this->gp($black)]);
        $this->assertSame([], Rewards::dailyGp($this->fid, today_str())[$white] ?? []);
        $this->assertSame(7, (int) DB::table('game_days')->where('child_id', $white)->value('seconds'));
        $this->act($white, $room, 'poll');
        $this->play($room, 'a7a6'); // permainan sudah tamat
        $this->assertSame(8, $this->gp($white)['gp']);
        $this->asParent()->get('/ibubapa/kedai/bersama')->assertSee('Catur')->assertSee('4 langkah');
    }

    public function test_board_moves_are_checked_by_the_server(): void
    {
        $room = $this->started('catur', 'm5');
        ['w' => $white, 'b' => $black] = $this->board($room)['sides'];
        $this->assertCount(20, $this->act($white, $room, 'poll')['board']['moves']);
        $this->assertSame([], $this->act($black, $room, 'poll')['board']['moves']);
        $this->refused(fn () => $this->play($room, 'e2e5'), 'tidak dibenarkan');
        $this->refused(fn () => $this->act($black, $room, 'move', ['player' => $white, 'n' => 0, 'from' => 52, 'to' => 36]), 'tidak dijumpai pada peranti');
        $this->play($room, 'e2e4');
        // Langkah yang sama dihantar semula selepas talian terputus, dan langkah semasa giliran lawan, tidak dikira
        $this->assertSame(1, $this->act($white, $room, 'move', ['player' => $white, 'n' => 0, 'from' => 52, 'to' => 36])['board']['n']);
        $this->assertSame(1, $this->act($white, $room, 'move', ['player' => $white, 'n' => 1, 'from' => 51, 'to' => 35])['board']['n']);
        $this->assertArrayNotHasKey('question', $this->act($black, $room, 'next', ['player' => $black]));
        $this->asChild($black)->postJson("/anak/bersama/$room", ['action' => 'move', 'player' => $black, 'n' => 1, 'from' => 12, 'to' => 64])->assertStatus(422);
        $this->postJson("/anak/bersama/$room", ['action' => 'move', 'player' => $black, 'n' => 1, 'from' => 12, 'to' => 28])->assertOk()->assertJsonPath('board.n', 2);
    }

    public function test_board_clock_runs_only_on_own_turn_and_ends_the_game(): void
    {
        $room = $this->started('catur', 'm3');
        ['w' => $white, 'b' => $black] = $this->board($room)['sides'];
        $r = $this->play($room, 'e2e4', 20);
        $this->assertSame(['w' => 160000, 'b' => 180000], $r['board']['clock']);
        $this->travel(170)->seconds();
        $this->assertSame(['playing', 10000], [$this->act($white, $room, 'poll')['status'], $this->act($white, $room, 'poll')['board']['clock']['b']]);
        $this->travel(11)->seconds();
        $r = $this->act($white, $room, 'poll');
        $this->assertSame(['done', ['by' => 'time', 'win' => 'w'], 0], [$r['status'], $r['board']['over'], $r['board']['clock']['b']]);
        // Terlalu sedikit langkah: menang, tetapi tiada GP
        $this->assertSame([true, false], [$r['me'] !== [] && array_column($r['players'], 'winner', 'id')[$white], array_column($r['players'], 'winner', 'id')[$black]]);
        $this->assertSame([0, 0], [$this->gp($white)['gp'], $this->gp($black)['gp']]);
    }

    public function test_resign_draw_offer_and_minimum_effort(): void
    {
        $moves = 'a2a3 a7a6 b2b3 b7b6 c2c3 c7c6 d2d3 d7d6 e2e3 e7e6 f2f3 f7f6 g2g3 g7g6 h2h3 h7h6';
        $room = $this->started('catur', 'm5');
        $this->line($room, $moves);
        ['w' => $white, 'b' => $black] = $this->board($room)['sides'];
        $this->act($white, $room, 'draw', ['player' => $white]);
        $this->play($room, 'a3a4');
        $this->assertSame('w', $this->board($room)['offer']);
        $this->play($room, 'a6a5'); // lawan membuat langkah: tawaran gugur
        $this->assertNull($this->board($room)['offer']);
        $this->act($black, $room, 'draw', ['player' => $black]);
        $r = $this->act($white, $room, 'draw', ['player' => $white]);
        $this->assertSame(['by' => 'agreed', 'win' => null], $r['board']['over']);
        $this->assertSame([5, 5], [$this->gp($white)['gp'], $this->gp($black)['gp']]);

        // Mengaku kalah terlalu awal tidak memberi GP kepada sesiapa
        $room = $this->started('dam', 'm3');
        $r = $this->act($this->siti, $room, 'resign', ['player' => $this->siti]);
        $this->assertSame(['done', true], [$r['status'], array_column($r['players'], 'winner', 'id')[$this->ali]]);
        $this->assertSame([5, 5], [$this->gp($this->ali)['gp'], $this->gp($this->siti)['gp']]);
    }

    public function test_checkers_on_one_shared_device_until_the_end(): void
    {
        $room = Together::create($this->fid, $this->ali, 'dam', 'm10');
        Together::join($this->fid, $room, $this->siti, $this->ali);
        $omar = $this->child($this->fid, 'Omar', 11);
        $this->refused(fn () => Together::join($this->fid, $room, $omar), 'penuh');
        $this->assertNull(Together::invitation($this->fid, $omar));
        $this->asChild($omar)->post('/anak/bersama/senarai')->assertSee('Penuh')->assertDontSee('Sertai');
        $this->act($this->ali, $room, 'start');
        $this->travel(Together::COUNTDOWN)->seconds();
        mt_srand(7);
        for ($i = 0; $i < 400; $i++) {
            $b = $this->board($room);
            $moves = Checkers::moves($b);
            [$from, $to] = $moves[mt_rand(0, count($moves) - 1)];
            $this->travel(1)->seconds();
            $r = $this->act($this->ali, $room, 'move', ['player' => $b['sides'][$b['turn']], 'n' => $b['n'], 'from' => $from, 'to' => $to]);
            if ($r['status'] === 'done') {
                break;
            }
            $this->assertNotSame([], $r['board']['moves']); // peranti ini memegang kedua-dua pihak
        }
        $this->assertSame('done', $r['status']);
        $win = $r['board']['over']['win'];
        $this->assertSame($win ? [3, 8] : [5, 5], collect([$this->gp($this->ali)['gp'], $this->gp($this->siti)['gp']])->sort()->values()->all());
    }

    public function test_board_games_need_enough_time_left_today(): void
    {
        Games::saveSettings($this->fid, true, [$this->siti => 15]);
        $this->asChild($this->siti)->get('/anak/bersama')->assertOk()->assertSee('Masa hari ini tidak cukup');
        $this->post('/anak/bersama', ['game' => 'catur', 'minutes' => 10])->assertSessionHas('danger');
        $this->post('/anak/bersama', ['game' => 'catur', 'minutes' => 7])->assertSessionHasErrors('minutes');
        $this->post('/anak/bersama', ['game' => 'catur', 'minutes' => 5])->assertSessionMissing('danger');
        $room = (int) DB::table('party_rooms')->max('id');
        $this->get("/anak/bersama/$room")->assertOk()->assertSee('5 minit seorang')->assertSee('papan.js');
        $this->assertSame(600, Duel::length('m5'));
    }

    // ================== Taman Kata ==================

    /** Tetapkan huruf di tangan anak yang mendapat giliran, dan buang kebetulan (air dan rama-rama). */
    private function deal(int $room, string $rack): int
    {
        $b = $this->board($room);
        $who = $b['order'][$b['turn']];
        $b['racks'][$who] = mb_str_split($rack);
        [$b['drops'], $b['fly']] = [[], null];
        DB::table('party_rooms')->where('id', $room)->update(['board' => json_encode($b, JSON_UNESCAPED_UNICODE)]);
        return $who;
    }

    private function word(int $room, string $rack, array $cells, int $seconds = 2): array
    {
        $this->travel($seconds)->seconds();
        $this->act($this->ali, $room, 'poll');
        $this->act($this->siti, $room, 'poll');
        $who = $this->deal($room, $rack);
        return $this->act($who, $room, 'plant', ['player' => $who, 'n' => $this->board($room)['n'], 'cells' => array_map(fn ($c, $t) => [$c, $t], $cells, array_keys($cells))]);
    }

    public function test_word_garden_pays_the_winner_and_the_other_player(): void
    {
        $room = $this->started('kata', 'ms10');
        [$first, $second] = $this->board($room)['order'];
        $r = $this->word($room, 'bukuaaee', [59, 60, 61, 62]);
        $this->assertSame([$second, 1], [$r['board']['turn'], $r['board']['n']]);
        $this->assertSame('buku', implode('', array_slice($r['board']['grid'], 59, 4)));
        $this->assertStringContainsString('book', $r['board']['log'][0]['mean']);
        // Kata yang salah tidak menamatkan giliran
        $this->refused(fn () => $this->word($room, 'xqqqqqqq', [70, 81]), 'tiada dalam senarai kata');
        $this->assertSame(1, $this->board($room)['n']);
        $this->word($room, 'atuiooee', [70, 81, 92]);          // batu
        $this->word($room, 'ucingaae', [72, 83, 94, 105, 116]); // kucing
        $r = $this->word($room, 'baaaeeio', [93]);              // ubi, dengan satu huruf
        $this->assertSame([$first => 23, $second => 11], array_replace([$first => 0, $second => 0], array_column($r['players'], 'score', 'id')));
        $this->assertCount(8, $this->board($room)['racks'][$second]);
        // Kedua-dua telefon ditutup: giliran dilangkau dengan sendirinya sehingga permainan tamat
        $this->travel(11)->minutes();
        $r = $this->act($first, $room, 'poll');
        $this->assertSame(['done', true], [$r['status'], array_column($r['players'], 'winner', 'id')[$first]]);
        $this->assertSame([['xp' => 0, 'gp' => 8], ['xp' => 0, 'gp' => 3]], [$this->gp($first), $this->gp($second)]);
        $this->act($first, $room, 'poll');
        $this->assertSame(8, $this->gp($first)['gp']);
        $this->assertLessThan(60, (int) DB::table('game_days')->where('child_id', $second)->value('seconds'));
        $this->asParent()->get('/ibubapa/kedai/bersama')->assertSee('Taman Kata')->assertSee('2 kata, 23 mata');
    }

    public function test_word_garden_hides_letters_and_checks_turns(): void
    {
        $room = $this->started('kata', 'en10');
        [$first, $second] = $this->board($room)['order'];
        $rack = $this->board($room)['racks'][$first];
        $this->assertSame([$first => $rack], (array) $this->act($first, $room, 'poll')['board']['racks']);
        $this->assertSame([$second], array_keys((array) $this->act($second, $room, 'poll')['board']['racks'])); // huruf lawan tidak dihantar
        $this->assertSame(0, $this->act($second, $room, 'swap', ['player' => $second, 'n' => 0, 'tiles' => [0]])['board']['n']); // bukan gilirannya
        $this->refused(fn () => $this->act($second, $room, 'swap', ['player' => $first, 'n' => 0, 'tiles' => [0]]), 'tidak dijumpai pada peranti');
        $this->refused(fn () => $this->act($first, $room, 'plant', ['player' => $first, 'n' => 0, 'cells' => [[60, 0], [61, 0]]]), 'tidak sah');
        // Petunjuk: petak dan huruf sahaja, sekali setiap giliran, dan hanya kepada pemain itu
        $r = $this->act($first, $room, 'hint', ['player' => $first, 'n' => 0]);
        $this->assertSame(['cells', 'tiles', 'mean'], array_keys($r['board']['hint']));
        $this->assertSame(count($r['board']['hint']['cells']), count($r['board']['hint']['tiles']));
        $left = $this->board($room)['hints'][$first];
        $this->assertSame($first === $this->ali ? 3 : 0, $left); // adik mendapat lebih petunjuk
        $this->act($first, $room, 'hint', ['player' => $first, 'n' => 0]);
        $this->assertSame($left, $this->board($room)['hints'][$first]);
        $this->assertNull($this->act($second, $room, 'poll')['board']['hint']);
        // Tukar huruf menamatkan giliran, dan huruf lain kekal
        $this->act($first, $room, 'swap', ['player' => $first, 'n' => 0, 'tiles' => [0, 1]]);
        $this->assertSame(array_slice($rack, 2), array_slice($this->board($room)['racks'][$first], 0, 6));
        $this->act($first, $room, 'swap', ['player' => $first, 'n' => 0, 'tiles' => [0]]); // dihantar semula
        $this->assertSame([1, $second], [$this->board($room)['n'], $this->act($first, $room, 'poll')['board']['turn']]);
        // Giliran yang tamat masanya berpindah kepada pemain lain
        $this->travel(95)->seconds();
        $b = $this->act($first, $room, 'poll')['board'];
        $this->assertSame([2, $first, 'late'], [$b['n'], $b['turn'], end($b['log'])['kind']]);
    }

    public function test_word_garden_in_arabic_with_three_children_on_the_web(): void
    {
        $omar = $this->child($this->fid, 'Omar', 11);
        $this->asChild($this->ali)->get('/anak/bersama')->assertOk()->assertSee('Taman Kata')->assertSee('Pilih bahasa');
        $this->post('/anak/bersama', ['game' => 'kata', 'lang' => 'fr'])->assertSessionHasErrors('lang');
        $this->post('/anak/bersama', ['game' => 'kata', 'lang' => 'ar', 'long' => 15]);
        $room = (int) DB::table('party_rooms')->max('id');
        $this->get("/anak/bersama/$room")->assertOk()->assertSee('Arab, 15 minit')->assertSee('kata.js');
        Together::join($this->fid, $room, $this->siti);
        Together::join($this->fid, $room, $omar);
        $this->act($this->ali, $room, 'start');
        $this->travel(Together::COUNTDOWN)->seconds();
        $who = $this->deal($room, 'كتابمنسر');
        $url = "/anak/bersama/$room";
        $this->asChild($who)->postJson($url, ['action' => 'plant', 'player' => $who, 'n' => 0, 'cells' => [[60, 0], [999, 1]]])->assertStatus(422);
        $this->postJson($url, ['action' => 'plant', 'player' => $who, 'n' => 0, 'cells' => [[59, 0], [60, 1], [61, 2], [62, 3]]])->assertOk()
            ->assertJsonPath('board.log.0.spell', 'كتاب')->assertJsonPath('board.log.0.mean', 'كِتَاب: buku')->assertJsonPath('board.n', 1);
        // Semua berhenti bermain: permainan tamat awal tanpa GP
        $this->travel(10)->minutes();
        $r = $this->act($this->ali, $room, 'poll');
        $this->assertSame(['done', 'quiet'], [$r['status'], $r['board']['over']]);
        $this->assertSame(0, $this->gp($who)['gp']);
    }

    /** Letakkan buah di petak tertentu dan bina semula soalan khas mengikut petak itu. */
    private function place(int $room, array $pos, array $wait = []): void
    {
        $b = $this->board($room);
        $b['pos'] = $pos + $b['pos'];
        $b['jumps'] = SnakeQuiz::LAYOUTS[0];
        $b['wait'] = $wait + $b['wait'];
        DB::table('party_rooms')->where('id', $room)->update(['board' => json_encode($b)]);
    }

    private function nextRound(): void
    {
        $this->travel(SnakeQuiz::REVEAL)->milliseconds();
    }

    public function test_snake_boards_are_fair_and_never_chain(): void
    {
        foreach (SnakeQuiz::LAYOUTS as $jumps) {
            $ends = array_merge(...$jumps);
            $this->assertSame($ends, array_unique($ends)); // tangga tidak berakhir di kepala ular
            $this->assertGreaterThan(1, min($ends));
            $this->assertLessThan(SnakeQuiz::HOME, max($ends));
            $this->assertCount(5, array_filter($jumps, fn ($j) => $j[1] > $j[0]));
            foreach ($jumps as [$a, $b]) {
                $this->assertNotSame(intdiv($a - 1, 8), intdiv($b - 1, 8));
            }
        }
        // Langkah mengikut kepantasan; had masa adik lebih panjang, jadi 5 saat masih pantas baginya
        $this->assertSame([6, 6, 5, 4, 3, 3], array_map(fn ($s) => SnakeQuiz::steps($s * 1000, 20), [0, 5, 6, 11, 16, 22]));
        $this->assertSame(5, SnakeQuiz::steps(5000, 13));
    }

    public function test_snake_quiz_moves_everyone_together_by_their_answers(): void
    {
        $room = $this->started('damular', 'sifir');
        $this->place($room, [$this->ali => 1, $this->siti => 1]);
        $a = $this->reply($room, $this->ali, true);
        $this->assertSame([true, 6], [$a['result']['ok'], $a['result']['steps']]);
        // Buah belum bergerak sehingga Siti menjawab, dan Ali tidak boleh mengambil soalan lain
        $this->assertSame([0, 1, [$this->ali]], [$a['board']['n'], $a['board']['pos']->{$this->ali}, $a['board']['ready']]);
        $this->assertArrayNotHasKey('question', $this->act($this->ali, $room, 'next', ['player' => $this->ali]));
        $s = $this->reply($room, $this->siti, false);
        $this->assertSame([1, 7, 1], [$s['board']['n'], $s['board']['pos']->{$this->ali}, $s['board']['pos']->{$this->siti}]);
        $this->assertSame(['kind' => 'walk', 'from' => 1, 'to' => 7], $s['board']['moves']->{$this->ali});
        // Jawapan yang dihantar semula tidak menggerakkan buah dua kali
        $this->act($this->siti, $room, 'answer', ['player' => $this->siti, 'n' => 0, 'choice' => 0]);
        $this->assertSame(1, $this->board($room)['n']);
        // Soalan seterusnya hanya dibuka selepas buah bergerak, dan jawapan tidak didedahkan
        $this->assertArrayHasKey('wait', $this->act($this->ali, $room, 'next', ['player' => $this->ali]));
        $this->nextRound();
        $this->assertArrayNotHasKey('a', $this->act($this->ali, $room, 'next', ['player' => $this->ali])['question']);
    }

    public function test_snake_quiz_ladder_and_snake_questions(): void
    {
        $room = $this->started('damular', 'sifir');
        $this->place($room, [$this->ali => 5, $this->siti => 18], [$this->ali => 'up', $this->siti => 'down']);
        $this->reply($room, $this->ali, true);
        $r = $this->reply($room, $this->siti, false);
        $this->assertSame([30, 4], [$r['board']['pos']->{$this->ali}, $r['board']['pos']->{$this->siti}]);
        $this->assertSame(['climb', 'slide'], [$r['board']['moves']->{$this->ali}['kind'], $r['board']['moves']->{$this->siti}['kind']]);
        // Sebaliknya: salah di tangga kekal di situ, betul di kepala ular terlepas dan terus maju
        $this->nextRound();
        $this->place($room, [$this->ali => 5, $this->siti => 18], [$this->ali => 'up', $this->siti => 'down']);
        $this->reply($room, $this->ali, false);
        $r = $this->reply($room, $this->siti, true);
        $this->assertSame([5, 24], [$r['board']['pos']->{$this->ali}, $r['board']['pos']->{$this->siti}]);
        $this->assertNull($r['board']['wait']->{$this->ali});
        // Berhenti di kaki tangga: soalan seterusnya menyatakan petak tujuan
        $this->nextRound();
        $this->place($room, [$this->ali => 2]);
        $this->reply($room, $this->ali, true); // 2 + 6 = 8, kaki tangga ke 24
        $r = $this->reply($room, $this->siti, false);
        $this->assertSame('up', $r['board']['wait']->{$this->ali});
        $this->nextRound();
        $q = $this->act($this->ali, $room, 'next', ['player' => $this->ali])['question'];
        $this->assertSame(['up', 24], [$q['jump'], $q['to']]);
    }

    public function test_snake_quiz_pays_the_first_home_and_ties_in_the_same_round(): void
    {
        foreach ([[63, 40], [63, 62]] as $i => [$a, $s]) {
            $before = [$this->gp($this->ali)['gp'], $this->gp($this->siti)['gp']];
            $room = $this->started('damular', 'sifir');
            for ($n = 0; $n < 6; $n++) {
                if ($n === 5) {
                    $this->place($room, [$this->ali => $a, $this->siti => $s], [$this->ali => null, $this->siti => null]);
                }
                $this->reply($room, $this->ali, true);
                $r = $this->reply($room, $this->siti, true);
                $this->nextRound();
            }
            $this->assertSame(['done', 'home'], [$r['status'], $r['board']['over']]);
            $this->assertSame([true, $i === 1], array_column($r['players'], 'winner'));
            $this->assertSame([8, $i ? 8 : 3], [$this->gp($this->ali)['gp'] - $before[0], $this->gp($this->siti)['gp'] - $before[1]]);
            $this->assertSame(0, $this->gp($this->ali)['xp']);
        }
    }

    public function test_snake_quiz_does_not_wait_forever_for_a_sleeping_phone(): void
    {
        $room = $this->started('damular', 'sifir');
        $this->place($room, [$this->siti => 18], [$this->siti => 'down']);
        $this->assertSame(0, $this->reply($room, $this->ali, true)['board']['n']);
        $this->travel(20)->seconds();
        $this->assertSame(1, $this->act($this->ali, $room, 'poll')['board']['n']);
        for ($n = 2; $n <= 3; $n++) { // telefon yang sudah lama senyap tidak ditunggu lagi
            $this->nextRound();
            $r = $this->reply($room, $this->ali, true);
            $this->assertSame($n, $r['board']['n']);
        }
        // Siti terputus: tidak digelongsorkan ular, dan permainan tamat awal tanpa pemenang
        $this->assertSame([18, 'quiet', 'done'], [$r['board']['pos']->{$this->siti}, $r['board']['over'], $r['status']]);
        $this->assertSame([3, 0], [$this->gp($this->ali)['gp'], $this->gp($this->siti)['gp']]);
    }

    public function test_snake_quiz_stays_within_its_length_and_the_daily_limit(): void
    {
        $room = $this->started('damular', 'sifir');
        $began = now();
        do {
            foreach ([$this->ali, $this->siti] as $c) {
                $r = $this->reply($room, $c, false, 7);
            }
            $this->nextRound();
        } while ($r['status'] === 'playing');
        $this->assertSame('time', $r['board']['over']);
        $this->assertLessThanOrEqual(SnakeQuiz::LENGTH, $began->diffInSeconds(now()));
        $this->assertSame(0, $this->gp($this->ali)['gp']); // tiada jawapan betul, tiada GP
        // Had sehari yang tinggal cukup untuk kuiz tetapi tidak untuk dam ular
        $room = Games::forChild($this->fid, $this->ali)['room'];
        Games::addPlayed($this->ali, today_str(), $room - 300);
        $this->assertNull(Together::blocked($this->fid, $this->ali));
        $this->refused(fn () => Together::create($this->fid, $this->ali, 'damular', 'sifir'), 'Pilih permainan atau masa yang lebih pendek');
    }

    public function test_snake_quiz_on_the_web(): void
    {
        $this->asChild($this->ali)->get('/anak/bersama')->assertOk()->assertSee('Dam Ular Ilmu')->assertSee('tanpa dadu');
        $this->post('/anak/bersama', ['game' => 'damular', 'topic' => 'sifir']);
        $room = (int) DB::table('party_rooms')->max('id');
        $this->get("/anak/bersama/$room")->assertOk()->assertSee('tangga.js');
        Together::join($this->fid, $room, $this->siti);
        $this->postJson("/anak/bersama/$room", ['action' => 'start'])->assertOk()->assertJsonPath('board.n', 0);
        $this->asParent()->get('/ibubapa/kedai/bersama')->assertOk();
    }
}
