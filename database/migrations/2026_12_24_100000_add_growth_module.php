<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Jejak Tumbesaran: ukuran badan, pelarasan tarikh lahir Hijrah dan tarikh baligh. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('child_measurements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->date('measured_on');
            $t->decimal('height_cm', 4, 1)->nullable();
            $t->decimal('weight_kg', 4, 1)->nullable();
            $t->decimal('foot_cm', 4, 1)->nullable();
            $t->decimal('waist_cm', 4, 1)->nullable();
            $t->decimal('head_cm', 4, 1)->nullable();
            $t->string('shoe_size', 10)->nullable();
            $t->string('clothes_size', 20)->nullable();
            $t->string('note')->nullable();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['child_id', 'measured_on']);
        });

        // *_hijri_adj: -1, 0 atau +1 hari berbanding kalendar Umm al-Qura (rukyah tempatan, atau lahir selepas Maghrib)
        Schema::table('child_profiles', function (Blueprint $t) {
            $t->tinyInteger('birth_hijri_adj')->default(0)->after('birth_date');
            $t->date('baligh_date')->nullable()->after('about');
            $t->tinyInteger('baligh_hijri_adj')->default(0)->after('baligh_date');
        });
    }

    public function down(): void
    {
        Schema::table('child_profiles', fn (Blueprint $t) => $t->dropColumn(['birth_hijri_adj', 'baligh_date', 'baligh_hijri_adj']));
        Schema::dropIfExists('child_measurements');
    }
};
