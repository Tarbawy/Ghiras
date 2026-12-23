<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Thawab: sasaran ganjaran perseorangan dan kumpulan berdasarkan GP dalam satu tempoh. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reward_goals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->enum('scope', ['individual', 'group']);
            $t->string('title', 120);                          // nama sasaran, cth. "Minggu Istiqamah"
            $t->string('reward', 190);                         // ganjaran yang dijanjikan
            $t->string('icon', 16)->default('🎁');
            $t->string('note')->nullable();                    // pesanan kepada anak
            $t->unsignedInteger('target_gp');                  // sasaran lalai setiap anak, atau jumlah kumpulan
            $t->unsignedInteger('min_each')->nullable();       // kumpulan: sumbangan minimum setiap anak
            $t->boolean('count_deductions')->default(false);   // benar = potongan dan pemulihan turut dikira
            $t->enum('period', ['week', 'month', 'days', 'date']);
            $t->unsignedSmallInteger('days')->nullable();      // period = days
            $t->date('starts_on');
            $t->date('ends_on')->nullable();                   // period = date
            $t->boolean('is_recurring')->default(false);
            $t->date('stopped_on')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['family_id', 'stopped_on']);
        });

        Schema::create('reward_goal_children', function (Blueprint $t) {
            $t->id();
            $t->foreignId('goal_id')->constrained('reward_goals')->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->unsignedInteger('target_gp')->nullable();      // sasaran khas anak ini (perseorangan)
            $t->timestamps();
            $t->unique(['goal_id', 'child_id']);
        });

        // Hanya ganjaran yang telah diserahkan disimpan; pencapaian sentiasa dikira terus daripada lejar mata.
        Schema::create('reward_awards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('goal_id')->constrained('reward_goals')->cascadeOnDelete();
            $t->foreignId('child_id')->nullable()->constrained('users')->cascadeOnDelete(); // null = kumpulan
            $t->string('award_key', 64)->unique();             // goal:anak|0:mula tempoh
            $t->date('period_start');
            $t->date('period_end');
            $t->unsignedInteger('gp');
            $t->unsignedInteger('target_gp');
            $t->string('message')->nullable();                 // kata-kata penghargaan
            $t->foreignId('given_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['family_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['reward_awards', 'reward_goal_children', 'reward_goals'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
