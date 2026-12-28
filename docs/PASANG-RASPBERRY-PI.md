# Pemasangan Ghiras di Raspberry Pi 4B

Panduan ini memasang Ghiras **bersebelahan** aplikasi lain yang sedia ada (cth. SPPSM KIDU) tanpa mengganggunya:

| Perkara | Ghiras | Aplikasi sedia ada |
|---|---|---|
| Folder | `/var/www/ghiras` | tidak disentuh |
| PHP | **8.6-FPM**, kolam khas `ghiras` (soket sendiri) | kekal PHP 8.2 |
| Tetapan PHP | dalam `/etc/php/8.6/fpm/pool.d/ghiras.conf` | `php.ini` global tidak diubah |
| Pangkalan data | `ghiras` + pengguna `ghiras` | tidak disentuh |
| Nginx | laman `ghiras` di port **8082** | laman sedia ada kekal |

> Laravel 13 memerlukan PHP 8.3 ke atas. Oleh itu Ghiras menggunakan PHP 8.6 manakala PHP 8.2 kekal untuk aplikasi lain.
> Semua arahan `php` untuk Ghiras ditulis sebagai **`php8.6`** supaya tidak bergantung pada versi PHP lalai sistem.

---

## 0. Sebelum mula: pastikan Apache tidak berjalan

Jika `apache2` terpasang secara tidak sengaja (ia akan cuba mengambil port 80 yang digunakan Nginx):

```bash
sudo systemctl disable --now apache2
sudo systemctl status nginx --no-pager    # pastikan Nginx masih "active (running)"
```

Semak port yang ingin digunakan (lalai **8082**) masih kosong. Jika arahan di bawah memaparkan sesuatu, port itu sudah digunakan oleh laman lain; pilih port lain (cth. 8083) dan gantikan `8082` dalam `deploy/nginx-ghiras.conf` serta `APP_URL`:

```bash
sudo ss -ltnp | grep -E ':8082\b' || echo "Port 8082 kosong ✅"
```

Pastikan juga PHP CLI lalai kekal 8.2 untuk aplikasi sedia ada:

```bash
php -v                                    # sepatutnya 8.2.x
# jika berubah: sudo update-alternatives --set php /usr/bin/php8.2
```

## 1. Pakej PHP 8.6 yang diperlukan

PHP 8.6 (repositori Sury) sudah dipasang. Tambah sambungan yang diperlukan Laravel:

```bash
sudo apt update
sudo apt install -y php8.6-fpm php8.6-cli php8.6-mysql php8.6-mbstring php8.6-xml \
  php8.6-curl php8.6-intl php8.6-zip php8.6-bcmath php8.6-gd git unzip acl
php8.6 -m | grep -E 'pdo_mysql|mbstring|intl|xml'
```

Composer (jika belum ada):

```bash
php8.6 -r "copy('https://getcomposer.org/installer', '/tmp/composer-setup.php');"
sudo php8.6 /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
```

## 2. Pangkalan data (MariaDB)

```bash
sudo mariadb            # jika diminta kata laluan / akses ditolak: sudo mariadb -u root -p
```

```sql
CREATE DATABASE ghiras CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'ghiras'@'localhost' IDENTIFIED BY 'GANTI_KATA_LALUAN_KUAT';
GRANT ALL PRIVILEGES ON ghiras.* TO 'ghiras'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

## 3. Muat turun kod

```bash
sudo mkdir -p /var/www/ghiras
sudo chown "$USER":www-data /var/www/ghiras
git clone https://github.com/Tarbawy/Ghiras.git /var/www/ghiras
cd /var/www/ghiras
php8.6 /usr/local/bin/composer install --no-dev --optimize-autoloader
```

Kebenaran folder (pengguna anda dan `www-data` kedua-duanya boleh menulis):

```bash
sudo setfacl -R  -m u:www-data:rwX -m u:"$USER":rwX storage bootstrap/cache
sudo setfacl -dR -m u:www-data:rwX -m u:"$USER":rwX storage bootstrap/cache
```

## 4. Fail `.env`

```bash
cp .env.example .env
nano .env
```

Ubah sekurang-kurangnya:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=http://<ip-pi>:8082
DB_PASSWORD=GANTI_KATA_LALUAN_KUAT
GHIRAS_ALLOW_REGISTRATION=false   # true hanya jika keluarga lain dibenarkan mendaftar sendiri
```

Kemudian:

```bash
php8.6 artisan key:generate
php8.6 artisan migrate --seed --force
php8.6 artisan ghiras:admin emel.anda@contoh.my --name="Dr. Ahmad"     # akan minta kata laluan
```

> **Penting:** akaun pentadbir hanya mengurus sistem. Selepas log masuk, di halaman Pentadbir pilih **Tambah keluarga → Saya sendiri** untuk mencipta keluarga anda; selepas itu barulah anak dan isteri/suami boleh ditambah (Anak → Tambah, dan Tetapan → Tambah ibu/ayah/penjaga).
>
> Alternatif: langkau arahan `ghiras:admin` dan buka `http://<ip-pi>:8082/pasang` untuk mencipta akaun pentadbir (dan keluarga anda) melalui pelayar.

## 5. Kolam PHP-FPM khas Ghiras

```bash
sudo cp deploy/php-fpm-ghiras.conf /etc/php/8.6/fpm/pool.d/ghiras.conf
sudo php-fpm8.6 -t && sudo systemctl enable --now php8.6-fpm && sudo systemctl reload php8.6-fpm
ls -l /run/php/php8.6-fpm-ghiras.sock
```

## 6. Laman Nginx

```bash
sudo cp deploy/nginx-ghiras.conf /etc/nginx/sites-available/ghiras
sudo ln -s /etc/nginx/sites-available/ghiras /etc/nginx/sites-enabled/ghiras
sudo nginx -t && sudo systemctl reload nginx
```

`nginx -t` akan menyemak **semua** laman. Jika ia gagal, jangan muat semula; betulkan dahulu supaya laman sedia ada tidak terjejas.

Buka `http://<ip-pi>:8082` dari telefon atau komputer dalam rangkaian yang sama. 🎉

Untuk memasang sebagai aplikasi (PWA) pada telefon, pelayar memerlukan **HTTPS** (kecuali `localhost`). Cara paling mudah semasa menguji bersama keluarga ialah Tailscale (langkah 6a).

## 6a. HTTPS melalui Tailscale (untuk PWA, akses peribadi)

Hanya peranti dalam tailnet anda (cth. telefon anak yang dipasang aplikasi Tailscale) boleh membuka Ghiras; ia tidak terbuka kepada internet.

1. Dalam [konsol admin Tailscale](https://login.tailscale.com/admin/dns), hidupkan **MagicDNS** dan **HTTPS Certificates**.
2. **Semak dahulu** apa yang sudah dilayan oleh Tailscale pada Pi ini. Jangan gunakan port yang sudah ada dalam senarai (terutamanya 443 jika aplikasi lain seperti SPPSM atau Funnel menggunakannya):

   ```bash
   tailscale serve status
   sudo ss -ltnp | grep -E ':9444\b' || echo "Port 9444 kosong ✅"   # port juga tidak boleh digunakan oleh Nginx/aplikasi lain
   ```

3. Layan Ghiras pada **port HTTPS khas** (lalai 9444; tukar jika sudah digunakan):

   ```bash
   sudo tailscale serve --bg --https=9444 http://127.0.0.1:8082
   tailscale serve status        # pastikan entri lain kekal tidak berubah
   ```

4. Dalam `/var/www/ghiras/.env`, tetapkan `APP_URL=https://rpi4b.<tailnet>.ts.net:9444`, kemudian:

   ```bash
   php8.6 artisan config:clear && php8.6 artisan config:cache
   ```

5. Pada telefon (dengan Tailscale aktif), buka `https://rpi4b.<tailnet>.ts.net:9444`. Di Chrome: menu ⋮ → **Pasang aplikasi / Tambah ke skrin utama**. Di iPhone (Safari): Kongsi → **Add to Home Screen**.

Ghiras mempercayai proksi tempatan dan menganggap sambungan sebagai HTTPS apabila hos sepadan dengan `APP_URL`, jadi kuki selamat dan pengalihan berfungsi dengan betul, termasuk pada port bukan 443. Akses terus melalui `http://rpi4b.local:8082` masih boleh digunakan dalam rangkaian rumah.

> ⚠️ Jangan jalankan `tailscale serve --bg http://127.0.0.1:8082` tanpa `--https=<port>`: ia akan mengambil alih `/` pada port 443 dan boleh menjejaskan laman lain di port itu.

Untuk menghentikan Ghiras sahaja: `sudo tailscale serve --https=9444 off` (jangan guna `tailscale serve reset` kerana ia membuang semua entri, termasuk aplikasi lain).

## 6b. Akses awam melalui Tailscale Funnel (pilihan)

Funnel membuka Ghiras kepada **internet** (tanpa aplikasi Tailscale pada telefon). Funnel hanya menyokong port 443, 8443 dan 10000, dan port-port ini mungkin sudah dikongsi oleh aplikasi lain (cth. `/sppsm`, Katalog).

Ghiras menyokong laluan khas **`/ghiras`**, jadi ia boleh ditambah pada port Funnel sedia ada **tanpa menyentuh laluan `/`** atau laluan aplikasi lain. Konfigurasi Nginx (`deploy/nginx-ghiras.conf`) sudah melayan `/ghiras/` selain `/`.

```bash
tailscale funnel status                      # 1. semak laluan sedia ada; pastikan /ghiras belum digunakan
sudo tailscale funnel --bg --https=443 --set-path=/ghiras http://127.0.0.1:8082/ghiras
tailscale funnel status                      # 2. pastikan entri lain (/sppsm, :8443 dll.) masih sama
```

> ⚠️ Jangan sekali-kali guna `--set-path=/` atau `tailscale serve --bg <url>` tanpa `--https=` dan `--set-path`: ia boleh menimpa laluan `/` aplikasi lain.

Kemudian dalam `.env`: `APP_URL=https://rpi4b.<tailnet>.ts.net/ghiras` → `php8.6 artisan config:cache`, dan buka `https://rpi4b.<tailnet>.ts.net/ghiras/`.

**Senarai semak keselamatan sebelum dibuka kepada awam:**

- [ ] `APP_ENV=production` dan `APP_DEBUG=false`
- [ ] `GHIRAS_ALLOW_REGISTRATION=false` (lalai dalam production): orang awam tidak boleh mendaftar keluarga sendiri. Tambah keluarga melalui halaman Pentadbir → **Tambah keluarga** (atau `php8.6 artisan ghiras:family emel@contoh.my`)
- [ ] Akaun pentadbir telah dicipta (halaman `/pasang` tertutup secara automatik selepas itu)
- [ ] Kata laluan ibu bapa kuat; PIN anak tidak mudah diteka (bukan 1234)
- [ ] Data demo tidak dicipta pada pemasangan sebenar
- [ ] Sandaran pangkalan data dijadualkan

Ghiras mengehadkan cubaan log masuk: 5 cubaan gagal bagi satu akaun/PIN dikunci 15 minit, dan setiap alamat IP dihadkan 20 cubaan seminit.

**Terlupa kata laluan?** Pentadbir boleh menetapkan kata laluan sementara untuk ibu bapa di halaman Pentadbir → **Kata laluan ibu bapa**; pemiliknya diminta menukarnya selepas log masuk. Jika kata laluan pentadbir sendiri terlupa: `php8.6 artisan ghiras:admin emel.pentadbir@contoh.my` (akan minta kata laluan baharu).

Untuk menutup akses awam Ghiras sahaja: `sudo tailscale funnel --https=443 --set-path=/ghiras off`.

## 7. Kemaskini selepas ini

Setiap kali kod baharu ditolak ke GitHub:

```bash
cd /var/www/ghiras && bash deploy/update.sh
```

Skrip ini: mod penyelenggaraan → `git pull` → `composer install` → migrasi & data asas → cache → aktif semula.

## 7a. Notifikasi dan peringatan malam

Notifikasi memerlukan alamat **HTTPS** (langkah 6a atau 6b) dan sambungan internet pada Pi. Kunci notifikasi dijana sendiri; tiada tetapan diperlukan. Setiap ahli keluarga menghidupkannya pada telefon masing-masing:

- Ibu bapa: **Tetapan → Notifikasi pada telefon ini**. Anak: **Saya → Notifikasi pada telefon ini**.
- iPhone/iPad: pasang Ghiras di skrin utama dahulu (Safari → Kongsi → *Add to Home Screen*), kemudian buka dari ikon itu.

**Peringatan malam** memerlukan jadual automatik (cron). Pasang sekali sahaja, sebagai pengguna anda sendiri. Arahan ini mengekalkan jadual lain yang sedia ada:

```bash
(crontab -l 2>/dev/null | grep -v 'ghiras:ingatan'; echo '*/5 * * * * cd /var/www/ghiras && /usr/bin/php8.6 artisan ghiras:ingatan >/dev/null 2>&1') | crontab -
crontab -l        # pastikan jadual lain masih ada
```

Pada hosting cPanel: **Cron Jobs → setiap 5 minit** → `php /home/<akaun>/<folder>/artisan ghiras:ingatan`.

Jangan tukar `APP_KEY` selepas ini: kunci notifikasi disulitkan dengannya, dan setiap telefon perlu mendaftar semula jika ia berubah.

## 8. Data demo (pilihan, untuk mencuba)

```bash
php8.6 artisan ghiras:demo
```

Mencipta "Keluarga Demo" dengan 4 anak dan sejarah 30 hari:
ibu bapa `demo@ghiras.test` / `demo1234`; anak `abdullah`, `aisyah`, `umar`, `maryam` dengan PIN `1234`.

## Sandaran

```bash
mariadb-dump -u ghiras -p ghiras | gzip > ~/ghiras-$(date +%F).sql.gz
```

## Menyelesaikan masalah

| Gejala | Semak |
|---|---|
| Notis percubaan tidak sampai | `grep Notifikasi storage/logs/laravel.log`; pastikan Pi ada internet dan alamat ialah https |
| 502 Bad Gateway | `sudo systemctl status php8.6-fpm`, soket `/run/php/php8.6-fpm-ghiras.sock` wujud |
| 500 Server Error | `tail -50 storage/logs/laravel.log` dan `/var/log/php8.6-fpm-ghiras.log` |
| Permission denied pada storage | ulang arahan `setfacl` di langkah 3 |
| Laman lama/SPPSM terjejas | `sudo nginx -t`; buang pautan `/etc/nginx/sites-enabled/ghiras` dan muat semula Nginx untuk kembali kepada keadaan asal |
