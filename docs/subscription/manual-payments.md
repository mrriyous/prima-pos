# Pembayaran langganan manual

Metode baru: transfer BCA 5325068083 a.n. Alfi Syahri. Checkout tidak membuat tautan Mayar. Riwayat dan webhook Mayar lama dipertahankan untuk rekonsiliasi transaksi lama.

## Kontrak

- POST `/settings/subscription`: membuat/menggunakan kembali tagihan sesuai penawaran; tidak mengaktifkan paket.
- POST `/settings/subscription/purchase/{transactionNumber}/pay`: multipart `sender_name` (wajib, maksimal 150 karakter), `proof` (JPG/PNG/PDF maksimal 5 MB). Bukti tersimpan di disk local privat. Status pembayaran `under_review`; status tagihan tetap `pending`.
- GET `/settings/subscription/purchase/{transactionNumber}/proof`: unduhan privat, hanya pengelola bisnis pemilik tagihan.
- Bukti yang sedang diverifikasi atau tagihan lunas tidak dapat dikirim ulang. Bukti ditolak dapat diganti; bukti sebelumnya dipertahankan untuk audit.
- Penolakan wajib beralasan, ditampilkan pada halaman tagihan. Persetujuan atomik dan idempoten.

## Operator server

Jalankan migrasi sebelum memakai fitur. Tidak ada akses persetujuan untuk admin toko.

1. `php artisan subscriptions:review` menampilkan antrean, nominal, nama pengirim, dan lokasi bukti pada disk privat (`storage/app/private`). Buka bukti melalui akses server yang berwenang.
2. Cocokkan nominal, pengirim, rekening tujuan, dan tanggal dengan mutasi BCA. Bukti unggahan saja bukan konfirmasi dana masuk.
3. Setujui: `php artisan subscriptions:review NOMOR_TAGIHAN --approve --operator="Nama operator" --note="Referensi mutasi bank"`.
4. Tolak: `php artisan subscriptions:review NOMOR_TAGIHAN --reject --operator="Nama operator" --note="Alasan yang dapat ditindaklanjuti pelanggan"`.

Penambahan POS hanya disetujui jika kapasitas asal dan periode masih sesuai tagihan serta belum berakhir. Jika berubah, operator harus menyelesaikan penyesuaian/pengembalian dana dan menolak bukti lama sebelum pelanggan membuat tagihan baru. Aktivasi yang bertabrakan dengan paket aktif juga ditolak untuk mencegah pembayaran ganda mengubah kapasitas.
