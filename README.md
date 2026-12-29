# 🌱 Ghiras | غِرَاس

**Sistem Tarbiah dan Pembangunan Sahsiah Keluarga** · *Family Tarbiyah & Character Development System*

> *Menanam Kebaikan, Menuai Kesolehan.*

Ghiras ialah aplikasi web (PWA, mesra telefon pintar) yang menggabungkan pemantauan amalan, pembentukan sahsiah, motivasi, muhasabah dan penghargaan ibu bapa melalui gamifikasi. Setiap anak mempunyai pokok maya yang membesar daripada 🌰 Benih hingga 🌳🍎🌳 Kebun Kebaikan mengikut usaha dan istiqamahnya.

## Status: Fasa 1 (MVP), Fasa 2 (Motivasi), Fasa 3 (Pemantauan), Fasa 4 (Asrama, notifikasi dan luar talian) dan Fasa 5 (Kebun maya)

| Modul | Status |
|---|---|
| Akaun keluarga berbilang (multi-tenant), ayah & ibu berasingan | ✅ |
| Profil anak, log masuk anak (kod keluarga + PIN), skrin pilih profil pada peranti keluarga | ✅ |
| 9 domain tarbiah dengan pemberat boleh ubah, 23 templat amalan | ✅ |
| Amalan sasaran (dijadualkan ikut hari) dan amalan tambahan (berulang) | ✅ |
| Kaedah pengesahan: laporan kendiri (amanah), pengesahan ibu bapa, rekod ibu bapa | ✅ |
| Status ✅ ⏳ ❌ 🟡 ⚪ ➖; uzur & tidak berkenaan dikecualikan daripada peratus | ✅ |
| Lejar XP ⭐ (perkembangan) dan GP 🪙 (boleh ditebus) yang berasingan | ✅ |
| Bonus automatik: semua sasaran selesai, istiqamah 7 & 30 hari | ✅ |
| Markah spontan untuk beberapa anak serentak, boleh dibatalkan jika tersilap; potongan pilihan (GP sahaja, tidak negatif) dengan pemulihan melalui tugasan dan renungan anak | ✅ |
| Haiwan mengganggu pokok anak selepas potongan (ulat, siput, belalang… mengikut tahap) dan pergi selepas pemulihan disahkan | ✅ |
| Ganjaran: sasaran GP perseorangan atau kumpulan, seminggu/sebulan/bilangan hari/hingga tarikh, boleh berulang; GP dan XP tidak ditolak | ✅ |
| Kedai GP 🛍️: ibu bapa menetapkan harga GP, anak memohon, GP ditolak hanya selepas kelulusan dan boleh dikembalikan; XP dan tahap pokok tidak berkurang | ✅ |
| Misi khas 🎯: cabaran bertempoh perseorangan atau bersama, dengan tugasan harian, berturut-turut, berjumlah atau sekali siap; dikira daripada rekod amalan atau ditanda sendiri, dan disahkan sekali oleh ibu bapa | ✅ |
| Bacaan al-Quran 📖: ibu bapa memilih petikan pendek daripada mana-mana surah, anak membaca dan merakam suara, ibu bapa mendengar, mengulas dan mengesahkan; rakaman dipadam automatik | ✅ |
| Hadith Nabawi 📜: ibu bapa menyemak dan meluluskan hadith pendek, anak membaca, memahami dan menghafalnya secara berperingkat dengan rakaman suara, kemudian mengulangnya sekali-sekala | ✅ |
| Lencana 🏅: sahsiah (diberi ibu bapa, boleh naik tahap, malap dan bersinar semula), ciptaan keluarga, dan automatik daripada rekod amalan; tidak mengubah XP atau GP | ✅ |
| Laporan & carta 📊: mingguan, bulanan dan tahunan bagi setiap anak (carta kemajuan, kalendar istiqamah, keseimbangan domain, setiap amalan), dibandingkan dengan tempoh lalu anak itu sendiri; eksport PDF dan Excel | ✅ |
| Muhasabah malam 🌙: tiga soalan pendek dan azam esok; anak memilih sama ada berkongsi atau menyimpannya untuk diri sendiri; tiada mata | ✅ |
| Pesanan ibu bapa 💌: penghargaan, semangat, nasihat dan doa; anak membalas dengan satu sentuhan | ✅ |
| Mod Asrama 🏫: tempoh asrama setiap anak, borang OMR mingguan (PDF A4) yang diimbas dengan kamera telefon, skrin semakan sebelum disimpan dan grid isian manual; gambar dibaca dalam telefon dan tidak dihantar | ✅ |
| Notifikasi telefon 🔔 (Web Push) untuk ibu bapa dan anak, serta peringatan malam melalui cron | ✅ |
| Rekod tanpa internet 📱: amalan disimpan dalam telefon dan disegerakkan apabila talian pulih | ✅ |
| Kebun maya 🌳: pokok berbunga mengikut istiqamah (14 hari terakhir), langit fajar/siang/senja/malam dengan bulan mengikut takwim Hijrah, dan kebun bersama keluarga setiap bulan tanpa membandingkan adik-beradik | ✅ |
| Papan pemuka ibu bapa & anak, tahap pokok, jalur 7 hari | ✅ |
| Asas PWA: manifest, service worker, ikon, halaman luar talian, mod gelap | ✅ |
| Pentadbir sistem: keluarga, templat, kemaskini skema melalui pelayar | ✅ |

Fasa seterusnya: 6 — AI.

## Teknologi

Laravel 13 · PHP 8.3+ · MariaDB · Blade + Bootstrap 5 + Bootstrap Icons (disimpan setempat, tiada langkah `npm build`) · JavaScript biasa.

## Pemasangan

- **Raspberry Pi 4B** (bersebelahan aplikasi lain): [docs/PASANG-RASPBERRY-PI.md](docs/PASANG-RASPBERRY-PI.md)
- **Pembangunan tempatan:**

```bash
composer install
cp .env.example .env && php artisan key:generate   # tetapkan DB_* dalam .env
php artisan migrate --seed
php artisan ghiras:admin anda@contoh.my              # atau buka /pasang
php artisan ghiras:demo                              # data demo (pilihan)
php artisan serve
```

## Ujian

Ujian memerlukan pangkalan data MariaDB/MySQL `ghiras_test` (lihat `phpunit.xml`).

```bash
php artisan test
```

## Prinsip pendidikan

Ikhlas · Amanah · Istiqamah · Tadarruj · Targhib · Muhasabah · ’Adalah.
Mata aplikasi tidak disamakan dengan pahala; anak dibandingkan dengan dirinya sendiri; kasih sayang dan masa bersama ibu bapa diberikan tanpa syarat.

## Lesen

- Teks al-Quran (`resources/data/quran/quran-uthmani.xml`): Tanzil Quran Text, Uthmani, versi 1.1, © Tanzil Project, Creative Commons Attribution 3.0, <https://tanzil.net>. Salinan asal tanpa ubahan; **teks ini tidak boleh diubah**.
- Fon Amiri Quran: SIL Open Font License 1.1 (`public/assets/vendor/fonts/amiri-quran-OFL.txt`).
- Fon Nunito (`resources/fonts/*.ttf`, untuk PDF): SIL Open Font License 1.1.
- PDF dihasilkan dengan [Dompdf](https://github.com/dompdf/dompdf) (LGPL 2.1).
- Terjemahan Abdullah Muhammad Basmeih tidak disertakan dalam repositori ini. Pelayan memuat turunnya terus daripada Tanzil dengan `php artisan ghiras:terjemahan`, untuk kegunaan bukan komersial sahaja.
- Matan hadith (`resources/data/hadith/starter.php`) disalin daripada Sahih al-Bukhari (ط السلطانية) dan Sahih Muslim (ط التركية) di Maktabah Syamilah; pautan halaman disertakan bagi setiap hadith. Terjemahan dan pengajarannya ialah draf yang ditulis dengan bantuan AI untuk aplikasi ini, bukan salinan terjemahan terbitan.

Hak cipta © 2026 Ahmad (Tarbawy). Semua hak terpelihara melainkan dinyatakan sebaliknya.


## App Ghiras Anak (PWA khas anak)

Ibu bapa: Tetapan → **App Ghiras Anak** → buka pautan `/anak/masuk?kod=KOD` pada peranti anak, kemudian *Tambah ke skrin utama*. Anak hanya pilih profil dan masukkan PIN. Manifest: `public/anak.webmanifest` (skop `anak/`).

## Modul anak

- **Lihat paparan anak**: ibu bapa membuka paparan anak dari halaman Anak tanpa PIN, dalam mod lihat sahaja. Semua permintaan yang mengubah data ditolak oleh `EnsureRole`, dan anak dimaklumkan dalam app.
- **PIN sendiri**: Saya → Tukar PIN (PIN semasa diperlukan). Ibu bapa masih boleh menetapkan semula PIN.
- **Perasaan saya hari ini**: satu catatan sehari, tanpa mata. Ibu bapa boleh membaca dan membalas.
- **Profil saya**: cita-cita, hobi, makanan dan lain-lain (`App\Services\ChildAbout`).
- **Borang khas amalan**: kosa kata, bacaan, ulang kaji dan al-Quran. Ibu bapa memilih borang bagi setiap amalan; takrifan medan berada di satu tempat, `App\Services\ActivityForms`.
- **Nota dan gambar bukti**: gambar dikecilkan, metadata lokasi dibuang, dan disimpan di `storage/app/private/bukti` (bukan `public/`). Sertakan folder ini dalam sandaran.
- **Jejak Tumbesaran** (`App\Services\Growth`): tinggi, berat, tapak kaki, pinggang, saiz kasut dan baju dari semasa ke semasa, dengan umur Masihi dan Hijrah. Ibu bapa mendapat analisis berbanding rujukan WHO 0-19 tahun (`resources/data/who-growth.php`); anak hanya melihat pertambahannya sendiri, tanpa label berat badan.
- **Tarikh baligh** (`App\Services\Baligh`): boleh diisi dalam tarikh Masihi atau Hijrah, hanya untuk anak itu dan ibu bapanya. Halaman ini muncul untuk anak mulai umur 9 tahun Hijrah. Penukaran tarikh (`App\Support\Hijri`) menggunakan kalendar Umm al-Qura daripada sambungan PHP `intl`, dengan pelarasan sehari.
- **Lencana** (`App\Services\Badges`): set sedia (`TRAITS`), syarat lencana automatik (`AUTO`) dan sejarah setiap lencana dalam `badge_events`.
- **Misi khas** (`App\Services\Missions`): kemajuan dikira terus daripada rekod amalan atau tanda anak (`mission_ticks`); hanya pengesahan disimpan (`mission_awards`). Misi Ramadan yang disahkan memberi lencana Wira Ramadan.
- **Kedai GP** (`App\Services\Shop`): harga dikunci semasa anak memohon, permohonan yang menunggu menempah GP, dan kelulusan menolak GP dalam lejar (`redeem:{permohonan}`).
- **Permainan** (`App\Services\Games`): Ular, Padanan kad, 2048 dan Sudoku, ditulis sendiri tanpa pustaka luar. Setiap permainan ialah item dalam Kedai GP dengan harga, tempoh dan waktunya sendiri, ditebus tanpa menunggu kelulusan. Had minit sehari bagi setiap anak: Kedai GP → Had masa bermain. Masa boleh dijeda dan dikira oleh pelayan.
- **Soalan kuiz** (`App\Services\QuizQuestions`, `QuizFiles`): ibu bapa menambah, menyunting, menutup dan membuang soalan permainan bersama di Kedai GP → Main bersama → Soalan kuiz. Import dan eksport dalam format Aiken, GIFT (Moodle) dan Excel, serta import CSV, dengan pratonton sebelum disimpan.
- **Ibu bapa dalam Main bersama** (`App\Services\TrialBot`, `PlayGifts`): ibu bapa boleh mengajak atau menyertai anak yang tiada teman, mencuba setiap permainan dengan robot, membuka atau menutup setiap permainan untuk anak, dan menganugerahkan masa bermain di luar had harian sebagai ganjaran kerja.
- **Dam dan Catur** (`App\Services\Duel`): perlawanan dua beradik dalam Main bersama, pada dua peranti atau satu peranti yang dikongsi. Dam menggunakan papan 8 x 8, wajib makan, dan haji bergerak jauh. Setiap pemain mendapat 3, 5 atau 10 minit, dipilih oleh yang mengajak; pelayan menyemak setiap langkah dan memegang jam.
- **Dam Ular Ilmu** (`App\Services\SnakeQuiz`): dam ular tanpa dadu dalam Main bersama. Semua pemain menjawab soalan kuiz masing-masing serentak, kemudian buah bergerak 3 hingga 6 petak mengikut kepantasan jawapan yang betul. Soalan tangga dan soalan ular menentukan sama ada naik atau turun.
- **Taman Kata** (`App\Services\WordMatch`, `WordList`, `Boards\WordPlot`): permainan susun kata untuk dua hingga empat beradik dalam Main bersama, dalam bahasa Melayu, Inggeris atau Arab (papan Arab dari kanan ke kiri). Papan, cara kiraan mata dan rupanya reka bentuk Ghiras sendiri. Senarai kata, sumber dan lesennya di `resources/data/kata/BACA-SAYA.md`.
- **Bacaan al-Quran** (`App\Services\QuranTasks`): panjang satu sesi diukur mengikut bilangan huruf (`QuranText::size`), dan petikan yang melebihi had anak boleh dibahagikan mengikut hari. Rakaman disimpan di `storage/app/private/rakaman` dan dipadam 30 hari selepas disemak (boleh diubah). Mikrofon memerlukan HTTPS.
- **Hadith Nabawi** (`App\Services\Hadiths`): set permulaan 20 hadith (`resources/data/hadith/starter.php`) disalin ke koleksi setiap keluarga sebagai draf, dan anak hanya melihat hadith yang diluluskan. Peringkat: baca (5), faham (10), hafal (20), kemudian ulang (5) selepas 7, 30, 90 dan setiap 180 hari. Rakaman mengikut tetapan simpanan al-Quran.
- **Jurnal**: himpunan kosa kata, buku, ulang kaji dan bacaan al-Quran daripada rekod amalan.
