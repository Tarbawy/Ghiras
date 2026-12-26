<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tugasan bacaan al-Quran: petikan daripada mana-mana surah, dengan rakaman suara anak. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('child_profiles', function (Blueprint $t) {
            $t->unsignedSmallInteger('quran_limit')->default(50);            // had satu sesi, dalam peratus muka surat mushaf
        });

        Schema::create('quran_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->unsignedTinyInteger('surah');
            $t->unsignedSmallInteger('from_ayah');
            $t->unsignedSmallInteger('to_ayah');
            $t->date('read_on');                                             // anak melihatnya mulai tarikh ini
            $t->string('note')->nullable();                                  // pesanan ibu bapa
            $t->enum('record_mode', ['required', 'optional', 'off'])->default('required');
            $t->unsignedSmallInteger('points')->default(10);                 // XP dan GP apabila disahkan
            // assigned 📖 submitted ⏳ returned ↩️ done ✅
            $t->enum('status', ['assigned', 'submitted', 'returned', 'done'])->default('assigned');
            $t->string('audio_path')->nullable();                            // cakera local (storage/app/private/rakaman)
            $t->string('audio_mime', 32)->nullable();
            $t->unsignedSmallInteger('audio_secs')->nullable();
            $t->boolean('keep_audio')->default(false);                       // benar = tidak dipadam secara automatik
            $t->timestamp('submitted_at')->nullable();
            $t->string('parent_comment', 500)->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['family_id', 'status']);
            $t->index(['child_id', 'read_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quran_tasks');
        Schema::table('child_profiles', fn (Blueprint $t) => $t->dropColumn('quran_limit'));
    }
};
