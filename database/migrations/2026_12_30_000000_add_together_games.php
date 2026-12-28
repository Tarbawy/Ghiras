<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Permainan bersama adik-beradik: Kuiz Pantas (perlawanan) dan Bina Masjid (misi bersama). */
return new class extends Migration
{
    private const SOURCES = "'activity','bonus','spontaneous','deduction','restore','redeem','adjust'";

    public function up(): void
    {
        DB::statement('ALTER TABLE point_transactions MODIFY source ENUM(' . self::SOURCES . ",'game') NOT NULL");

        Schema::create('party_rooms', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('host_id')->constrained('users')->cascadeOnDelete();
            $t->string('game', 16);                                  // Together::GAMES
            $t->string('topic', 16);                                 // QuizBank::TOPICS
            $t->enum('status', ['waiting', 'playing', 'done', 'cancelled'])->default('waiting');
            $t->unsignedBigInteger('starts_ms')->nullable();         // masa dalam milisaat: kiraan markah perlu lebih halus daripada saat
            $t->unsignedBigInteger('ends_ms')->nullable();
            $t->boolean('won')->nullable();                          // Bina Masjid: siap sebelum masa tamat
            $t->timestamps();
            $t->index(['family_id', 'status']);
        });

        Schema::create('party_players', function (Blueprint $t) {
            $t->id();
            $t->foreignId('room_id')->constrained('party_rooms')->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('via_id')->nullable()->constrained('users')->cascadeOnDelete(); // berkongsi peranti adik-beradik ini
            $t->unsignedBigInteger('seen_ms');
            $t->unsignedSmallInteger('answered')->default(0);
            $t->unsignedSmallInteger('correct')->default(0);         // Bina Masjid: bilangan bata
            $t->unsignedSmallInteger('score')->default(0);
            $t->json('question')->nullable();                        // soalan semasa atau terakhir, termasuk jawapannya
            $t->json('used')->nullable();
            $t->unsignedBigInteger('ready_ms')->default(0);          // soalan seterusnya tidak diberi sebelum masa ini
            $t->unsignedBigInteger('done_ms')->nullable();
            $t->boolean('is_winner')->default(false);
            $t->unsignedSmallInteger('gp')->default(0);
            $t->timestamps();
            $t->unique(['room_id', 'child_id']);
            $t->index(['child_id', 'room_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('party_players');
        Schema::dropIfExists('party_rooms');
        DB::table('point_transactions')->where('source', 'game')->update(['source' => 'bonus']); // mata anak kekal
        DB::statement('ALTER TABLE point_transactions MODIFY source ENUM(' . self::SOURCES . ') NOT NULL');
    }
};
