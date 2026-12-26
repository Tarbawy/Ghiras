<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fasa 3: muhasabah harian anak dan pesanan ibu bapa. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reflections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->date('reflect_date');
            $t->string('grateful', 500)->nullable();                         // kebaikan yang disyukuri
            $t->string('improve', 500)->nullable();                          // perkara yang ingin diperbaiki
            $t->string('resolve', 500)->nullable();                          // azam untuk esok
            $t->string('kept', 10)->nullable();                              // azam sebelumnya: ya | sedikit | belum
            $t->boolean('is_shared');                                        // salah = simpanan anak sendiri, tidak dipaparkan kepada ibu bapa
            $t->string('parent_reply', 500)->nullable();
            $t->foreignId('replied_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('replied_at')->nullable();
            $t->timestamps();
            $t->unique(['child_id', 'reflect_date']);
            $t->index(['family_id', 'reflect_date']);
        });

        // Satu baris bagi setiap anak, walaupun pesanan dihantar kepada beberapa anak serentak
        Schema::create('messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('kind', 12);                                          // lihat App\Services\Messages::KINDS
            $t->string('body', 1000);
            $t->string('reaction', 12)->nullable();                          // balasan ringkas anak
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['family_id', 'id']);
            $t->index(['child_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('reflections');
    }
};
