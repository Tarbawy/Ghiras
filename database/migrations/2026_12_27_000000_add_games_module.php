<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Permainan dalam kedai ganjaran: anak menebus GP dengan masa bermain, dalam had yang ditetapkan ibu bapa. */
return new class extends Migration
{
    public function up(): void
    {
        // Tiada baris atau tiada permainan dipilih = permainan ditutup bagi anak itu
        Schema::create('game_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('child_id')->unique()->constrained('users')->cascadeOnDelete();
            $t->json('games');                             // kod daripada Games::LIST
            $t->unsignedInteger('price');                  // GP bagi satu sesi
            $t->unsignedTinyInteger('per_day')->default(1); // sesi sehari
            $t->timestamps();
        });

        // Harga dan tempoh disalin semasa menebus: perubahan tetapan selepas itu tidak mengubah masa yang telah dibeli.
        Schema::create('game_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->unsignedInteger('price');
            $t->unsignedSmallInteger('minutes');
            $t->unsignedSmallInteger('left_sec');
            $t->dateTime('ticked_at')->nullable();         // kali terakhir masa ditolak; null = dijeda
            $t->date('counted_on');                        // hari sesi ini dikira dalam had sehari
            $t->dateTime('refunded_at')->nullable();
            $t->timestamps();
            $t->index(['child_id', 'left_sec']);
            $t->index(['family_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_sessions');
        Schema::dropIfExists('game_rules');
    }
};
