<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Misi khas: cabaran bertempoh untuk seorang anak atau seluruh keluarga. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('missions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->enum('scope', ['individual', 'group']);        // group = dijayakan bersama
            $t->string('title', 120);
            $t->string('icon', 16)->default('🎯');
            $t->string('note')->nullable();                    // pesanan kepada anak
            $t->date('starts_on');
            $t->date('ends_on');
            $t->unsignedSmallInteger('bonus')->default(50);    // XP dan GP setiap anak apabila misi disahkan
            $t->boolean('is_ramadan')->default(false);         // dikira untuk lencana Wira Ramadan
            $t->date('stopped_on')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['family_id', 'ends_on']);
        });

        // activity_id diisi = kemajuan dikira daripada rekod amalan; NULL = tugasan khas, ditanda dalam mission_ticks
        Schema::create('mission_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('mission_id')->constrained()->cascadeOnDelete();
            $t->foreignId('activity_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 120);
            $t->string('icon', 16)->default('🎯');
            $t->enum('measure', ['daily', 'days', 'streak', 'total', 'once']);
            $t->unsignedInteger('target')->nullable();         // bilangan hari (days, streak) atau jumlah unit (total)
            $t->string('unit', 30)->nullable();                // measure = total
            $t->unsignedTinyInteger('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('mission_children', function (Blueprint $t) {
            $t->id();
            $t->foreignId('mission_id')->constrained()->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['mission_id', 'child_id']);
        });

        // Tanda harian bagi tugasan khas sahaja
        Schema::create('mission_ticks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('task_id')->constrained('mission_tasks')->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->date('tick_date');
            $t->enum('status', ['done', 'excused']);
            $t->unsignedInteger('quantity')->default(1);
            $t->foreignId('logged_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['task_id', 'child_id', 'tick_date']);
        });

        // Misi yang telah disahkan oleh ibu bapa: satu baris setiap anak
        Schema::create('mission_awards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('mission_id')->constrained()->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->date('completed_on');                          // hari misi dicukupkan, bukan hari disahkan
            $t->unsignedSmallInteger('bonus');
            $t->string('message')->nullable();                 // kata-kata penghargaan
            $t->foreignId('given_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['mission_id', 'child_id']);
        });
    }

    public function down(): void
    {
        foreach (['mission_awards', 'mission_ticks', 'mission_children', 'mission_tasks', 'missions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
