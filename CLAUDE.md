# Ghiras — panduan untuk pembantu AI

- Laravel 13, PHP 8.3+ (Raspberry Pi menggunakan `php8.6`), MariaDB. Antara muka Bahasa Melayu.
- Tiada Vite/npm: aset hadapan dalam `public/assets` (Bootstrap 5, Bootstrap Icons, fon) — jangan tambah langkah build.
- Logik domain dalam `app/Services` (`Progress`, `Tracker`, `FamilyService`, `Settings`) menggunakan `App\Support\Sql` (pembalut query builder yang memulangkan array).
- Multi-tenant: setiap pertanyaan data keluarga mesti ditapis dengan `Ctx::familyId()`; dapatkan anak melalui `FamilyService::child($fid, $id)`.
- Lejar `point_transactions` adalah tambah-sahaja; ubah mata melalui `Tracker::settle()` (transaksi delta), jangan UPDATE/DELETE.
- XP tidak pernah dikurangkan oleh potongan; GP tidak boleh negatif.
- Ujian: `php artisan test` (pangkalan data `ghiras_test` pada MariaDB). Tambah ujian dalam `tests/Feature`.
- Jangan sekali-kali komit `.env` atau rahsia — repositori ini awam.
- Borang khas amalan ditakrif dalam `App\Services\ActivityForms::TYPES`; butiran disimpan sebagai JSON dalam `activity_logs.details`.
- Halaman peribadi anak (perasaan, profil, jurnal, gambar, tumbesaran, baligh) mesti guna middleware `nostore`; gambar hanya melalui `ProofPhotos` (cakera `local`), jangan dalam `public/`.
- Ukuran badan dan tarikh baligh ialah data sensitif: jangan papar dalam papan pemuka, kad anak atau log audit; label BMI/persentil hanya untuk ibu bapa. Tarikh Hijrah melalui `App\Support\Hijri`.
- Lencana (`App\Services\Badges`): keadaan semasa ialah peristiwa terakhir dalam `badge_events`; lencana sahsiah dimalapkan, bukan ditarik. Jangan tukar kod dalam `TRAITS`/`AUTO`, dan jangan kaitkan lencana dengan XP/GP. Lencana malap hanya dipaparkan pada halaman lencana anak itu.
- Misi (`App\Services\Missions`): kemajuan dikira setiap kali dipaparkan, jangan simpan. Bonus hanya melalui `confirm()`/`unconfirm()` (ref `mission:{misi}:{anak}`). Hari uzur mengurangkan sasaran; jangan sebut bilangan atau sebab uzur di halaman utama anak atau dalam log audit.
- Kedai (`App\Services\Shop`): GP hanya ditolak dalam `decide()` dan dikembalikan dalam `refund()` (source `redeem`, ref `redeem:{permohonan}`, xp 0), supaya sasaran ganjaran dan XP tidak terjejas.
- Bacaan al-Quran (`App\Services\QuranTasks`, `QuranText`, `Recordings`): JANGAN ubah `resources/data/quran/quran-uthmani.xml` (ujian menyemak cap SHA-256) atau mengolah teksnya semasa paparan, dan kekalkan kredit Tanzil. Terjemahan bukan untuk dikomit. Mata hanya melalui `review()`/`reopen()` (ref `quran:{tugasan}`). Rakaman suara hanya melalui `Recordings` (cakera `local`, had 7 MB kerana nginx dan PHP mengehadkan 8 MB).
- Pada halaman anak, guna `Ctx::actorId()` (bukan `auth()->id()`): ibu bapa boleh melihat paparan anak dalam mod lihat sahaja, yang disekat dalam `EnsureRole`. Laluan GET anak tidak boleh mengubah data.
- Pautan relatif dalam paparan (`src`, `fetch`) mesti guna `rel_route()`, bukan `route(..., false)`: aplikasi juga berjalan di bawah `/ghiras`, dan Laravel membuang awalan itu.
- Naikkan `VERSION` dalam `public/sw.js` setiap kali CSS/JS berubah.
