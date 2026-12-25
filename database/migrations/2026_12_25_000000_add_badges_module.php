<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lencana: lencana sahsiah yang diberi ibu bapa, lencana ciptaan keluarga dan lencana automatik daripada rekod amalan. */
return new class extends Migration
{
    public function up(): void
    {
        // Lencana ciptaan keluarga sahaja. Set sedia dan lencana automatik ditakrif dalam App\Services\Badges.
        Schema::create('badges', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->string('icon', 16);
            $t->string('description', 190)->nullable();
            $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        // Sejarah lencana anak. Keadaan semasa sesuatu lencana ialah peristiwa terakhirnya.
        Schema::create('badge_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->string('code', 32);                            // set sedia: 'berani' | keluarga: 'k12' | automatik: 'a_subuh'
            $t->string('action', 10);                          // give | up | dim | revive | auto
            $t->unsignedTinyInteger('level');                  // 1 Gangsa, 2 Perak, 3 Emas
            $t->string('note')->nullable();                    // cerita atau sebab, dibaca oleh anak
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['child_id', 'code', 'id']);
            $t->index(['family_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('badge_events');
        Schema::dropIfExists('badges');
    }
};
