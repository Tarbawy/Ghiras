<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kedai ganjaran: anak menebus GP dengan ganjaran yang disediakan ibu bapa. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('icon', 16)->default('🎁');
            $t->string('note')->nullable();                                  // penerangan atau syarat kepada anak
            $t->unsignedInteger('price');                                    // GP
            $t->enum('limit_per', ['once', 'week', 'month'])->nullable();    // null = tiada had; dikira bagi setiap anak
            $t->boolean('for_all')->default(true);                           // salah = hanya anak dalam shop_item_children
            $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['family_id', 'is_active']);
        });

        Schema::create('shop_item_children', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained('shop_items')->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['item_id', 'child_id']);
        });

        // Nama, ikon dan harga disalin semasa anak memohon: perubahan harga selepas itu tidak mengubah permohonannya.
        Schema::create('shop_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('item_id')->constrained('shop_items')->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('icon', 16);
            $t->unsignedInteger('price');
            // pending ⏳ approved ✅ (GP ditolak) rejected ↩️ cancelled ➖ (dibatalkan anak, atau GP dikembalikan ibu bapa)
            $t->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending');
            $t->string('child_note')->nullable();
            $t->string('message')->nullable();                               // pesanan ibu bapa
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->timestamp('given_at')->nullable();
            $t->timestamps();
            $t->index(['family_id', 'status']);
            $t->index(['child_id', 'item_id']);
        });
    }

    public function down(): void
    {
        foreach (['shop_requests', 'shop_item_children', 'shop_items'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
