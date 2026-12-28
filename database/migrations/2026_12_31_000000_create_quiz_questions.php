<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Soalan kuiz yang ditambah atau diimport oleh keluarga (App\Services\QuizQuestions). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quiz_questions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->string('topic', 16);                       // QuizBank::TOPICS kecuali 'campur'
            $t->unsignedTinyInteger('level')->default(0);  // 0 semua umur, 1-3 seperti QuizBank::level()
            $t->string('question', 200);
            $t->string('answer', 80);
            $t->json('others');                            // satu hingga empat pilihan yang salah
            $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['family_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_questions');
    }
};
