<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fasa 4: notifikasi telefon (Web Push) dan penyegerakan rekod luar talian. */
return new class extends Migration
{
    public function up(): void
    {
        // Satu baris bagi setiap pengguna pada setiap peranti; adik-beradik boleh berkongsi satu tablet
        Schema::create('push_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->text('endpoint');
            $t->char('endpoint_hash', 64);
            $t->string('p256dh', 120);
            $t->string('auth', 40);
            $t->timestamps();
            $t->unique(['user_id', 'endpoint_hash']);
        });

        // Bila notis terakhir dihantar, supaya peringatan tidak berulang dan notis bertubi-tubi digabungkan
        Schema::create('notice_marks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('mark', 40);
            $t->dateTime('sent_at');
            $t->unique(['user_id', 'mark']);
        });

        // Kod setiap rekod anak yang telah diterima, supaya penghantaran semula tidak menggandakan rekod atau mata
        Schema::create('sync_ops', function (Blueprint $t) {
            $t->id();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->uuid('op');
            $t->timestamps();
            $t->unique(['child_id', 'op']);
            $t->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_ops');
        Schema::dropIfExists('notice_marks');
        Schema::dropIfExists('push_subscriptions');
    }
};
