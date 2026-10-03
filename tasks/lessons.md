# Project Lessons

- Kartu dan tile harus tampil datar dengan border tanpa shadow, termasuk saat hover. Shadow hanya untuk layer sementara yang benar-benar mengambang seperti dropdown, popover, dialog, atau sticky overlay.
- Jangan menambahkan titik warna dekoratif di depan label status atau di dalam status pill. Warna latar, border, dan teks status sudah cukup; pertahankan dot hanya bila memiliki fungsi struktural yang berbeda, seperti penanda timeline atau indikator error tanpa label.
- Prefer the latest stable Laravel framework and compatible frontend dependencies when creating this project; mirror Aturya's architecture and conventions without copying its older dependency lockfile.
- Gunakan Bahasa Indonesia sebagai bahasa utama antarmuka. Pertahankan istilah retail/teknis yang sudah umum seperti POS, passkey, dan 2FA bila terjemahannya justru kurang jelas.
- Landing page harus sederhana dan berfokus pada kasir serta tombol masuk. Login cukup satu form di tengah tanpa panel samping atau autentikasi passkey.
- Fitur domain POS harus mengikuti pola teknis Aturya: controller tipis, logika bisnis di service, response melalui Resource, request validation terpisah, API client frontend, activity log untuk perubahan penting, dan soft delete untuk data operasional maupun pengguna.
- Sistem visual POS harus mengikuti spacing, primitive input/button, dan pola sidebar Aturya, tetapi menggunakan emerald sebagai warna utama. Simpan aturan lintas halaman dalam token dan kelas global `resources/css/app.css`, lalu dokumentasikan konvensinya di `AGENTS.md` agar fitur berikutnya tidak memakai styling ad hoc.
- Header Admin/Manager hanya breadcrumbs dan status toko (Toko buka). Jangan taruh operator, mesin POS, durasi Shift, saldo kas, atau tautan Laporan Shift di header setiap halaman; konteks itu ada di Dashboard, halaman Shift, dan header kasir. Header kasir adalah toolbar mesin: logo, tab teks (Transaksi / Riwayat / Shift) dengan garis aktif, lalu strip status kanan berkolom berlabel Mesin / Mulai / Durasi / Kasir. Jangan pill tray, chip status, ikon di setiap tab, atau avatar. Interface kasir mengikuti pola referensi dua area: workspace produk/keranjang dan ringkasan pembayaran yang selalu mudah dijangkau.
- Semua input nominal uang harus memakai primitive `CurrencyInput` seperti Aturya: format/mask diterapkan saat mengetik, tampilan IDR memakai pemisah ribuan Indonesia, dan model tetap menyimpan nilai numerik untuk API.
- Operator Kasir boleh memberikan diskon manual per item maupun per struk langsung dari action dock POS. Dukung nominal dan persentase, jadikan alasan diskon opsional, simpan rincian item/struk sebagai snapshot audit, dan jangan pernah membiarkan diskon membuat subtotal item atau total transaksi negatif.
- Semua aksi klik pada halaman fitur harus memakai primitive `<Button>`, bukan elemen `<button>` native. Aksi hapus, kosongkan, atau destruktif lain memakai tombol ber-border (`variant="outline"`) dengan warna destructive yang jelas; bila tombol memiliki icon tile/wrapper, border, background, dan warna ikonnya juga wajib mengikuti warna destructive, bukan mempertahankan aksen primary.
- Action dock POS harus menyatu dengan design system PrimaPOS: gunakan surface `bg-card`, border, `rounded-xl`, shadow yang wajar, dan variant Button standar; jangan gunakan glassmorphism, backdrop blur, gradient transparan, atau icon tile dekoratif. Pilihan aktif harus sangat jelas melalui border primary, background accent, ring, dan check indicator. Saat panel diskon item dibuka, pilih item terakhir di keranjang secara default dan pastikan item itu terlihat di daftar.
- Gunakan istilah `Hold` dan `Recall` pada antarmuka POS. Transaksi Hold adalah draft operasional, bukan penjualan: simpan state keranjang lengkap dalam JSON pada model terpisah, jangan membuat nomor struk atau pergerakan stok, dan pertahankan row yang sudah di-Recall beserta status dan waktunya untuk audit.
- Baris keranjang POS memprioritaskan identitas produk, satuan, kuantitas, harga, dan diskon; jangan tampilkan stok di setiap baris. Tampilkan singkatan satuan—bukan nama lengkapnya—sebagai badge ber-background. Diskon memakai warna destructive merah dengan susunan ikon tag, label `Diskon`, persentase bila ada, lalu nominal rupiah yang selalu tampil. Terapkan pola persentase dan nominal yang sama pada diskon struk; jangan memakai hijau untuk nilai potongan.
- Snapshot `sale_items` menyimpan `discount_percentage` nullable dan `discount_amount` khusus diskon item untuk kedua mode diskon; simpan gabungan diskon item dan alokasi diskon struk pada `total_discount_amount` agar makna kolom tidak ambigu. Snapshot `sales` menyimpan `receipt_discount_percentage` nullable bersama `receipt_discount_amount`.
- Semua input tanggal harus memakai keluarga date picker bersama seperti Aturya (`DatePicker`, `DateRangePicker`, `MonthPicker`, `WeekPicker`), dengan locale Indonesia, tema emerald, dan nilai model `yyyy-MM-dd`; hindari input tanggal native atau kalender ad hoc di halaman fitur.
- Pengaturan akun tidak memakai halaman profil self-service. `settings/profile` diarahkan ke hub `/settings`; Admin masuk ke `settings/business`, staf lain ke `settings/security`. Data nama/email/telepon staf diubah lewat manajemen Tim, bukan dari menu Pengaturan.
- Teks footer struk diatur di `/settings/receipt` dengan pratinjau thermal; identitas toko (nama/alamat/telepon) diubah di informasi bisnis. Kode lokasi hanya di dialog lokasi, karena itu awalan struk kasir per outlet. Jangan menduplikasi field identitas di halaman Struk, dan jangan taruh tautan "Atur struk" di dalam form Bisnis—nav Struk sudah cukup.
- Tema aplikasi hanya terang. Jangan menghidupkan class `dark`, jangan mengikuti `prefers-color-scheme`, dan jangan menampilkan pengaturan tampilan.
- Layar kasir harus memprioritaskan transaksi aktif, bukan katalog produk: tampilkan sebanyak mungkin baris keranjang, gunakan header ringkas, dan pertahankan ringkasan pembayaran di kanan. Barcode scanner diperlakukan sebagai input keyboard yang mengirim barcode lalu Enter; jangan bergantung pada shortcut fokus seperti F2 atau tile produk besar.
- Integrasi barcode kasir harus memakai buffer global dari setiap event `keyup`: simpan karakter printable, proses buffer saat tombol Enter/newline diterima, cari barcode/SKU produk, lalu kosongkan buffer. Jangan menggantungkan pembacaan scanner pada fokus field pencarian.
- Pencarian manual produk di kasir harus memakai debounce dan menampilkan status loading selama menunggu hasil. Hasil pencarian harus tertutup saat klik di luar panel atau tombol Escape, dan query yang tertinggal harus dikosongkan agar scan berikutnya tidak tercampur. Kegagalan scan barcode harus tampil sebagai alert danger yang jelas di bagian top-center, bukan di tengah layar atau sebagai toast kecil di sudut.
- Dropdown hasil pencarian Flutter harus dirender melalui `OverlayPortal`/overlay route yang ditambatkan ke field pencarian. Jangan menaruh dropdown `Positioned` di dalam `Stack` lokal pada `Column`, karena kartu keranjang yang dilukis setelahnya akan menutupi hasil meskipun dropdown memakai elevation.
- Stok harus dicatat dalam satuan dasar per lokasi melalui ledger inventori yang tidak berubah. Setiap penerimaan wajib merekam jumlah dan harga modal dari satuan pembelian, memperbarui moving average cost (MAV), lalu penjualan menyimpan snapshot modal dan laba agar laporan historis tidak berubah ketika modal berikutnya berubah.
- Setelah mengubah konfigurasi atau entrypoint frontend, verifikasi HTML aplikasi yang benar melalui server lokal dan pastikan `public/hot` memakai alamat browser-safe (`127.0.0.1` atau `localhost`), bukan wildcard IPv6 `[::]`; build/test yang lolos tidak membuktikan dev server dapat memuat aset di browser.
- Jangan mengunci host Vite/HMR ke loopback bila aplikasi perlu diuji dari perangkat lain. Bind server ke `0.0.0.0`, tetapi pisahkan alamat yang diiklankan melalui `VITE_DEV_HOST`, lalu verifikasi HTML memakai alamat LAN yang benar agar CSS, JavaScript, font, dan HMR dapat dijangkau perangkat klien.
- Saat Vite memakai origin berbeda dari Laravel di jaringan lokal, uji respons aset dengan header `Origin` halaman sebenarnya. CORS harus mengizinkan origin Laravel (termasuk port), karena JavaScript yang diblokir membuat form Inertia jatuh ke native POST tanpa header CSRF dan terlihat sebagai error 419.
- Saat pengguna meminta memahami PrimaPOS, jangan mengulang dasar Laravel yang sudah mereka kuasai. Fokus pada batas produk, alur operasional retail, invariant bisnis, hubungan data, keputusan desain, dan alasan komersial di balik implementasi.
- Dalam domain produk ini, terminal POS yang dilisensikan disebut `PosMachine` dalam kode dan "Mesin POS" pada antarmuka. Pengguna yang menjalankannya disebut `Operator`/`Petugas`, dan Shift menghubungkan operator dengan mesin POS untuk satu periode kerja. Jangan memakai istilah `CashRegister` atau `Cashier` untuk terminal maupun menyebut akun staf sebagai mesin POS. Jangan memakai ejaan "sif"; teks antarmuka memakai "Shift". Tombol dan peringatan cukup singkat, misalnya "Buka Shift", bukan kalimat bertele-tele seperti "sebelum menerima pembayaran".
- Jangan mematangkan distribusi offline, installer lintas platform, Docker, image export/import, atau tooling operasional sebelum alur produk inti stabil. Selama fase pengembangan, jalankan aplikasi secara native dengan `composer setup` lalu `composer run dev`, memakai SQLite lokal. Image Docker yang `COPY` source dan `npm run build` memaksa `compose up --build` setiap perubahan; itu bukan alur kerja harian. Jangan mengembalikan container aplikasi hanya untuk menghindari instal PHP/Node sampai packing toko benar-benar dibutuhkan.
- Gunakan satu halaman `/login` untuk Admin dan Kasir. Keduanya masuk dengan username dan kata sandi; Kasir juga memilih nomor PosMachine sebagai konteks operasional, bukan sebagai faktor autentikasi. Jangan menghidupkan kembali route atau layout login kasir yang terpisah tanpa kebutuhan bisnis yang jelas.
- Jangan meminta kasir mengetik kode PosMachine. Tampilkan mesin aktif sebagai select, pilih otomatis hanya ketika tepat satu mesin tersedia, dan tetap validasi pilihan di server karena nilai dari browser dapat dimanipulasi.
- Pesan validasi tidak boleh memperlihatkan key internal seperti `validation.regex`. Sediakan terjemahan Indonesia dan pesan domain yang spesifik. Username staf boleh memakai huruf besar/kecil dan angka, tetapi tidak boleh memakai spasi atau simbol; pertahankan kapitalisasi yang dimasukkan dan buat login tidak peka huruf besar/kecil. Field wajib memakai `<Label required>` agar `*` merah muncul dari primitive; jangan mengulang markup asterisk per halaman. Jarak error ke input seragam lewat `InputError` / `.app-form-field`, dan error diletakkan di bawah field yang salah (bukan ditumpuk di luar grid).
- Halaman daftar operasional (staf, penjualan, mesin POS, dan sejenisnya) memakai tabel, pencarian, dan pagination. Jangan menaruh kartu ringkasan peran atau copy pemasaran di atas daftar yang tugasnya mencari dan mengubah data.
- Confirmation dialogs that only ask yes/no use the shared `confirmDialog()` helper and `ConfirmDialogHost` mounted in app layouts. Do not duplicate per-page archive/delete Dialog markup or `window.confirm` for those cases. Keep dedicated dialogs only when the flow needs extra fields (reason, notes, forms).
- Mesin POS tidak memakai toggle aktif/nonaktif: baris yang masih ada di daftar = aktif; Hapus (soft delete) mengeluarkannya dari login. Uniqueness nomor mesin hanya di antara baris yang belum `deleted_at`, supaya kode mesin yang sudah dihapus bisa dipakai ulang.
- Saat batas kursi Mesin POS penuh, sembunyikan tombol Tambah dan tampilkan peringatan di atas daftar; jangan buka dialog create.
- CustomSelect options teleported to `body` must use `pointer-events-auto` and DialogContent must `preventDefault` on outside pointer/interact events targeting `[data-custom-select-dropdown]`. Modal dialogs set `body { pointer-events: none }`, which otherwise makes dropdown options unclickable and can close the dialog on option click.
- Pisahkan tegas akses operasional dari pengelolaan: hanya peran Kasir yang boleh membuka/menutup Shift, mencatat pergerakan kas, membuka POS, dan menyelesaikan penjualan. Manager menangani pengawasan serta retur/pembatalan; Admin mengelola data master, staf, mesin, cabang, dan laporan tanpa menjadi operator kasir. Terapkan batas ini pada gate/server, bukan hanya menyembunyikan menu.
- Dashboard dan header Admin/Manager tidak boleh menampilkan aksi Buka Shift, Tutup Shift, atau Buka kasir. Dashboard menampilkan Shift toko yang sedang berjalan, saldo kas sistem, transaksi Shift, dan tautan ke laporan Shift per tanggal. Header Admin/Manager tidak mengulang detail Shift itu.
- Halaman Shift kasir untuk buka/tutup harus sesingkat antrian: konteks toko dan mesin, satu input kas, satu tombol. Jangan checklist perangkat, pecahan uang, atau wizard panjang. Tutup Shift: hitung tutup, kas sistem, selisih; keterangan hanya jika tidak pas.
- Istilah kas memakai bahasa POS yang sudah dipakai di laporan, bukan percakapan rumah tangga dan bukan jargon audit. Buka Shift: **Saldo awal**. Tutup Shift: **Hitung tutup** vs **Kas sistem**. Jangan "uang di laci", "kas laci", atau "kas fisik".
- Waktu operasional disimpan UTC. Tampilkan dengan offset menit (default 420 / UTC+7) seperti Aturya: parse sebagai UTC lalu `addMinutes`, bukan `setTimezone`. Filter tanggal laporan memakai hari kalender lokal yang dikonversi ke rentang UTC.
- Kategori produk adalah data master, bukan field teks sampingan pada penyimpanan produk. Setiap kategori punya **kode** dan nama. Pilih kategori lewat `CustomSelect` yang dapat dicari, sediakan aksi tambah di footer dropdown, buat kategori melalui modal dan endpoint tersendiri, lalu pilih hasilnya tanpa menghapus isian produk. Jangan menandai kategori pada produk bila tetap opsional.
- Jangan memakai `$table->unique()` atau unique index lain. Soft delete memakai `deleted_at`; unique di database mengunci nilai yang sudah diarsip. Cek uniqueness di service/request hanya untuk baris yang belum dihapus.
- Gunakan domain generik `label_printing`, bukan `barcode_printing`, untuk fitur cetak label. Barcode hanyalah salah satu tipe label; desain model, route, riwayat batch, dan UI harus mendukung beberapa tipe label tanpa mengganti fondasi fitur.
- Jangan menaruh Blade `@if` di dalam tag `<style>`. Cabang layout (A4 vs thermal) membungkus seluruh blok `<style>` supaya CSS tetap valid untuk editor, linter, dan browser. Interpolasi nilai seperti lebar/tinggi mm boleh tetap di dalam CSS.
- Preview label jangan memakai `width: 100%` plus aspect-ratio. Label A4 yang lebih lebar jadi lebih pendek di layar, lalu harga besar menindih SKU. Skala preview dari milimeter fisik, dan sesuaikan ukuran huruf per template (A4 vs thermal).

## 2026-09-21 — Match cross-platform UI against the real reference before polishing

- When recreating an existing web cashier in Flutter, treat the current web page and supplied screenshot as the component specification, not just loose inspiration.
- Verify the exact font, logo asset, spacing, panel widths, borders, card grouping, controls, and responsive behavior before presenting the mobile/tablet UI.
- For search suggestions in a constrained cart layout, render results in an anchored overlay so they cannot be clipped by or appear beneath the cart.

## 2026-09-23 — Confirm dialog must stack above feature modals

- `confirmDialog()` / `ConfirmDialogHost` can open while another Dialog is already open (e.g. Token perangkat → Ganti token). Both used `z-50`, so the confirm overlay darkened the screen under the feature modal and looked like a no-op.
- Keep feature dialogs at `z-50`. Give ConfirmDialogHost overlay and content `z-[100]` via `DialogContent` `overlayClass` / `class` so yes/no confirms always appear above in-page modals.
- Device token generation lives in the Pengaturan tab of `ManagePosMachineModal`, not in a separate Device Token dialog. The row "Buat/Ganti token" button opens that modal on Pengaturan. Copy has only two cases: belum ada token vs sudah ada token; the existing-token case always mentions that replacing closes an open Shift, and the new token is revealed once inline with a Salin button.
- Cabut akses perangkat must not reuse the Hapus mesin `Trash` icon; use `Unplug` (or similar) so owners do not confuse revoke-token with delete-machine.
- Completed Penerimaan Stok documents are immutable: no edit, delete, or cancel. Stock mistakes after complete use Inventory issue/adjust or a new receiving with reason Koreksi stok—never reverse the original document.
- Inbound stock has one UX path only: Penerimaan Stok. Do not revive Inventory “Stok masuk” dialogs or `POST /inventory/receipts`. Inventory (Saldo & mutasi) keeps keluar/opname/ledger; sidebar nests both under Stok.

## 2026-09-26 — Keep POS operations out of the web portal

- The Laravel web portal is management-only. Never expose POS checkout, Hold/Recall, cash movement, or Shift open/close routes, permissions, redirects, or navigation from `routes/web.php` and Inertia pages.
- All cashier operations belong to the installed POS app and must use the device-token and cashier-session protected endpoints in `routes/api.php`. The web portal may show management reporting for sales and Shifts, but cannot act as a cashier terminal.

## 2026-09-26 — Treat Aturya references as structural specifications

- When the user asks for a PrimaPOS screen to be like Aturya, inspect the corresponding Aturya component and mirror its information hierarchy and interaction flow, not only its colors and card styling.
- Subscription purchase uses a large capacity-card selector with a billing-cycle toggle, followed by a separate payment-summary step. Do not present a small generic quantity dialog when this reference is in scope.
- Sidebar navigation uses one clear hierarchy without category subtitles. Group related workflows under concise collapsible parents and preserve the user's open sections.
- When all subscription capacities include the same features, do not repeat the feature list in several near-identical plan cards. Explain the included value once, then make capacity selection a compact control (`1`, `2`, or `Custom`) and keep payment confirmation as a separate vertically stacked step.
- Aturya-style interaction treatment belongs in shared primitives: `.app-card` strengthens its emerald border and shadow on hover, primary buttons use an emerald-tinted shadow, and destructive text buttons retain red text, border, and surface states on hover instead of inheriting the primary/accent foreground.
- Sidebar submenu entries follow Aturya's icon-and-label pattern. Define the icon in the navigation configuration and render it through `NavMain`, preserving muted inactive and white active states instead of adding icons ad hoc in the template.
- Product forms only select existing categories. Category creation and hierarchy management belong exclusively on the dedicated Kategori page; do not add a quick-create category footer or modal back into product create/edit.
- The location dialog follows Aturya's large modal (`sm:max-w-6xl`). The section nav is `h-fit self-start`; it must not stretch to the form height. Opening-hour day cards only go to 7 columns when the panel is wide enough to show the full `08:00 – 21:00` range. The active switch says "Lokasi bisa digunakan" or "Lokasi tidak bisa digunakan".
- Dialogs live in `resources/js/components/modal/{Domain}/`, matching Aturya. The location editor is `modal/Locations/ManageLocationModal.vue`. Do not leave new dialogs in the components root. Layout chrome, shared inputs, and UI primitives stay where Aturya keeps them.
- Routes, file names, columns, and identifiers are English. The locations settings path is `/settings/business/locations`. Indonesian belongs only in copy the user reads.
- Shared Vue files are grouped: `components/form/` (PhoneInput, PasswordInput, PasswordStrength, CustomSelect, InputError), `components/auth/` (ManageTwoFactor and the two-factor widgets), `components/layout/` (app shell and navigation). Do not add new shared components directly under `components/`.

## 2026-09-26 — Onboarding must collect real location identity

- Never silently assign a generic location name or code such as `UTAMA` during onboarding. The owner must explicitly provide the first location's name and receipt-prefix code.
- Collect the first location's complete address as structured location data: street address, city/regency, postal code, country, and timezone. Use the formatted full address for the initial business/receipt identity.
- Keep mandatory onboarding focused on data required to create a valid business and first location. Put optional operational setup in a post-onboarding checklist instead of making registration a long wizard.
- Payment-method removal is presented as **Hapus**, not **Arsip**, even though records remain soft-deleted for sale history. Use the Button `destructive` variant and destructive confirmation treatment consistently; explain that historical sales remain available.
## 2026-09-26 — Removal is always "Hapus", never "Arsipkan"

- Every removal a user sees is **Hapus** / **dihapus**: buttons, confirm titles and labels, aria-labels, toasts, error messages, danger-zone cards, and activity log descriptions. This applies to every domain (staf, produk, mesin POS, metode pembayaran, lokasi, and anything new).
- Soft delete (`deleted_at`) is an implementation detail. Users do not know about it and must not be told. Reassure with the outcome instead, e.g. "Riwayat transaksi tetap tersimpan", never with the word arsip.
- Use the `Trash2` icon for Hapus, not `Archive`. Before finishing any delete flow, grep `app`, `resources`, `lang`, and `tests` for `arsip` (case-insensitive) and expect zero hits.

- `products.cost_price` is the catalog default per base unit, edited on the product form and used to prefill Penerimaan Stok (scaled by the selected unit). Do not overwrite it from inventory. Moving average for valuation and margin lives on `inventory_balances.average_cost` and is copied to `products.average_cost_price`.

## 2026-09-27 — Display strings are built on the server, not in Vue

- Never compose display text from data in the frontend (joining names, `Token ••••${hint}`, `Terhubung ${time}`, `${name} · ${code}`, status sentences picked by ternaries over raw fields). Add a model accessor (`getXxxLabelAttribute`, like `status_label`, `role_label`, `address_line`) and send the finished string in the page props; Vue only renders it.
- The frontend may still choose static UI copy from state (e.g. button text "Buat token" vs "Ganti token", an empty-state hint when a label is null), but anything derived from record data comes from the backend. Before finishing, grep new Vue code for template literals and `.join(` over props.
- This includes number formatting. Never add `Intl.NumberFormat`, `toLocaleString`, or `qty()`/`money()` helpers in Vue pages for values shown to the user. Format quantities, money, and dates on the server (`CashierShift::formatRupiah`, `*_label` / `*_formatted` accessors or controller presenters) and render the string as-is. Even if an existing page already formats in Vue, do not copy that pattern into new code. Before finishing, grep changed Vue files for `NumberFormat` and `toLocale`.
- Shared helpers in `resources/js/lib/` (e.g. a `formatPercentage` in `lib/money.ts`) are the same violation hidden one import away. When touching a page, also grep its imports for `lib/money`/format helpers and computed values that derive display numbers (e.g. discount ÷ subtotal × 100); move them to accessors like `Sale::formatPercentage` / `*_percentage_label` and delete the helper once unused.

## 2026-09-30 — Controllers do not build queries or row shapes

- Controllers validate, call a model scope or service, and return. List filters are model scopes (`Product::search()`, `Product::inCategory()`, `ProductCategory::active()->ordered()`), not `when()` closures in the controller. Derived values live on the model as relations or accessors (`defaultSaleUnit`, `sale_price_label`, `main_barcode`, `category_label`), and the response shape is an API Resource. Never add a private `present()` method that maps models to arrays in a controller.
- Reuse model helpers that already encode business rules (`ProductUnit::activeRetailPrice()`, `activeBarcode()`) instead of re-deriving them with `firstWhere()`. The hand-rolled version silently ignores active flags and price dates.
- Do not write defensive fallback chains (`default ?? base ?? first`) for invariants the domain already enforces. Every product has exactly one default sale unit (`ProductCatalogService::validateDefaults`, `Product::booted`); rely on it and show `—` if data is genuinely missing.

## 2026-09-27 — Modal reset watchers must not fire on partial reloads

- A modal that resets its form when opened must watch a source array, `watch([() => props.open, () => props.item?.id], …)`, never a getter that returns a new array, `watch(() => [props.open, props.item?.id], …)`. The getter form re-fires whenever a partial reload (`router.reload({ only: [...] })`) replaces the item object, even with the same id, which silently wipes one-time data such as a freshly generated device token and any unsaved edits.
- Before claiming state "survives a reload", prove it: simulate the prop replacement with Vue reactivity (or in the browser) instead of reasoning about it.

## 2026-10-02 — Verify file previews inside dialogs before handoff

- Image crop dialogs must decode the selected file and be exercised in the real dialog lifecycle before completion; a passing production build does not prove a blob preview is visible.
- When a cropper is mounted inside a teleported or animated dialog, account for its container measurement timing and render an explicit loading/error state instead of leaving an empty crop surface.

## 2026-09-27 — Product seed data must exercise the unit model

- Seeded piece-based products use the unit name `Piece` and abbreviation `PC`; do not persist the legacy `pcs` abbreviation in new seed data.
- Keep representative multi-unit products in `ProductSeeder`, with a conversion quantity, price, and distinct barcode for every unit, so seed data exercises the same unit structure used by the product form and POS API.

## 2026-10-03 — Every history page is a standard list page

- Any "Riwayat …" or operational index (Shift, transaksi, penerimaan, and similar) starts as a list page: filter form in `app-card-header` with text search, status select when the record has a status, `DatePicker` from/to range, Cari/Reset with `size="field"`, a table whose primary column links to a separate `/{resource}/{id}` detail page, and `Paginated::make` pagination. Do not ship a single-date picker in the page header or render a selected record's detail above the list.
- Timestamp columns in list tables use the Riwayat Transaksi two-line pattern: date (`d M Y`) on top, time (`H:i`) below in `text-muted-foreground text-xs`, both sent as separate `*_date_formatted` / `*_time_formatted` fields defined as model accessors (like `Sale::getLocalDateFormattedAttribute`). Resources only read `$this->xxx_formatted`; never call `formatLocalTime()` or other formatting helpers inside a Resource. Never show a combined "date, time" string in a list cell; show `—` when the timestamp is empty.
- Filters are model scopes fed by a Form Request `filters()` method; the list uses a lean `*ListResource` and never computes per-row aggregates (such as payment totals) that only the detail page shows.

## 2026-10-03 — Debug in the project, not in throwaway harnesses

- When a UI bug cannot be reproduced because local login fails, ask the user for working credentials or for a comparison page right away. Do not build temporary HTML/TS test pages and iterate on them; that burns the user's time without changing the product.
- First diff the broken page against a sibling page the user confirms works (e.g. Riwayat Transaksi), and copy its structure exactly. List filter rows copy Riwayat Transaksi's grid (`sm:grid-cols-2 lg:grid-cols-4 2xl:grid-cols-[…]`, search `sm:col-span-2 2xl:col-span-1`, date pickers before selects).
- Do not call a bug fixed because a layout change made it disappear. The "second date picker won't open" bug came back as "second select won't open"; the real cause was Teleport hydration (next lesson). Read the console warnings and the library source before reshuffling markup.

## 2026-10-03 — Never hydrate a Teleport under Inertia SSR

- SSR is on (`config/inertia.php`), and Inertia does not inject teleported markup. Hydrating a `<Teleport to="body">` therefore matches its placeholder against unrelated `<body>` nodes, and Vue's mismatch handler deletes them, including neighbouring Teleports' anchors. The next dropdown then cannot mount. The console shows "Hydration completed but contains mismatches".
- Any floating layer must not exist during hydration: put the open state on the Teleport itself (`<Teleport v-if="teleportTo && isOpen">`, as in `CustomSelect` and `PhoneInput`), use reka-ui portals (they wait for `useMounted`), or for third-party components use `useClientTeleport` (teleport off until mounted, then a `key` re-mount, as in the date pickers). The leftover date-picker "children mismatch" warning is harmless: Vue only adds the missing nodes.
- Verify hydration fixes against the unmodified code as well as the fix: capture `console.warn` with `Page.addScriptToEvaluateOnNewDocument` and look for "Hydration node mismatch" naming a `<body>`-level node (such as `<script data-page="app">`). Server HTML fetched after an edit only shows the edited version.

## 2026-10-03 — Only run formatters the project installs

- The project formats PHP with Pint (`vendor/bin/pint --dirty`) and has no Prettier dependency. Never run `npx prettier` on Vue files; it downloads an unconfigured version and rewraps unrelated lines. Check `git diff --stat` after formatting to confirm only intended lines changed.

## 2026-09-27 — Receipt content outside the builder is only what the user asked for

- The receipt header and footer belong to the owner's receipt builder (`ReceiptTemplateService`). Do not hardcode extra header/footer lines (machine name, location, logo) in `saleReceiptLines`; if something should be optional, offer it as a builder variable.
- When consolidating or refactoring existing code, list the inherited behavior that bypasses user configuration and flag it instead of silently carrying it forward.

## 2026-10-03 — Cashier behavior changes ship online and offline together

- The cashier app lives at `/Users/alfisyahri/Documents/WORK/Apps/PrimaPosCashier`. It searches its own SQLite copy of the catalog (`AppDatabase.findProduct` / `searchProducts`) whenever the server is unreachable. Any change to cashier lookup, search, or product data on the server must land in the app's offline path in the same task, not be left as a "follow-up".
- New product fields reach the app through `Cashier\ProductResource`: add them to the contract snapshot by hand when unrelated uncommitted work also changes the snapshot, and in the app update `Product`, the fresh SQLite schema, and `onUpgrade` together with a real upgrade test.
