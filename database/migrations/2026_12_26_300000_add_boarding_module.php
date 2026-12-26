<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fasa 4: Mod Asrama. Tempoh asrama setiap anak dan borang OMR mingguan yang dicetak untuknya. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boarding_periods', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->date('starts_on');
            $t->date('ends_on');
            $t->json('activities');                                          // [{id, max}]: amalan pada borang dan cara menandanya
            $t->boolean('show_name')->default(false);                        // nama anak dicetak pada borang
            $t->boolean('with_lines')->default(true);                        // ruang muhasabah bertulis tangan
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['child_id', 'starts_on']);
        });

        // Satu baris bagi setiap susun atur yang pernah dicetak: borang lama masih boleh diimbas selepas tempoh diubah
        Schema::create('boarding_sheets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('period_id')->constrained('boarding_periods')->cascadeOnDelete();
            $t->string('code', 12)->unique();                                // kod rawak dalam QR; tiada maklumat anak
            $t->date('week_on');                                             // hari Isnin minggu itu
            $t->longText('layout');                                          // lihat App\Services\OmrSheet
            $t->json('starred')->nullable();                                 // tarikh yang anak mahu bincangkan
            $t->timestamp('printed_at')->nullable();
            $t->timestamp('saved_at')->nullable();
            $t->foreignId('saved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('method', 8)->nullable();                             // scan | manual
            $t->timestamps();
            $t->index(['child_id', 'week_on']);
        });

        Schema::table('activity_logs', function (Blueprint $t) {
            $t->foreignId('boarding_sheet_id')->nullable()->after('photo_path')->constrained('boarding_sheets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('activity_logs', fn (Blueprint $t) => $t->dropConstrainedForeignId('boarding_sheet_id'));
        Schema::dropIfExists('boarding_sheets');
        Schema::dropIfExists('boarding_periods');
    }
};
