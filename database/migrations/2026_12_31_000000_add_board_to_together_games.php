<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Permainan papan (Dam dan Catur) dalam Main bersama. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('party_rooms', function (Blueprint $t) {
            $t->json('board')->nullable()->after('won'); // kedudukan papan, giliran dan jam setiap pemain (Duel)
        });
    }

    public function down(): void
    {
        DB::table('party_rooms')->whereIn('game', ['dam', 'catur'])->delete(); // versi lama tidak mengenali permainan ini
        Schema::table('party_rooms', fn (Blueprint $t) => $t->dropColumn('board'));
    }
};
