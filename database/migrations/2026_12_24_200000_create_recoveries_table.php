<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tugasan pemulihan: satu bagi setiap potongan mata (lihat App\Services\Recovery). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recoveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('transaction_id')->unique()->constrained('point_transactions')->cascadeOnDelete();
            $t->string('task', 255);
            $t->string('guidance', 500)->nullable();
            $t->date('due_on')->nullable();
            $t->boolean('needs_reflection')->default(true);
            $t->string('status', 12)->default('assigned'); // assigned | submitted | returned | done | cancelled
            $t->json('reflection')->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->string('parent_comment', 500)->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['family_id', 'status']);
            $t->index(['child_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recoveries');
    }
};
