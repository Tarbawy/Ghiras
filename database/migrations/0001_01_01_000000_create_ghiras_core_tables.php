<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ghiras | غِرَاس — Fasa 1 (MVP)
 * Keluarga, pengguna, profil anak, domain, amalan, log, pengesahan dan lejar mata.
 * Semua data milik keluarga mempunyai family_id untuk pengasingan data (multi-tenant).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('families', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('code', 12)->unique();                 // kod keluarga untuk log masuk anak
            $t->string('timezone', 64)->default('Asia/Kuala_Lumpur');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('email', 190)->nullable()->unique();   // ibu bapa & pentadbir
            $t->string('username', 40)->nullable();            // anak (unik dalam keluarga)
            $t->string('password')->nullable();
            $t->string('pin_hash')->nullable();                // PIN 4–6 digit untuk peranti keluarga
            $t->enum('system_role', ['admin', 'user'])->default('user');
            $t->string('avatar', 16)->nullable();
            $t->string('locale', 5)->default('ms');
            $t->boolean('is_active')->default(true);
            $t->timestamp('last_login_at')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });

        Schema::create('family_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->enum('role', ['parent', 'child']);
            $t->enum('relation', ['ayah', 'ibu', 'penjaga', 'anak']);
            $t->timestamps();
            $t->unique(['family_id', 'user_id']);
        });

        Schema::create('child_profiles', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->date('birth_date')->nullable();
            $t->enum('gender', ['L', 'P'])->nullable();
            $t->string('daily_note')->nullable();
            $t->integer('sort_order')->default(0);
            $t->timestamps();
        });

        // family_id NULL = templat sistem (disalin kepada keluarga baharu)
        Schema::create('domains', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('code', 32);
            $t->string('name', 80);
            $t->string('icon', 16);
            $t->string('color', 9)->default('#059669');
            $t->decimal('weight', 5, 2)->default(0);
            $t->integer('sort_order')->default(0);
            $t->timestamps();
            $t->unique(['family_id', 'code']);
        });

        // kind: scheduled = sasaran pada hari tertentu (dikira dalam peratus)
        //       repeatable = boleh direkod berkali-kali, memberi mata sahaja
        // verification: self = laporan kendiri (amanah), approval = perlu pengesahan, parent = ibu bapa sahaja
        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('domain_id')->constrained();
            $t->string('name', 120);
            $t->string('icon', 16)->nullable();
            $t->string('description')->nullable();
            $t->enum('kind', ['scheduled', 'repeatable'])->default('scheduled');
            $t->integer('points')->default(10);
            $t->string('unit_label', 30)->nullable();
            $t->boolean('per_unit')->default(false);
            $t->enum('verification', ['self', 'approval', 'parent'])->default('self');
            $t->boolean('is_active')->default(true);
            $t->integer('sort_order')->default(0);
            $t->timestamps();
        });

        // days_mask: bit0 = Isnin ... bit6 = Ahad (127 = setiap hari)
        Schema::create('activity_assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->unsignedInteger('target_qty')->default(1);
            $t->unsignedTinyInteger('days_mask')->default(127);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['activity_id', 'child_id']);
        });

        // done ✅ pending ⏳ not_done ❌ partial 🟡 excused ⚪ na ➖ rejected ↩️
        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $t->date('log_date');
            $t->unsignedInteger('quantity')->default(1);
            $t->enum('status', ['done', 'pending', 'not_done', 'partial', 'excused', 'na', 'rejected']);
            $t->enum('requested_status', ['done', 'partial'])->nullable();
            $t->string('note')->nullable();
            $t->foreignId('logged_by')->constrained('users');
            $t->timestamps();
            $t->index(['child_id', 'log_date']);
            $t->index(['family_id', 'status']);
        });

        Schema::create('activity_approvals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('log_id')->constrained('activity_logs')->cascadeOnDelete();
            $t->foreignId('approver_id')->constrained('users');
            $t->enum('decision', ['approved', 'rejected']);
            $t->string('comment')->nullable();
            $t->timestamps();
        });

        // Lejar XP & GP: tambah-sahaja; pembetulan melalui transaksi delta (ref_key cth. 'log:12').
        Schema::create('point_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $t->integer('xp')->default(0);
            $t->integer('gp')->default(0);
            $t->enum('source', ['activity', 'bonus', 'spontaneous', 'deduction', 'restore', 'redeem', 'adjust']);
            $t->string('ref_key', 64)->nullable();
            $t->string('reason', 190)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['child_id', 'created_at']);
            $t->index(['child_id', 'ref_key']);
        });

        Schema::create('levels', function (Blueprint $t) {
            $t->unsignedTinyInteger('level')->primary();
            $t->string('name', 40);
            $t->string('icon', 24);
            $t->unsignedInteger('min_xp');
        });

        // family_id NULL = tetapan sistem
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('family_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('skey', 64);
            $t->text('svalue')->nullable();
            $t->timestamps();
            $t->unique(['family_id', 'skey']);
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('family_id')->nullable()->index();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('action', 64);
            $t->string('entity', 40)->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->text('details')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'settings', 'levels', 'point_transactions', 'activity_approvals', 'activity_logs',
            'activity_assignments', 'activities', 'domains', 'child_profiles', 'family_members', 'sessions',
            'password_reset_tokens', 'users', 'families'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
