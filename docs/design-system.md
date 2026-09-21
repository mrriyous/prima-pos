# Sistem Desain PrimaPOS

## Sumber aturan

Token warna dan kelas tata letak global berada di `resources/css/app.css`. Komponen interaktif berada di `resources/js/components/ui`. Perubahan visual umum harus dilakukan pada dua tempat tersebut agar seluruh modul lama dan baru tetap konsisten.

## Identitas

- Primary: Emerald 600 (`#059669`)
- Primary hover: Emerald 700 (`#047857`)
- Sidebar: deep emerald ink (`#0b1f1a`) menuju emerald gelap
- Background: putih kehijauan yang sangat lembut
- Font: Onest

Gunakan token semantik `primary`, `accent`, `ring`, dan `sidebar-*`. Hindari warna biru sebagai aksen merek.

## Tata letak

- `app-page`: container halaman authenticated.
- `app-page-header`: header halaman dengan ritme vertikal standar.
- `app-page-title`: judul utama halaman.
- `app-card`, `app-card-header`, `app-card-body`: struktur panel.
- `app-form-stack`, `app-form-field`: spacing form.

Input dan select memiliki tinggi 44px. Gunakan komponen UI proyek agar hover, focus, disabled, validation, dan dark mode diterapkan otomatis.

Semua nominal uang yang dapat diedit harus memakai `CurrencyInput`. Default-nya adalah IDR tanpa desimal (`Rp`, pemisah ribuan titik), sedangkan nilai `v-model` tetap berupa angka untuk dikirim ke API.

Semua pilihan tanggal memakai primitive bersama di `components/ui/date-picker`: `DatePicker`, `DateRangePicker`, `MonthPicker`, atau `WeekPicker`. Kalender menggunakan Bahasa Indonesia, format tampilan `dd/MM/yyyy`, tema emerald, dan menghasilkan nilai tanggal `yyyy-MM-dd` untuk API.
