# Panduan Production Deployment VPS — TomSkyShop (`VPS Murah` 1 GB RAM + QRIS ShopeePay)

Panduan operasional langkah demi langkah untuk menjalankan **TomSkyShop** di VPS Anda:
- **Server IP Publik:** `185.205.222.51` *(sudah terdaftar di Whitelist IP Digiflazz)*
- **Akses SSH:** `ssh -p 20107 root@185.205.222.51`
- **Spesifikasi:** `1 vCPU | 1 GB RAM (+ 3 GB Swap otomatis) | 20 GB NVMe`
- **Metode Pembayaran Aktif:** **QRIS ShopeePay Partner** *(DANA Sandbox, rekening dummy, & Simulator otomatis disembunyikan)*

---

## 1. Push Kode Terbaru dari Komputer Lokal ke GitHub

Sebelum masuk ke VPS, pastikan seluruh perubahan terbaru di folder lokal ini sudah di-commit dan di-push ke repository GitHub Anda (file rahasia `.env` lokal tidak akan ikut ter-upload karena sudah dilindungi `.gitignore`):

```bash
git add .
git commit -m "chore: setup production VPS 1GB deployment and enable QRIS-only checkout"
git push origin main
```

---

### Deploy Preview Netlify

Netlify hanya menjalankan proxy ke VPS dan menerbitkan `netlify-public`; aplikasi Laravel dan kredensialnya tetap berada di VPS. Pertahankan override kosong untuk `DB_PASSWORD`, `MAIL_PASSWORD`, dan `REDIS_PASSWORD` di bagian `[build.environment]` pada `netlify.toml`. Proxy tidak memakai variabel tersebut, dan nilai kosong mencegah pemindaian Netlify mencocokkan nilainya dengan isi repositori tanpa menonaktifkan pemindaian rahasia.

Netlify membaca konfigurasi dari commit yang dibangun. Setelah perubahan `netlify.toml` masuk ke `main`, sinkronkan `develop` dengan `main` sebelum membuka Deploy Preview baru. Jika build proxy berhasil tetapi deploy berhenti dengan kode 2, periksa bagian pemindaian rahasia pada log sebelum mengubah perintah build.

## 2. Login SSH & Instalasi Otomatis di VPS (1 Perintah)

1. Buka PowerShell / Terminal di komputer Anda, lalu login ke VPS menggunakan port SSH `20107`:
   ```bash
   ssh -p 20107 root@185.205.222.51
   ```
   *(Masukkan password `root` dari dashboard VPS Murah).*

2. Clone repository GitHub Anda ke `/var/www/tomskyshop`:
   ```bash
   git clone <URL_GIT_REPO_ANDA> /var/www/tomskyshop
   cd /var/www/tomskyshop
   ```
   *(Catatan: Jika repository GitHub Anda bersifat **Private**, buat Personal Access Token / Deploy Key terlebih dahulu di GitHub).*

3. Jalankan skrip auto-provisioning (ganti `domain-anda.com` dengan nama domain Anda):
   ```bash
   sudo DOMAIN=domain-anda.com RUN_SEED=true bash deploy/setup-ubuntu24.sh
   ```

Apa saja yang otomatis dikerjakan skrip ini untuk VPS `1 GB RAM` Anda?
- Mengatur timezone `Asia/Jakarta` + sinkronisasi jam NTP.
- Membuat **Swap 3 GB** (`/swapfile`) agar build React 19 / Vite berjalan mulus di RAM 1 GB tanpa OOM.
- Men-tuning hemat memori pada **PHP 8.3-FPM** (`ondemand`), **PostgreSQL 16** (`128MB`), dan **Redis** (`64MB`) sehingga seluruh stack hanya memakai ~450 MB RAM saat idle.
- Mengamankan **UFW Firewall** dengan tetap mengizinkan port SSH `22` & `20107` serta port web `80` & `443` (menutup port `3002`, `5432`, dan `6379` dari luar).
- Memasang `shopeepay-detector` (`127.0.0.1:3002`), Supervisor worker, Cron scheduler tiap 1 menit (`shopeepay:check-payments` & `digiflazz:sync-ml`), serta mengaktifkan metode bayar **QRIS ShopeePay saja**.

---

## 3. Menghubungkan Domain di Panel `VPS Murah` (`Port Forwarding & Domain`)

Karena VPS ini menggunakan sistem routing domain dari panel `my.vpsmurah.co.id` (terlihat pada catatan *"Port tambahan & domain website diatur di panel Port Forwarding & Domain"* di bawah perintah SSH):

1. Buka dashboard **`my.vpsmurah.co.id` $\rightarrow$ klik menu kiri `🌐 Domain`** (atau klik tautan biru **`Port Forwarding & Domain`** pada halaman detail VPS Anda).
2. Tambahkan domain website Anda (misal `domain-anda.com`) dan arahkan target ke VPS ini pada **Port Internal `80`** (Nginx di dalam VPS Anda sudah mendengarkan port `80`).
3. Ikuti instruksi DNS (A Record / CNAME ke `185.205.222.51`) yang ditampilkan oleh panel `Domain` VPS Murah atau melalui Cloudflare DNS Anda:
   - **Jika memakai Cloudflare Proxy (Awan Oranye ON):**
     Buka **Security $\rightarrow$ WAF $\rightarrow$ Custom rules $\rightarrow$ Create rule** agar webhook Digiflazz tidak diblokir *Bot Fight Mode*:
     - **When incoming requests match:** `URI Path` `starts with` `/api/v1/digiflazz/webhook`
     - **Action:** `Skip` (centang semua komponen Bot Fight Mode / Managed Rules).

---

## 4. Membuat Akun Admin Produksi

Jalankan perintah berikut di terminal SSH VPS untuk membuat akun login Admin Anda (ganti email dan password sesuai keinginan):

```bash
cd /var/www/tomskyshop
sudo -u www-data php artisan tinker --execute="\App\Models\User::updateOrCreate(['email' => 'admin@domain-anda.com'], ['name' => 'Owner TomSkyShop', 'password' => bcrypt('GANTI_PASSWORD_KUAT_ANDA'), 'role' => 'admin', 'is_active' => true]);"
```

---

## 5. Mengisi Kredensial Digiflazz & QRIS ShopeePay Partner

### A. Kredensial Digiflazz Production & Sync Katalog Mobile Legends
1. Buka file `.env` produksi di VPS:
   ```bash
   sudo nano /var/www/tomskyshop/.env
   ```
2. Isi kredensial Digiflazz Production Anda (IP `185.205.222.51` sudah Anda whitelist di Digiflazz):
   ```env
   DIGIFLAZZ_USERNAME=username_digiflazz_anda
   DIGIFLAZZ_API_KEY=production_api_key_anda
   DIGIFLAZZ_TESTING=false
   DIGIFLAZZ_CHECK_TESTING=false
   DIGIFLAZZ_WEBHOOK_SECRET=secret_webhook_opsional
   PAYMENT_GATEWAY_SIMULATOR=false
   ```
   Simpan file (`Ctrl+O`, `Enter`, `Ctrl+X`).
3. Terapkan konfigurasi & langsung tarik seluruh produk/harga asli Mobile Legends (beserta SKU Cek Nickname otomatis) dari Digiflazz:
   ```bash
   cd /var/www/tomskyshop
   sudo -u www-data php artisan optimize
   sudo -u www-data php artisan digiflazz:sync-ml --margin=10
   ```
   *(Ubah `--margin=10` sesuai persentase margin keuntungan yang Anda inginkan; jadwal otomatis setiap 5 menit juga sudah berjalan).*

### B. Setting QRIS Statis & Token ShopeePay Partner
1. Buka browser dan login ke `https://domain-anda.com/login` menggunakan akun Admin yang dibuat pada Langkah 4.
2. Masuk ke menu **Admin $\rightarrow$ QRIS ShopeePay (`/admin/qris`)**.
3. **Upload Gambar QRIS Statis** toko ShopeePay Partner Anda (sistem otomatis membaca kode `000201...` dan nama merchant).
4. Ambil **`X-Merchant-Token`** (`B:...`) dari `https://partner.shopee.co.id` (Tab Network browser $\rightarrow$ `get-transaction-list` $\rightarrow$ Request Headers `X-Merchant-Token`), tempel di kolom Token, lalu klik **Uji Token** untuk menyalin `Merchant ID` dan `Store ID` toko Anda.
5. Klik **Simpan Konfigurasi**.
   - *(Opsional: Jika ingin memakai daemon Node.js `/opt/shopeepay-detector` selain Direct Mode Laravel, isi juga token/merchantId/storeId yang sama ke `/opt/shopeepay-detector/.env` lalu `sudo systemctl restart shopeepay-detector`)*.

---

## 6. Uji Transaksi Live Pertama & Perintah Maintenance

1. Buat akun pembeli biasa (atau gunakan akun lain), buka **Mobile Legends**, masukkan **User ID & Zone ID** untuk cek Nickname, pilih paket nominal terkecil (misal 5 Diamond), lalu lanjut ke **Checkout**.
2. Pastikan di halaman Checkout **hanya tampil metode `QRIS (ShopeePay / Semua E-Wallet & M-Banking)`** dan di halaman pembayaran **tidak ada tombol Simulator / DANA Sandbox**.
3. Scan QRIS Dinamis yang muncul dari aplikasi bank/e-wallet $\rightarrow$ dalam 4–10 detik pembayaran otomatis terdeteksi Lunar, saldo Digiflazz terpotong, dan Diamond langsung masuk ke akun game!

### Perintah Update & Monitoring Harian
- **Update kode terbaru dari GitHub:** `sudo bash /var/www/tomskyshop/deploy/deploy.sh`
- **Cek pemakaian RAM & Swap (1 GB VPS):** `free -h`
- **Cek pemakaian Disk NVMe (20 GB):** `df -h`
- **Cek Log Laravel:** `tail -f /var/www/tomskyshop/storage/logs/laravel-*.log`
- **Cek Token ShopeePay Partner:** `cd /var/www/tomskyshop && sudo -u www-data php artisan shopeepay:cek-token`
- **Backup Database PostgreSQL:** `sudo -u postgres pg_dump tomskyshop | gzip > ~/backup-tomskyshop-$(date +%F).sql.gz`

### Cara Mengaktifkan Kembali DANA di Masa Depan
Apabila suatu saat akun **DANA Business Production** Anda sudah disetujui dan kunci RSA Production sudah diisi di `.env`, cukup aktifkan kembali lewat satu perintah:
```bash
cd /var/www/tomskyshop
sudo -u www-data php artisan tinker --execute="\App\Models\PaymentMethod::where('code', 'dana')->update(['is_active' => true]);"
```
