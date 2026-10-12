# PrimaPOS

Aplikasi point-of-sale berbasis Laravel dan Vue.

## Pengembangan lokal

Prasyarat: PHP 8.3+, Composer, dan Node.js 22+.

```sh
composer setup
php artisan pos:install
composer run dev
```

Buka `http://localhost:8000`.

`composer setup` memasang dependensi, membuat `.env`, generate `APP_KEY`, membuat database SQLite, dan menjalankan migrasi. `composer run dev` menjalankan server Laravel, antrian, log, dan Vite.

Isi `POS_ADMIN_PASSWORD` (minimal 12 karakter) pada `.env` sebelum `php artisan pos:install`.

## Server lokal dengan Docker (Windows)

Prasyarat di server: Docker Desktop (backend WSL2, aktifkan "Start Docker Desktop when you sign in") dan Git. Kode di-mount langsung ke container, jadi tidak ada build image.

Pemasangan pertama (PowerShell, di folder proyek):

```powershell
git clone <url-repo> prima-pos
cd prima-pos
copy .env.docker.example .env
# Isi APP_URL (IP tetap server), DB_PASSWORD, dan DB_ROOT_PASSWORD di .env
docker compose run --rm setup
docker compose run --rm setup php artisan key:generate --force
docker compose up -d
docker compose exec -u docker app php artisan user:create
```

`user:create` menanyakan data pemilik serta bisnis dan lokasi pertama, lalu membuat bisnis dengan langganan aktif 2 Mesin POS (ubah dengan `--seats=3`). Buka `APP_URL` di browser dan masuk dengan email dan kata sandi tersebut.

Update:

```powershell
git pull
docker compose run --rm setup
docker compose up -d
docker compose restart app scheduler queue
```

Container `app` menjalankan migrasi, `storage:link`, dan `optimize` setiap start. `scheduler` menjalankan `schedule:work` (pengganti cron, termasuk `sales:process-stock` tiap menit), dan `queue` menjalankan `queue:work`.

Perintah harian:

- Status: `docker compose ps`
- Log scheduler: `docker compose logs -f scheduler`
- Artisan: `docker compose exec -u docker app php artisan <perintah>`
- Setelah mengubah `.env`: `docker compose restart app scheduler queue`

Pemeriksaan lengkap:

```sh
composer ci:check
```
