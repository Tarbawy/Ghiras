<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Hadith Nabawi: koleksi yang diluluskan keluarga, dan latihan berperingkat (baca, faham, hafal, ulang). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hadiths', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->string('code', 40)->nullable();                              // set permulaan sahaja (kunci dalam starter.php)
            $t->string('title', 120);
            $t->string('icon', 32)->nullable();
            $t->text('matn');
            $t->string('narrator', 120)->nullable();
            $t->string('source', 120)->nullable();                           // cth. Sahih al-Bukhari
            $t->string('number', 40)->nullable();
            $t->string('grade', 60)->nullable();                             // cth. Sahih
            $t->string('source_url')->nullable();
            $t->boolean('is_excerpt')->default(false);                       // petikan daripada hadith yang lebih panjang
            $t->text('translation')->nullable();
            $t->text('lesson')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();                        // null = draf: anak tidak boleh melihatnya
            $t->timestamp('archived_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['family_id', 'code']);
        });

        // Satu baris bagi setiap anak dan hadith
        Schema::create('hadith_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('hadith_id')->constrained('hadiths')->cascadeOnDelete();
            $t->string('note')->nullable();                                  // pesanan ibu bapa
            $t->enum('record_mode', ['required', 'optional', 'off'])->default('required');
            $t->unsignedSmallInteger('revise_points')->default(5);
            $t->timestamp('stopped_at')->nullable();                         // dihentikan oleh ibu bapa; boleh disambung
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['child_id', 'hadith_id']);
        });

        // Peringkat 1-3 dicipta bersama tugasan; setiap ulangan (4, 5, …) dicipta apabila peringkat sebelumnya disahkan
        Schema::create('hadith_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('task_id')->constrained('hadith_tasks')->cascadeOnDelete();
            $t->unsignedSmallInteger('seq');
            $t->enum('stage', ['read', 'understand', 'memorise', 'revise']);
            $t->date('due_on');                                              // anak melihatnya mulai tarikh ini
            $t->unsignedSmallInteger('points');                              // XP dan GP apabila disahkan
            $t->enum('status', ['assigned', 'submitted', 'returned', 'done'])->default('assigned');
            $t->string('answer', 500)->nullable();                           // peringkat faham: cara anak mengamalkannya
            $t->string('audio_path')->nullable();                            // cakera local (storage/app/private/rakaman)
            $t->string('audio_mime', 32)->nullable();
            $t->unsignedSmallInteger('audio_secs')->nullable();
            $t->boolean('keep_audio')->default(false);
            $t->timestamp('submitted_at')->nullable();
            $t->string('parent_comment', 500)->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
            $t->unique(['task_id', 'seq']);
            $t->index(['family_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hadith_steps');
        Schema::dropIfExists('hadith_tasks');
        Schema::dropIfExists('hadiths');
    }
};
