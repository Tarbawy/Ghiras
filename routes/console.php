<?php

use App\Services\Badges;
use App\Services\Boarding;
use App\Services\FamilyService;
use App\Services\Games;
use App\Services\Growth;
use App\Services\Hadiths;
use App\Services\Messages;
use App\Services\Missions;
use App\Services\Muhasabah;
use App\Services\Notices;
use App\Services\QuranTasks;
use App\Services\QuranText;
use App\Services\Rewards;
use App\Services\Shop;
use App\Services\Tracker;
use App\Support\Sql;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/*
| Arahan konsol Ghiras
*/

Artisan::command('ghiras:admin {email} {--name=Pentadbir} {--password=}', function (string $email) {
    $password = $this->option('password') ?: $this->secret('Kata laluan (min. 8 aksara)');
    if (strlen((string) $password) < 8) {
        $this->error('Kata laluan terlalu pendek.');
        return 1;
    }
    $existing = DB::table('users')->where('email', mb_strtolower($email))->first();
    if ($existing) {
        DB::table('users')->where('id', $existing->id)->update(['system_role' => 'admin', 'password' => Hash::make($password), 'must_change_password' => 0]);
        $this->info("Akaun {$email} kini pentadbir sistem.");
    } else {
        Sql::insert('users', ['name' => $this->option('name'), 'email' => mb_strtolower($email), 'password' => Hash::make($password), 'system_role' => 'admin']);
        $this->info("Pentadbir {$email} dicipta.");
    }
})->purpose('Cipta atau naik taraf akaun pentadbir sistem');

Artisan::command('ghiras:family {email} {--family=} {--name=} {--relation=ayah} {--password=}', function (string $email) {
    $email = mb_strtolower($email);
    $existing = DB::table('users')->where('email', $email)->first();
    if ($existing) {
        if (FamilyService::parentFamilyOf((int) $existing->id)) {
            $this->error("E-mel $email sudah menjadi ibu/bapa dalam satu keluarga. Tambah ahli lain melalui Tetapan dalam aplikasi.");
            return 1;
        }
        // Akaun sedia ada (cth. pentadbir) tanpa keluarga: jadikan ibu/bapa keluarga baharu
        $family = $this->option('family') ?: $this->ask('Nama keluarga');
        if (!in_array($this->option('relation'), ['ayah', 'ibu', 'penjaga'], true)) {
            $this->error('Hubungan tidak sah (ayah|ibu|penjaga).');
            return 1;
        }
        $fid = FamilyService::createForUser($family, (int) $existing->id, $this->option('relation'));
        $code = DB::table('families')->where('id', $fid)->value('code');
        $this->info("Keluarga \"$family\" dicipta untuk akaun sedia ada $email. Kod keluarga: $code. Log keluar dan masuk semula.");
        return 0;
    }
    $family = $this->option('family') ?: $this->ask('Nama keluarga');
    $name = $this->option('name') ?: $this->ask('Nama ibu/bapa');
    $password = $this->option('password') ?: $this->secret('Kata laluan sementara (min. 8 aksara)');
    if (strlen((string) $password) < 8 || !in_array($this->option('relation'), ['ayah', 'ibu', 'penjaga'], true)) {
        $this->error('Kata laluan terlalu pendek atau hubungan tidak sah (ayah|ibu|penjaga).');
        return 1;
    }
    $r = FamilyService::create($family, $name, $email, $password, $this->option('relation'));
    $code = DB::table('families')->where('id', $r['family_id'])->value('code');
    $this->info("Keluarga \"$family\" dicipta. Kod keluarga: $code. Log masuk ibu bapa: $email");
})->purpose('Cipta keluarga baharu beserta akaun ibu/bapa (apabila pendaftaran awam ditutup)');

Artisan::command('ghiras:terjemahan {--jika-tiada : Langkau jika sudah dimuat turun}', function () {
    if ($this->option('jika-tiada') && QuranText::hasTranslation()) {
        $this->info('Terjemahan al-Quran sudah ada pada pelayan ini.');
        return 0;
    }
    try {
        QuranText::downloadTranslation();
    } catch (RuntimeException $e) {
        $this->error($e->getMessage());
        return 1;
    }
    $this->info('Terjemahan al-Quran (Basmeih) dimuat turun daripada tanzil.net.');
    return 0;
})->purpose('Muat turun terjemahan al-Quran Bahasa Melayu ke pelayan ini');

Artisan::command('ghiras:demo {--email=demo@ghiras.test} {--password=demo1234}', function () {
    $email = $this->option('email');
    if (DB::table('users')->where('email', $email)->exists()) {
        $this->warn("Keluarga demo ($email) telah wujud.");
        return 0;
    }
    $r = FamilyService::create('Keluarga Demo', 'Ayah', $email, $this->option('password'), 'ayah');
    $fid = $r['family_id'];
    $pid = $r['user_id'];
    $kids = [['Abdullah', 'abdullah', 'L', '2011-03-10', '👦'], ['Aisyah', 'aisyah', 'P', '2014-07-21', '👧'], ['Umar', 'umar', 'L', '2017-01-05', '🧒'], ['Maryam', 'maryam', 'P', '2020-09-14', '👶']];
    $acts = DB::table('activities')->where('family_id', $fid)->pluck('id', 'name');
    foreach ($kids as $i => [$name, $u, $g, $dob, $av]) {
        $cid = Sql::insert('users', ['name' => $name, 'username' => $u, 'pin_hash' => Hash::make('1234'), 'avatar' => $av]);
        Sql::insert('family_members', ['family_id' => $fid, 'user_id' => $cid, 'role' => 'child', 'relation' => 'anak']);
        Sql::insert('child_profiles', ['user_id' => $cid, 'family_id' => $fid, 'birth_date' => $dob, 'gender' => $g, 'sort_order' => $i]);
        foreach ($acts as $aid) {
            Sql::insert('activity_assignments', ['family_id' => $fid, 'activity_id' => $aid, 'child_id' => $cid, 'created_at' => now()->subDays(40)]);
        }
        DB::table('activity_assignments')->where('child_id', $cid)->where('activity_id', $acts['Membaca al-Quran'])->update(['target_qty' => 2]);
        $sched = DB::table('activities')->where('family_id', $fid)->where('kind', 'scheduled')->get();
        $rate = [0.9, 0.95, 0.75, 0.6][$i];
        for ($d = 30; $d >= 1; $d--) {
            $date = date('Y-m-d', strtotime("-$d days"));
            foreach ($sched as $a) {
                $roll = mt_rand(0, 100) / 100;
                $status = $roll < $rate ? 'done' : ($roll < $rate + 0.05 ? 'partial' : 'not_done');
                $qty = $a->per_unit ? ($status === 'done' ? 2 : 1) : 1;
                Tracker::parentSet($fid, $pid, $cid, $a->id, $date, $status, $qty);
            }
        }
        // Hari ini: sebahagian
        foreach ($sched->take(4 + $i) as $a) {
            $details = $a->form_type === 'quran' ? ['type' => 'quran', 'fields' => ['cara' => 'Membaca'], 'rows' => [['surah' => 67, 'dari' => 1, 'hingga' => 10]]]
                : ($a->form_type === 'general' ? null : false);
            if ($details !== false) {
                Tracker::childRecord($fid, $cid, $a->id, today_str(), 'done', $a->per_unit ? 2 : 1, null, null, ['details' => $details]);
            }
        }
        // Jejak Tumbesaran: ukuran setiap 4 bulan selama 2 tahun
        [$h, $w, $dh, $dw] = [[164.0, 52.0, 2.1, 1.7], [146.5, 38.5, 2.0, 1.4], [131.0, 28.0, 1.9, 0.9], [115.5, 20.2, 2.1, 0.8]][$i];
        for ($k = 6; $k >= 0; $k--) {
            Growth::save($fid, $cid, $k % 2 ? $pid : $cid, true, ['measured_on' => date('Y-m-d', strtotime('-' . ($k * 4) . ' months -3 days')),
                'height_cm' => $h - $dh * $k, 'weight_kg' => round($w - $dw * $k, 1), 'shoe_size' => $k === 0 ? (string) [41, 37, 33, 29][$i] : null]);
        }
        Tracker::spontaneous($fid, $pid, $cid, 15, 'Membantu tanpa disuruh', false);
    }
    // Thawab: satu sasaran perseorangan yang berulang dan satu sasaran kumpulan
    $ids = DB::table('child_profiles')->where('family_id', $fid)->orderBy('sort_order')->pluck('user_id')->all();
    $avg = Rewards::weeklyAverage($fid);
    $week = date('Y-m-d', strtotime('-9 days'));
    Rewards::save($fid, $pid, ['scope' => 'individual', 'title' => 'Minggu Istiqamah', 'reward' => 'Pilih menu makan malam keluarga', 'icon' => '🍽️',
        'note' => 'Sedikit tetapi berterusan.', 'target_gp' => 500, 'period' => 'week', 'starts_on' => $week, 'is_recurring' => 1],
        array_combine($ids, array_map(fn ($c) => max(50, (int) round(($avg[$c] ?? 100) * 0.95, -1)), $ids)));
    Rewards::save($fid, $pid, ['scope' => 'group', 'title' => 'Misi Berkelah', 'reward' => 'Berkelah sekeluarga', 'icon' => '🧺',
        'target_gp' => max(1000, (int) round(array_sum($avg) * 2.2, -2)), 'min_each' => 200, 'period' => 'date', 'starts_on' => $week, 'ends_on' => date('Y-m-d', strtotime('+6 days'))],
        array_fill_keys($ids, null));
    // Kedai GP: beberapa ganjaran, satu permohonan menunggu dan satu telah diluluskan
    $shop = fn (string $icon, string $name, int $price, array $o = [], ?array $kids = null) => Shop::save($fid, $pid, $o + ['icon' => $icon, 'name' => $name, 'price' => $price], $kids ?? $ids);
    $menu = $shop('🍽️', 'Pilih menu makan malam', 100, ['limit_per' => 'week']);
    $ice = $shop('🍦', 'Keluar makan aiskrim', 400, ['note' => 'Pada hujung minggu', 'limit_per' => 'month']);
    $shop('📚', 'Sebuah buku pilihan sendiri', 900);
    $shop('⛺', 'Berkhemah di ruang tamu', 20000, ['limit_per' => 'once'], [$ids[0], $ids[1]]);
    Shop::decide($fid, $pid, Shop::request($fid, $ids[1], $menu, null), true, 'Syabas, kamu rajin mengumpulnya!');
    Shop::request($fid, $ids[0], $ice, 'Boleh tak hari Sabtu ini?');
    // Permainan sebagai item kedai; anak sulung sudah menebus Sudoku
    $play = fn (string $game, int $minutes, int $price, array $kids) => Shop::save($fid, $pid, ['game' => $game, 'minutes' => $minutes, 'opens_at' => '00:00', 'closes_at' => '23:59', 'price' => $price], $kids);
    $play('ular', 10, 50, $ids);
    $play('kad', 10, 30, [$ids[2], $ids[3]]);
    Games::buy($fid, $ids[0], $play('sudoku', 20, 60, [$ids[0], $ids[1]]));
    // Bacaan al-Quran: satu untuk hari ini, satu dibahagikan kepada beberapa hari, dan satu telah disahkan
    $read = fn (array $kids, int $s, int $a, int $b, array $o = []) => QuranTasks::assign($fid, $pid, $o + ['surah' => $s, 'from_ayah' => $a, 'to_ayah' => $b,
        'read_on' => today_str(), 'record_mode' => 'required', 'points' => 10, 'split' => true, 'note' => null], $kids);
    $read([$ids[0]], 31, 12, 19, ['note' => 'Baca dengan tenang. Selepas ini kita bincang nasihat Luqman.']);
    $read([$ids[1]], 18, 1, 10);
    $read([$ids[2], $ids[3]], 112, 1, 4, ['record_mode' => 'optional']);
    $read([$ids[0]], 2, 255, 255);
    QuranTasks::review($fid, $pid, (int) DB::table('quran_tasks')->where('family_id', $fid)->max('id'), true, 'MasyaAllah, lancar dan jelas.');
    // Hadith: sebahagian set permulaan diluluskan; satu baru bermula, satu sedang dihafal dan satu sudah dihafal
    Hadiths::ensureStarter($fid);
    $had = [];
    foreach (['jangan-marah', 'penyayang', 'kebersihan', 'lidah-tangan'] as $code) {
        $h = Sql::one('SELECT * FROM hadiths WHERE family_id = ? AND code = ?', [$fid, $code]);
        $had[$code] = Hadiths::save($fid, $pid, (int) $h['id'], $h, true);
    }
    $learn = function (string $code, int $child, int $done) use ($fid, $pid, $had) {
        Hadiths::assign($fid, $pid, $had[$code], ['start_on' => today_str(), 'record_mode' => 'required', 'points' => array_map(fn ($s) => $s[2], Hadiths::STAGES)], [$child]);
        $tid = (int) DB::table('hadith_tasks')->max('id');
        for ($i = 0; $i < $done; $i++) {
            Hadiths::review($fid, $pid, (int) Hadiths::find($fid, $tid)['current']['id'], true, 'Alhamdulillah, bagus!');
        }
    };
    $learn('penyayang', $ids[0], 3);
    $learn('lidah-tangan', $ids[0], 2);
    $learn('jangan-marah', $ids[1], 1);
    $learn('kebersihan', $ids[2], 0);
    // Misi: satu hampir cukup, satu berjumlah, satu dijayakan bersama dan misi Ramadan akan datang
    $ago = fn (int $n) => date('Y-m-d', strtotime("-$n days"));
    $task = fn (string $name, string $icon, string $measure, ?int $target = null, ?string $unit = null, ?int $act = null) => ['activity_id' => $act, 'name' => $name, 'icon' => $icon, 'measure' => $measure, 'target' => $target, 'unit' => $unit];
    $mission = fn (string $title, string $icon, string $from, string $to, array $tasks, array $kids, array $o = []) => Missions::find($fid, Missions::save($fid, $pid,
        $o + ['scope' => 'individual', 'title' => $title, 'icon' => $icon, 'starts_on' => $from, 'ends_on' => $to, 'bonus' => 50, 'tasks' => $tasks], $kids));
    $m = $mission('Subuh Berjemaah 7 Hari', '🌅', $ago(6), date('Y-m-d', strtotime('+3 days')), [$task('Solat Subuh berjemaah', '🌅', 'streak', 7)], [$ids[0], $ids[2]]);
    foreach ([6, 5, 4, 3, 2, 1, 0] as $d) {
        Missions::tick($fid, $pid, true, $ids[2], array_key_first($m['tasks']), $ago($d), 'done');
        if ($d) {
            Missions::tick($fid, $ids[0], true, $ids[0], array_key_first($m['tasks']), $ago($d), 'done');
        }
    }
    $m = $mission('Hafazan Surah al-Mulk', '🧠', $ago(9), date('Y-m-d', strtotime('+20 days')), [$task('Menghafaz Surah al-Mulk', '🧠', 'total', 30, 'ayat')], [$ids[0]], ['note' => 'Sedikit setiap hari, insya-Allah cukup.']);
    foreach ([9 => 3, 7 => 3, 6 => 2, 4 => 3, 2 => 2, 1 => 2] as $d => $n) {
        Missions::tick($fid, $ids[0], true, $ids[0], array_key_first($m['tasks']), $ago($d), 'done', $n);
    }
    $mission('Keluarga al-Quran', '👨‍👩‍👧‍👦', $ago(14), date('Y-m-d', strtotime('+15 days')), [$task('Membaca al-Quran', '📖', 'total', 300, null, (int) $acts['Membaca al-Quran'])], $ids, ['scope' => 'group']);
    $r = Missions::ideas($fid)['ramadan'];
    $mission($r['title'], $r['icon'], max($r['starts_on'], $ago(30)), $r['ends_on'], $r['tasks'], [$ids[0], $ids[1]], ['is_ramadan' => 1, 'bonus' => 200]);
    // Lencana: satu naik tahap, satu malap, satu ciptaan keluarga
    Badges::give($fid, $pid, [$ids[0]], 'berani', 'Berani keluar rumah waktu malam untuk membuang sampah');
    Badges::change($fid, $pid, $ids[0], 'berani', 'up', 'Sudah beberapa minggu berani melakukannya sendiri');
    Badges::give($fid, $pid, [$ids[0]], 'sabar', 'Sabar menunggu giliran walaupun penat');
    Badges::change($fid, $pid, $ids[0], 'sabar', 'dim', 'Minggu ini kerap marah kepada adik. Ayah yakin kamu boleh tenang semula');
    $own = Badges::saveCustom($fid, $pid, ['icon' => '🍳', 'name' => 'Chef Cilik', 'description' => 'Rajin membantu di dapur']);
    Badges::give($fid, $pid, [$ids[0], $ids[1]], "k$own", 'Menyediakan sarapan untuk semua');
    // Mod Asrama: anak sulung baru pulang selepas dua minggu; borangnya menunggu untuk diimbas
    $modes = array_map(fn ($a) => $a['suggest'], array_filter(Boarding::choices($ids[0]), fn ($a) => preg_match('/^Solat|Membaca al-Quran|Membantu orang/u', $a['name'])));
    DB::table('activity_logs')->where('child_id', $ids[0])->whereBetween('log_date', [$ago(14), $ago(1)])->delete();
    Boarding::savePeriod($fid, $pid, $ids[0], ['starts_on' => $ago(14), 'ends_on' => $ago(1), 'with_lines' => 1], array_slice($modes, 0, 8, true));
    // Muhasabah (satu dikongsi, satu untuk diri sendiri) dan pesanan ibu bapa
    Muhasabah::save($fid, $ids[0], $ago(2), ['grateful' => 'Dapat solat Maghrib berjemaah dengan ayah', 'improve' => 'Saya lambat bangun Subuh', 'resolve' => 'Tidur sebelum jam 10'], true);
    Muhasabah::save($fid, $ids[0], $ago(1), ['grateful' => 'Kawan memaafkan saya', 'resolve' => 'Minta maaf dahulu jika bergaduh', 'kept' => 'sedikit'], false);
    Messages::send($fid, $pid, [$ids[0], $ids[1]], 'hargai', 'Alhamdulillah, ayah gembira melihat {nama} semakin konsisten membaca al-Quran. Teruskan usaha walaupun sedikit setiap hari.');
    $this->info('Keluarga demo dicipta.');
    $code = DB::table('families')->where('id', $fid)->value('code');
    $this->line("Ibu bapa : $email / {$this->option('password')}");
    $this->line("Anak     : kod $code, nama pengguna abdullah|aisyah|umar|maryam, PIN 1234");
})->purpose('Cipta keluarga demo dengan 4 anak dan sejarah 30 hari');

// Dijalankan oleh cron setiap beberapa minit (lihat docs/PASANG-RASPBERRY-PI.md): */5 * * * * php artisan ghiras:ingatan
Artisan::command('ghiras:ingatan', function () {
    $this->info(Notices::remind() . ' peringatan dihantar.');
})->purpose('Hantar peringatan harian ke telefon anak dan ibu bapa yang menghidupkan notifikasi');
