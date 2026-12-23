<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Perasaan harian, profil diri anak, borang khas amalan (kosa kata, bacaan, ulang kaji, al-Quran)
 * dan gambar bukti.
 */
return new class extends Migration
{
    public function up(): void
    {
        // form_type: general | vocab | reading | study | quran (lihat App\Services\ActivityForms)
        // photo_mode: off | optional | required
        Schema::table('activities', function (Blueprint $t) {
            $t->string('form_type', 20)->default('general')->after('verification');
            $t->boolean('details_required')->default(true)->after('form_type');
            $t->string('photo_mode', 10)->default('off')->after('details_required');
        });

        Schema::table('activity_logs', function (Blueprint $t) {
            $t->json('details')->nullable()->after('note');
            $t->string('photo_path', 120)->nullable()->after('details');
        });

        Schema::table('child_profiles', function (Blueprint $t) {
            $t->json('about')->nullable()->after('daily_note');
        });

        Schema::create('child_feelings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->date('feel_date');
            $t->string('mood', 20);
            $t->string('note', 500)->nullable();
            $t->boolean('wants_talk')->default(false);
            $t->string('parent_reply')->nullable();
            $t->foreignId('replied_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('replied_at')->nullable();
            $t->timestamps();
            $t->unique(['child_id', 'feel_date']);
            $t->index(['family_id', 'feel_date']);
        });

        // Amalan asas sedia ada (templat dan keluarga) terus mendapat borang yang sesuai
        $map = [
            'Membaca al-Quran' => ['form_type' => 'quran'],
            'Menghafaz al-Quran' => ['form_type' => 'quran'],
            'Murajaah hafazan' => ['form_type' => 'quran'],
            'Membaca buku' => ['form_type' => 'reading'],
            'Mengulang kaji / kerja sekolah' => ['form_type' => 'study'],
            'Mengemas tempat tidur' => ['photo_mode' => 'optional'],
            'Membantu ibu bapa' => ['photo_mode' => 'optional'],
            'Membantu orang lain' => ['photo_mode' => 'optional'],
            'Bersukan' => ['photo_mode' => 'optional'],
        ];
        foreach ($map as $name => $data) {
            DB::table('activities')->where('name', $name)->update($data);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('child_feelings');
        Schema::table('child_profiles', fn (Blueprint $t) => $t->dropColumn('about'));
        Schema::table('activity_logs', fn (Blueprint $t) => $t->dropColumn(['details', 'photo_path']));
        Schema::table('activities', fn (Blueprint $t) => $t->dropColumn(['form_type', 'details_required', 'photo_mode']));
    }
};
