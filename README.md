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

Pemeriksaan lengkap:

```sh
composer ci:check
```
