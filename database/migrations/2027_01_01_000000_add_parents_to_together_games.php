<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Ibu bapa dalam Main bersama: menyertai permainan, mencubanya dengan robot, dan menganugerahkan masa bermain. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('party_players', function (Blueprint $t) {
            $t->enum('kind', ['child', 'parent', 'bot'])->default('child')->after('child_id'); // child_id ialah id pengguna bagi semua jenis
        });
        Schema::table('party_rooms', function (Blueprint $t) {
            $t->boolean('is_trial')->default(false)->after('topic');            // cubaan ibu bapa dengan robot
            $t->unsignedTinyInteger('trial_age')->nullable()->after('is_trial'); // soalan mengikut umur ini
        });
        Schema::create('play_gifts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('given_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('reason', 120);
            $t->unsignedSmallInteger('minutes');
            $t->unsignedInteger('left_sec');
            $t->dateTime('cancelled_at')->nullable();
            $t->timestamps();
            $t->index(['child_id', 'left_sec']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('play_gifts');
        // Versi lama menganggap semua pemain ialah anak
        DB::table('party_rooms')->whereIn('id', DB::table('party_players')->where('kind', '!=', 'child')->pluck('room_id'))->delete();
        Schema::table('party_rooms', fn (Blueprint $t) => $t->dropColumn(['is_trial', 'trial_age']));
        Schema::table('party_players', fn (Blueprint $t) => $t->dropColumn('kind'));
        DB::table('users')->where('username', '*robot*')->delete();
    }
};
