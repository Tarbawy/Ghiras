<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Duel;
use App\Services\FamilyService;
use App\Services\Games;
use App\Services\PlayGifts;
use App\Services\Progress;
use App\Services\Settings;
use App\Services\Together;
use App\Support\Sql;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** Ibu bapa dalam Main bersama: menyertai, mencuba dengan robot, membuka permainan dan menganugerahkan masa. */
class ParentsPlayTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private int $fid;
    private int $pid;
    private int $ali;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flush();
        $this->travelTo(now()->setTime(16, 0));
        ['family_id' => $this->fid, 'user_id' => $this->pid] = FamilyService::create('Keluarga Ujian', 'Encik Karim', 'ayah@contoh.my', 'rahsia123', 'ayah');
        $this->ali = $this->child($this->fid, 'Ali', 8); // anak tunggal
    }

    private function child(int $fid, string $name, int $age): int
    {
        $id = Sql::insert('users', ['name' => $name, 'username' => strtolower($name), 'pin_hash' => Hash::make('1234')]);
        Sql::insert('family_members', ['family_id' => $fid, 'user_id' => $id, 'role' => 'child', 'relation' => 'anak']);
        Sql::insert('child_profiles', ['user_id' => $id, 'family_id' => $fid, 'birth_date' => date('Y-m-d', strtotime("-$age years -1 month"))]);
        return $id;
    }

    private function asChild(?int $id = null): static
    {
        return $this->actingAs(User::find($id ?? $this->ali))->withSession(['fid' => $this->fid, 'role' => 'child']);
    }

    private function asParent(?int $id = null, ?int $fid = null): static
    {
        return $this->actingAs(User::find($id ?? $this->pid))->withSession(['fid' => $fid ?? $this->fid, 'role' => 'parent']);
    }

    private function act(int $user, int $room, string $action, array $d = []): array
    {
        return Together::act($this->fid, $user, $room, ['action' => $action] + $d);
    }

    private function reply(int $room, int $user, bool $right, int $seconds = 2, ?int $by = null): array
    {
        $by ??= $user;
        $q = $this->act($by, $room, 'next', ['player' => $user])['question'];
        $this->travel($seconds)->seconds();
        $a = json_decode(DB::table('party_players')->where('room_id', $room)->where('child_id', $user)->value('question'), true)['a'];
        return $this->act($by, $room, 'answer', ['player' => $user, 'n' => $q['n'], 'choice' => $right ? $a : ($a + 1) % 4]);
    }

    /** Ali mengajak, ayah menyertai, dan kiraan undur tamat. */
    private function started(string $game = 'kuiz', string $topic = 'sifir'): int
    {
        $room = Together::create($this->fid, $this->ali, $game, $topic);
        Together::join($this->fid, $room, $this->pid);
        $this->act($this->ali, $room, 'start');
        $this->travel(Together::COUNTDOWN)->seconds();
        return $room;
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

    private function played(int $user): int
    {
        return (int) DB::table('game_days')->where('child_id', $user)->sum('seconds');
    }

    public function test_only_child_plays_with_a_parent_who_answers_the_call(): void
    {
        $this->asChild()->get('/anak')->assertSee('Main bersama');
        $this->post('/anak/bersama', ['game' => 'kuiz', 'topic' => 'sifir']);
        $room = (int) DB::table('party_rooms')->value('id');
        $this->get("/anak/bersama/$room")->assertOk()->assertSee('data-call', false);
        $this->postJson("/anak/bersama/$room/panggil")->assertOk()->assertJson(['sent' => false]); // tiada telefon ibu bapa yang berdaftar

        $this->asParent()->get('/ibubapa')->assertSee('Ali mengajak bermain bersama');
        $this->get('/ibubapa/bersama')->assertOk()->assertSee('Ali mengajak anda bermain');
        $this->post('/ibubapa/bersama/senarai')->assertOk()->assertSee('Sertai');
        $this->post("/ibubapa/bersama/$room/sertai")->assertRedirect("/ibubapa/bersama/$room");
        $this->get("/ibubapa/bersama/$room")->assertOk()->assertDontSee('data-call', false);
        $this->asChild()->postJson("/anak/bersama/$room", ['action' => 'start'])->assertOk()->assertJsonPath('players.1.name', 'Ayah');
        $this->travel(Together::COUNTDOWN)->seconds();

        for ($i = 0; $i < 10; $i++) {
            $this->reply($room, $this->ali, true);
            $r = $this->reply($room, $this->pid, $i < 5);
        }
        $this->assertSame(['done', true], [$r['status'], $r['players'][0]['winner']]);
        $this->assertSame(['xp' => 0, 'gp' => 8], Progress::totals($this->ali));
        // Ibu bapa: tiada GP, tiada had masa
        $this->assertArrayNotHasKey('gp', $r['players'][1]);
        $this->assertSame(0, DB::table('point_transactions')->where('child_id', $this->pid)->count());
        $this->assertSame(0, $this->played($this->pid));
        $this->assertGreaterThan(30, $this->played($this->ali));
        $this->asParent()->get('/ibubapa/kedai/bersama')->assertSee('Ayah')->assertSee('+8 GP');
    }

    public function test_parent_gets_adult_questions_and_no_prize_even_when_winning(): void
    {
        $room = $this->started();
        $this->assertSame(13, $this->act($this->pid, $room, 'next', ['player' => $this->pid])['question']['limit']);
        $this->assertSame(20, $this->act($this->ali, $room, 'next', ['player' => $this->ali])['question']['limit']);
        for ($i = 0; $i < 10; $i++) {
            $this->reply($room, $this->pid, true, 1);
            $r = $this->reply($room, $this->ali, $i < 5, 1);
        }
        $this->assertSame([false, true], array_column($r['players'], 'winner'));
        $this->assertSame(3, Progress::totals($this->ali)['gp']);
        $this->assertSame(1, DB::table('point_transactions')->where('source', 'game')->count());
    }

    public function test_parent_invites_and_child_joins_on_the_parents_phone(): void
    {
        $this->asParent()->post('/ibubapa/bersama', ['game' => 'dam', 'minutes' => 3])->assertSessionMissing('danger');
        $room = (int) DB::table('party_rooms')->value('id');
        $this->asChild()->get('/anak')->assertSee('Ayah mengajak kamu bermain!');
        $this->asParent()->get("/ibubapa/bersama/$room")->assertSee('dengan anak');
        $this->postJson("/ibubapa/bersama/$room/kongsi", ['child' => $this->ali, 'pin' => '0000'])->assertStatus(422);
        $this->postJson("/ibubapa/bersama/$room/kongsi", ['child' => $this->ali, 'pin' => '1234'])->assertOk()->assertJsonCount(2, 'me');
        $this->postJson("/ibubapa/bersama/$room", ['action' => 'start'])->assertOk()->assertJsonPath('status', 'playing');
        // Mod lihat dan keluarga lain
        $o = FamilyService::create('Keluarga Lain', 'Ibu', 'ibu@contoh.my', 'rahsia123', 'ibu');
        $this->asParent($o['user_id'], $o['family_id'])->get("/ibubapa/bersama/$room")->assertRedirect('/ibubapa/bersama');
        $this->postJson("/ibubapa/bersama/$room", ['action' => 'poll'])->assertStatus(422);
        $this->asChild()->get('/ibubapa/bersama')->assertRedirect();
    }

    public function test_the_childs_own_limits_still_apply_with_a_parent(): void
    {
        Games::saveSettings($this->fid, true, [$this->ali => 0]);
        $this->assertFalse(Together::available($this->fid, $this->ali));
        $room = Together::create($this->fid, $this->pid, 'kuiz', 'sifir');
        $this->refused(fn () => Together::join($this->fid, $room, $this->ali), 'ditutup');
        $this->travelTo(now()->setTime(22, 0));
        $this->refused(fn () => Together::create($this->fid, $this->pid, 'kuiz', 'sifir'), 'bukan waktu');
    }

    public static function games(): array
    {
        return [['masjid', 'campur'], ['kuiz', 'campur'], ['damular', 'campur'], ['kata', 'ms10'], ['kata', 'ar10'], ['dam', 'm3'], ['catur', 'm3']];
    }

    #[DataProvider('games')]
    public function test_parent_tries_every_game_against_the_robot(string $game, string $topic): void
    {
        // Cubaan dibenarkan walaupun permainan ditutup dan di luar waktu
        Together::saveGames($this->fid, []);
        $this->travelTo(now()->setTime(23, 0));
        $room = Together::trial($this->fid, $this->pid, $game, $topic, 8);
        $this->assertNull(Together::current($this->fid, $this->pid));
        $this->assertSame([], Together::open($this->fid));
        $moved = false;
        for ($i = 0; $i < 700; $i++) {
            $this->travel(2)->seconds();
            $r = $this->act($this->pid, $room, 'poll');
            if ($r['status'] === 'done') {
                break;
            }
            $bot = array_values(array_filter($r['players'], fn ($p) => $p['name'] === 'Robot'))[0];
            $b = $r['board'] ?? null;
            if (Duel::is($game)) {
                $moved = $moved || $b['n'] > 1;
                if ($b['moves']) {
                    $this->act($this->pid, $room, 'move', ['player' => $this->pid, 'n' => $b['n'], 'from' => $b['moves'][0][0], 'to' => $b['moves'][0][1]]);
                }
            } elseif ($game === 'kata') {
                $moved = $moved || $bot['score'] > 0;
                if ($b['turn'] === $this->pid) {
                    $this->act($this->pid, $room, 'swap', ['player' => $this->pid, 'n' => $b['n'], 'tiles' => []]);
                }
            } else {
                $moved = $moved || ($game === 'masjid' ? $r['bricks'] : $bot['score']) > 0;
                if (isset($this->act($this->pid, $room, 'next', ['player' => $this->pid])['question'])) {
                    $this->reply($room, $this->pid, true, 1);
                }
            }
        }
        $this->assertSame('done', $r['status']);
        $this->assertTrue($moved, 'Robot tidak bermain');
        $this->assertArrayNotHasKey('gp', $r['players'][0]);
        $this->assertSame([0, 0, []], [DB::table('point_transactions')->count(), DB::table('game_days')->count(), Together::history($this->fid)]);
    }

    public function test_trial_page_uses_the_chosen_age_and_keeps_one_room(): void
    {
        $this->asParent()->get('/ibubapa/bersama')->assertOk()->assertSee('Cara bermain Bina Masjid')->assertSee('Cuba dengan robot')->assertSee('8 tahun (Ali)');
        $this->post('/ibubapa/bersama/cuba', ['game' => 'kuiz', 'topic' => 'sifir', 'age' => 8]);
        $room = (int) DB::table('party_rooms')->max('id');
        $this->get("/ibubapa/bersama/$room")->assertOk()->assertSee('Cubaan dengan robot');
        $this->travel(5)->seconds();
        $this->postJson("/ibubapa/bersama/$room", ['action' => 'next', 'player' => $this->pid])->assertJsonPath('question.limit', 20);
        $this->asChild()->post('/anak/bersama/senarai')->assertDontSee('mengajak');
        $this->post("/anak/bersama/$room/sertai")->assertSessionHas('danger');
        $this->asParent()->post('/ibubapa/bersama/cuba', ['game' => 'catur', 'minutes' => 3, 'age' => '']);
        $this->assertSame(1, DB::table('party_rooms')->count());
        $this->assertSame(1, DB::table('users')->where('username', '*robot*')->count());
        $this->assertSame(['Ali'], array_column(FamilyService::children($this->fid), 'name'));
    }

    public function test_parent_opens_games_one_by_one(): void
    {
        $this->asParent()->post('/ibubapa/bersama/buka', ['open' => ['kuiz', 'catur']])->assertSessionHas('success');
        $this->asChild()->get('/anak/bersama')->assertSee('Kuiz Pantas')->assertDontSee('Taman Kata');
        $this->post('/anak/bersama', ['game' => 'kata', 'lang' => 'ms', 'long' => 10])->assertSessionHas('danger', 'Taman Kata belum dibuka untuk anak-anak.');
        $this->asParent()->post('/ibubapa/bersama/buka', [])->assertSessionHas('success');
        $this->asChild()->get('/anak')->assertDontSee('Main bersama');
        $this->get('/anak/bersama')->assertRedirect('/anak');
    }

    public function test_gifted_time_is_used_after_the_daily_limit_and_is_kept(): void
    {
        Games::saveSettings($this->fid, true, [$this->ali => 5]);
        Games::addPlayed($this->ali, today_str(), 280); // tinggal 20 saat hari ini
        $this->assertSame('daily', Together::blocked($this->fid, $this->ali));
        $this->asParent()->post('/ibubapa/bersama/masa', ['children' => [$this->ali], 'minutes' => 15, 'reason' => 'Mengemas bilik'])->assertSessionHas('success');
        $this->get('/ibubapa/bersama/masa')->assertOk()->assertSee('Mengemas bilik')->assertSee('Baki 15 minit');
        $this->asChild()->get('/anak')->assertSee('15 minit masa main bersama')->assertSee('Mengemas bilik');
        $this->get('/anak/bersama')->assertOk()->assertSee('masa bermain hadiah');
        // Masa anugerah tidak membuka permainan dalam kedai
        $this->assertSame(20, Games::forChild($this->fid, $this->ali)['room']);

        $room = $this->started();
        for ($i = 0; $i < 10; $i++) {
            $this->reply($room, $this->ali, true, 5);
            $this->reply($room, $this->pid, true, 1);
        }
        $this->assertSame(300, $this->played($this->ali)); // had harian tidak dilebihi
        $sec = (int) DB::table('party_players')->where('room_id', $room)->where('child_id', $this->ali)->value('done_ms') - (int) DB::table('party_rooms')->where('id', $room)->value('starts_ms');
        $this->assertSame(900 - (intdiv($sec, 1000) - 20), PlayGifts::left($this->ali));
        $this->asChild()->get('/anak')->assertDontSee('Mengemas bilik');
        $this->assertSame(3, Progress::totals($this->ali)['gp']);

        // Esok: had harian digunakan dahulu dan anugerah masih ada
        $left = PlayGifts::left($this->ali);
        $this->travel(1)->days();
        $this->assertSame(300 + $left, Together::room($this->fid, $this->ali));
    }

    public function test_gifted_time_opens_play_for_a_child_without_a_limit_but_not_outside_hours(): void
    {
        Games::saveSettings($this->fid, true, [$this->ali => 0]);
        PlayGifts::give($this->fid, $this->pid, [$this->ali], 5, 'Membantu ibu');
        $this->assertNull(Together::blocked($this->fid, $this->ali));
        $this->travelTo(now()->setTime(22, 0));
        $this->assertSame('hours', Together::blocked($this->fid, $this->ali));
        $this->travelTo(now()->setTime(16, 0));
        Games::saveSettings($this->fid, false, []);
        $this->assertSame('off', Together::blocked($this->fid, $this->ali));
    }

    public function test_gift_form_checks_and_cancel(): void
    {
        $o = FamilyService::create('Keluarga Lain', 'Ibu', 'ibu@contoh.my', 'rahsia123', 'ibu');
        $umar = $this->child($o['family_id'], 'Umar', 9);
        $form = ['minutes' => 15, 'reason' => 'Rajin'];
        $this->asParent()->post('/ibubapa/bersama/masa', $form)->assertSessionHasErrors('children');
        $this->post('/ibubapa/bersama/masa', ['children' => [$this->ali], 'reason' => ''] + $form)->assertSessionHasErrors('reason');
        $this->post('/ibubapa/bersama/masa', ['children' => [$this->ali], 'minutes' => 500] + $form)->assertSessionHasErrors('minutes');
        $this->post('/ibubapa/bersama/masa', ['children' => [$this->ali, $umar]] + $form)->assertSessionHas('danger');
        $this->assertSame(0, DB::table('play_gifts')->count());
        $this->post('/ibubapa/bersama/masa', ['children' => [$this->ali]] + $form);
        $id = (int) DB::table('play_gifts')->value('id');
        $this->asParent($o['user_id'], $o['family_id'])->post("/ibubapa/bersama/masa/$id/batal")->assertSessionHas('danger');
        $this->asParent()->post("/ibubapa/bersama/masa/$id/batal")->assertSessionHas('success');
        $this->assertSame(0, PlayGifts::left($this->ali));
        $this->post("/ibubapa/bersama/masa/$id/batal")->assertSessionHas('danger');
    }
}
