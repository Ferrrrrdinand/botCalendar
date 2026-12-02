# Personal AI Secretary Bot (Telegram + Rule-Based NLP PHP)

Sistem **Personal AI Secretary** berbasis Telegram Bot yang dibangun dengan **PHP 8.2+** dan **MySQL 8+** untuk mengelola jadwal, agenda, kegiatan, pengingat, deteksi bentrok, serta sinkronisasi **Google Calendar API (OAuth 2.0)**.

Seluruh pemrosesan bahasa manusia dilakukan **100% secara lokal** menggunakan **Rule-Based Natural Language Processing (NLP)** — **tanpa** Gemini API, OpenAI/ChatGPT API, atau layanan LLM/NLP eksternal lainnya.

---

## Fitur Utama

1. **Rule-Based NLP Engine (Bahasa Indonesia)**
   - **Text Normalization** (`src/NLP/TextNormalizer.php`): lowercase untuk analisis, pembersihan karakter, normalisasi variasi waktu (`10.30` -> `10:30`, `pkl.` -> `jam`), sekaligus mempertahankan teks asli untuk judul kegiatan.
   - **Intent Detection** (`src/NLP/IntentDetector.php`): mengenali 13 intent (`CREATE_SCHEDULE`, `READ_SCHEDULE`, `UPDATE_SCHEDULE`, `DELETE_SCHEDULE`, `SEARCH_SCHEDULE`, `CHECK_TODAY`, `CHECK_TOMORROW`, `CHECK_WEEK`, `SET_REMINDER`, `CHECK_CONFLICT`, `CONNECT_GOOGLE`, `SYNC_CALENDAR`, `HELP`).
   - **Entity Extraction** (`src/NLP/EntityExtractor.php`): mengekstrak judul, tanggal, jam mulai, jam selesai, durasi, lokasi, deskripsi/catatan, dan pengaturan pengingat.
   - **Date Parser** (`src/NLP/DateParser.php`): `hari ini`, `besok`, `lusa`, `kemarin`, `minggu depan`, `senin depan`, `akhir pekan`, `awal bulan`, `akhir bulan`, `tanggal 15 desember`, `3 hari lagi`, `2 minggu lagi`, `DD/MM/YYYY`, `YYYY-MM-DD`.
   - **Time Parser** (`src/NLP/TimeParser.php`): `jam 7 pagi`, `jam 2 siang`, `jam 8 malam`, `setengah 8 pagi`, `setengah 9 malam`, `jam 10.30`, `pukul 14:30`, `30 menit lagi`, `2 jam lagi`, rentang waktu, dan durasi.
   - **Synonym Dictionary** (`config/synonyms.php`, `src/NLP/SynonymDictionary.php`): kamus sinonim modular yang mudah diperluas.
   - **Context Manager** (`src/Service/ContextManager.php`, `src/Repository/ContextRepository.php`): menyimpan konteks percakapan multi-turn di MySQL (contoh: *"Besok saya ada rapat"* → Bot: *"Jam berapa rapatnya?"* → *"Jam 10 pagi"*).
2. **Deteksi Jadwal Bentrok** otomatis saat membuat jadwal maupun melalui perintah `"cek bentrok"`.
3. **Google Calendar Integration (OAuth 2.0)** via cURL native (tanpa dependency berat, kompatibel penuh dengan shared hosting & cPanel).
4. **Cron Job Scheduler** untuk mengirim pengingat otomatis tepat waktu (`Asia/Jakarta`) dan membersihkan konteks kedaluwarsa.

---

## Struktur Proyek

```text
├── config/
│   ├── app.php                 # Konfigurasi aplikasi, DB, Telegram, Google
│   └── synonyms.php            # Kamus sinonim bahasa Indonesia (extensible)
├── cron/
│   ├── send-reminders.php      # Cron pengingat Telegram & cleanup context
│   └── sync-calendar.php       # Cron sinkronisasi ulang Google Calendar
├── database/
│   └── schema.sql              # Skema MySQL 8+ (7 tabel)
├── public/
│   ├── .htaccess               # Proteksi file sensitif
│   ├── webhook.php             # Endpoint Telegram Webhook
│   ├── oauth-callback.php      # Endpoint Google OAuth 2.0 Callback
│   └── setup-webhook.php       # Utilitas registrasi webhook Telegram
├── src/
│   ├── Container.php
│   ├── Database/Connection.php
│   ├── NLP/
│   │   ├── DateParser.php
│   │   ├── EntityExtractor.php
│   │   ├── IntentDetector.php
│   │   ├── NlpEngine.php
│   │   ├── SynonymDictionary.php
│   │   ├── TextNormalizer.php
│   │   └── TimeParser.php
│   ├── Repository/
│   │   ├── ContextRepository.php
│   │   ├── GoogleTokenRepository.php
│   │   ├── ReminderRepository.php
│   │   ├── ScheduleRepository.php
│   │   └── UserRepository.php
│   └── Service/
│       ├── ContextManager.php
│       ├── GoogleCalendarService.php
│       ├── SecretaryService.php
│       └── TelegramClient.php
├── tests/
│   └── run_tests.php           # Unit test Rule-Based NLP Engine
├── .env.example
├── .htaccess
├── bootstrap.php               # Autoloader (Composer + fallback PSR-4)
└── composer.json
```

---

## Panduan Instalasi (Shared Hosting & cPanel)

### 1. Upload & Autoloading
1. Upload seluruh folder proyek ke direktori di luar `public_html` (misal `/home/username/ai-secretary-bot`), atau arahkan subdomain ke folder `public/`.
2. *(Opsional)* Jika akses SSH tersedia, jalankan:
   ```bash
   composer dump-autoload -o
   ```
   *(Jika shared hosting tidak memiliki Composer, `bootstrap.php` sudah menyediakan PSR-4 autoloader bawaan sehingga aplikasi tetap berjalan tanpa folder `vendor/`).*

### 2. Konfigurasi Database MySQL 8+
1. Buat database dan user MySQL di **cPanel → MySQL Databases**.
2. Import file `database/schema.sql` melalui **phpMyAdmin**.

### 3. Konfigurasi `.env`
Salin `.env.example` menjadi `.env` dan isi nilainya:
- `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
- `TELEGRAM_BOT_TOKEN` (dari `@BotFather`)
- `TELEGRAM_WEBHOOK_SECRET` (string acak rahasia)
- `APP_BASE_URL` (contoh: `https://domainanda.com/secretary-bot/public`)
- `SETUP_SECRET_KEY` (string acak untuk mengamankan `setup-webhook.php`)
- `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` (dari Google Cloud Console)

### 4. Setup Google OAuth 2.0 & Calendar API
1. Buka **Google Cloud Console** → aktifkan **Google Calendar API**.
2. Buat **OAuth 2.0 Client ID** (tipe *Web Application*).
3. Tambahkan **Authorized redirect URI**:
   `https://domainanda.com/secretary-bot/public/oauth-callback.php`

### 5. Daftarkan Telegram Webhook
Buka URL berikut di browser sekali saja:
```text
https://domainanda.com/secretary-bot/public/setup-webhook.php?key=SETUP_SECRET_KEY_ANDA
```

### 6. Setup Cron Job di cPanel
Di **cPanel → Cron Jobs**, tambahkan:
- **Setiap menit** (`* * * * *`):
  ```bash
  /usr/local/bin/php /home/username/ai-secretary-bot/cron/send-reminders.php >/dev/null 2>&1
  ```
- **Setiap 15 menit** (`*/15 * * * *`):
  ```bash
  /usr/local/bin/php /home/username/ai-secretary-bot/cron/sync-calendar.php >/dev/null 2>&1
  ```

---

## Contoh Penggunaan di Telegram

- **Membuat jadwal lengkap:**
  `Buat jadwal Meeting Evaluasi Q4 besok jam 2 siang selama 2 jam di Ruang Garuda ingatkan 30 menit sebelumnya catatan: bawa laporan`
- **Multi-turn Context:**
  - User: `Besok saya ada rapat`
  - Bot: `Jam berapa rapat?`
  - User: `Jam 10 pagi`
- **Cek jadwal:**
  - `Hari ini ada jadwal apa saja?`
  - `Cek jadwal besok`
  - `Lihat jadwal minggu depan`
- **Ubah / Hapus / Cari / Bentrok:**
  - `Ubah rapat evaluasi jadi lusa jam 15:00`
  - `Hapus jadwal rapat evaluasi`
  - `Cari jadwal meeting`
  - `Cek bentrok hari ini`
- **Google Calendar:**
  - `/connect` atau `Hubungkan Google Calendar`
  - `/sync` atau `Sinkronkan kalender`

---

## Menjalankan Unit Test Lokal

```bash
php tests/run_tests.php
```
