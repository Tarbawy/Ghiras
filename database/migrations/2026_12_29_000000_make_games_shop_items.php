<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Permainan menjadi item biasa dalam Kedai GP, dan had sehari dikira dalam minit bagi setiap anak. */
return new class extends Migration
{
    private const GAMES = ['ular' => ['🐍', 'Ular'], 'kad' => ['🧠', 'Padanan kad'], '2048' => ['🔢', '2048'], 'sudoku' => ['🧩', 'Sudoku']];

    public function up(): void
    {
        Schema::table('shop_items', function (Blueprint $t) {
            $t->string('game', 16)->nullable()->after('icon');               // kod Games::LIST; null = barang atau perkhidmatan
            $t->unsignedSmallInteger('minutes')->nullable()->after('game');
            $t->char('opens_at', 5)->nullable()->after('minutes');           // waktu dibenarkan, JJ:MM
            $t->char('closes_at', 5)->nullable()->after('opens_at');
        });
        Schema::table('game_sessions', function (Blueprint $t) {
            $t->foreignId('item_id')->nullable()->after('child_id')->constrained('shop_items')->nullOnDelete();
            $t->json('games')->nullable()->after('item_id');                 // permainan yang boleh dimainkan dengan masa ini
            $t->char('opens_at', 5)->default('08:00')->after('left_sec');
            $t->char('closes_at', 5)->default('21:00')->after('opens_at');
        });
        Schema::table('game_rules', fn (Blueprint $t) => $t->unsignedSmallInteger('daily_minutes')->default(30)->after('child_id')); // 0 = tiada permainan
        // Masa yang benar-benar dimainkan setiap hari, untuk had sehari
        Schema::create('game_days', function (Blueprint $t) {
            $t->id();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->date('day');
            $t->unsignedInteger('seconds')->default(0);
            $t->timestamps();
            $t->unique(['child_id', 'day']);
        });

        $this->carryOver();

        Schema::table('game_rules', fn (Blueprint $t) => $t->dropColumn(['games', 'price', 'per_day']));
        Schema::table('game_sessions', fn (Blueprint $t) => $t->dropColumn('counted_on'));
    }

    /** Tetapan lama menjadi item kedai; masa yang telah ditebus kekal boleh digunakan. */
    private function carryOver(): void
    {
        $codes = array_map('strval', array_keys(self::GAMES));
        $picked = [];
        foreach (DB::table('game_rules')->orderBy('id')->get()->groupBy('family_id') as $fid => $rules) {
            $set = DB::table('settings')->where('family_id', $fid)->pluck('svalue', 'skey');
            [$minutes, $from, $until] = [(int) ($set['games_minutes'] ?? 10), $set['games_from'] ?? '08:00', $set['games_until'] ?? '21:00'];
            $items = [];
            foreach ($rules as $r) {
                $games = array_values(array_intersect($codes, array_map('strval', json_decode($r->games, true))));
                $picked[$r->child_id] = $games;
                DB::table('game_rules')->where('id', $r->id)->update(['daily_minutes' => $games ? $minutes * $r->per_day : 0]);
                foreach ($games as $g) {
                    $items["$g:$r->price"][] = $r->child_id; // anak dengan permainan dan harga yang sama berkongsi satu item
                }
            }
            foreach ($items as $key => $children) {
                [$g, $price] = explode(':', $key);
                $now = ['created_at' => now(), 'updated_at' => now()];
                $id = DB::table('shop_items')->insertGetId(['family_id' => $fid, 'icon' => self::GAMES[$g][0], 'name' => self::GAMES[$g][1], 'game' => $g,
                    'minutes' => $minutes, 'opens_at' => $from, 'closes_at' => $until, 'price' => $price, 'for_all' => 0] + $now);
                DB::table('shop_item_children')->insert(array_map(fn ($c) => ['item_id' => $id, 'child_id' => $c] + $now, $children));
            }
            DB::table('game_sessions')->where('family_id', $fid)->update(['opens_at' => $from, 'closes_at' => $until]);
        }
        foreach (DB::table('game_sessions')->get() as $s) {
            DB::table('game_sessions')->where('id', $s->id)->update(['games' => json_encode(($picked[$s->child_id] ?? []) ?: $codes)]);
            if ($s->counted_on === now()->toDateString() && !$s->refunded_at && ($sec = $s->minutes * 60 - $s->left_sec) > 0) {
                DB::table('game_days')->updateOrInsert(['child_id' => $s->child_id, 'day' => $s->counted_on],
                    ['seconds' => $sec + (int) DB::table('game_days')->where('child_id', $s->child_id)->where('day', $s->counted_on)->value('seconds')]);
            }
        }
    }

    /** Struktur sahaja: permainan setiap anak perlu dipilih semula selepas berundur. */
    public function down(): void
    {
        DB::table('shop_items')->whereNotNull('game')->delete();
        Schema::table('game_sessions', function (Blueprint $t) {
            $t->date('counted_on')->default('2000-01-01');
            $t->dropConstrainedForeignId('item_id');
            $t->dropColumn(['games', 'opens_at', 'closes_at']);
        });
        Schema::table('game_rules', function (Blueprint $t) {
            $t->json('games')->default('[]');
            $t->unsignedInteger('price')->default(10);
            $t->unsignedTinyInteger('per_day')->default(1);
            $t->dropColumn('daily_minutes');
        });
        Schema::table('shop_items', fn (Blueprint $t) => $t->dropColumn(['game', 'minutes', 'opens_at', 'closes_at']));
        Schema::dropIfExists('game_days');
    }
};
