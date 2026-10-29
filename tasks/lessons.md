# Project Lessons

- COGS method settings are prospectively editable at any time. Never infer a permanent lock after the first stock posting. Version policy changes, resolve the method when inventory costing posts, and preserve historical sale snapshots. Maintain receipt layers continuously under MAV and FIFO; track immutable acquisition values separately from adjusted remaining carrying values. Never collapse receipt layers or restart them on a method change. MAV withdrawals need explicit layer-value reconciliation so future FIFO uses carrying values without changing prior COGS or inventory value.

- Modal scroll behavior is a shared primitive concern. Keep `DialogContent` bounded by the dynamic viewport and vertically scrollable by default so every standard modal—including Tambah Satuan—inherits short-screen support; reserve per-modal internal scroll regions for specialized fixed-header/fixed-footer layouts.
- Keep `/settings/import-data` focused on import history. Open the informative upload workflow from an explicit **Upload Data** action, and keep validation errors out of table rows; every import gets a **Lihat detail** action where metadata, results, references, and the complete error list belong.
- Present the mutually exclusive Product and Opening Stock upload types as large, fully clickable selection cards with clear descriptions and a visible selected indicator, not as a compact dropdown. Keep native radio semantics and keyboard focus even when the requested visual resembles a checkbox.
- Route spreadsheet imports from their actual sheet name (`Produk` or `Stok Awal`), not only from a UI dropdown whose state can reset to its default. The selected type remains useful for the form, but the uploaded workbook is authoritative; validate the required location again after detecting a Stock Opening workbook.
- After adding a new service used by a queued job, regenerate Composer's optimized autoload map and restart queue workers before exercising the UI. Verify both `class_exists()` and container resolution; a web request can enqueue successfully while a long-running worker still uses stale code. Template example identifiers must also use clearly reserved `CTH-*` values to avoid colliding with common live category codes.
- Product Import and Opening Stock Import are separate product-creation workflows. Product Import uses one plain `Produk` sheet with one row per unit and exactly `SKU`, `NAMA`, `BARCODE`, `KODE KATEGORI`, `NAMA KATEGORI`, `SATUAN`, `SATUAN SINGKAT`, `ISI SATUAN`, `HARGA MODAL`, `HARGA JUAL ECER`, `HARGA JUAL GROSIR`, `STOK MINIMUM`, `STOK DECIMAL`, and `STATUS`; repeated SKU and product fields group units, and the sole unit whose `ISI SATUAN` is 1 automatically becomes the base, default sale, and default purchase unit. It creates or updates categories, then creates products, units, retail and wholesale prices, and optional per-unit barcodes without stock. Opening Stock Import uses exactly `SKU`, `NAMA`, `BARCODE`, `SATUAN`, `QTY`, `ISI/SATUAN`, `MODAL/SATUAN`, `JUAL ECER/SATUAN`, and `JUAL GROSIR/SATUAN`; repeated SKU rows group distinct units under one new product, and every row keeps its own barcode, quantity, cost, retail price, and wholesale price. A row may use `QTY` 0 to configure its unit and prices without adding a Stock Receiving line, but each workbook must contain at least one positive quantity. A sole unit whose `ISI/SATUAN` is 1 becomes the base unit regardless of row order; when none is supplied, the workflow retains the inferred PC base for compatibility. Every downloadable template includes three to five concise examples without decorative per-cell styling.
- When the user asks for a PRD or project document without explicitly requesting Word or another office format, create a version-controlled Markdown file under `docs/`. Do not infer `.docx` from the word "document"; confirm the format only when the repository context does not make the expected artifact clear.
- A refund is its own financial document. The original sale keeps its original total and receipt presentation; do not display a refund deduction there. Refunds belong in the dedicated **Transaksi → Riwayat Refund** list/detail flow; never add refund-number subrows beneath invoice numbers in **Riwayat Transaksi**. A source sale detail or printed reprint may carry a refund reference for audit, while refund amounts, payment details, and returned lines stay on the refund record.
- Any management page linked from a sale detail must be granted to every management role that can encounter that link. `returns.manage` belongs to both managers and admins; verify the shared Inertia permission payload as well as the route response so sidebar visibility and direct navigation cannot diverge.
- Persist `sale_returns.original_invoice_number` as an immutable snapshot when creating every refund or void. Refund resources, history, and receipts must read this stored field rather than deriving the source invoice through the mutable `sale` relation.
- Return documents use the compact independent daily sequence `R-{locationCode}{posCode}{yymmdd}{####}`. Never build a return number by embedding the original sale invoice or appending the `sale_returns` database id.
- Cashier return approval is enforced by the tablet's existing Supervisor Mode, not by resubmitting manager credentials to the return API. Record `approval_method = supervisor_mode`, keep the cashier as processor, and leave `approved_by` empty unless a specific authenticated approver account performed the action.
- Sales returns are server-only, idempotent transactions. Store immutable return, line, payment, cashier, approval, machine, location, and local-time snapshots; keep condition and reason per line; permit split conditions for one sale item while validating their combined quantity and refundable value.
- Product selection for large catalogs must use search, a bounded paginated result list, a persistent selected-count view, and bulk actions. Never render the entire product catalog as an inline checkbox wall. Manual Stock Opname assignment should expose one owner per product so overlap is impossible by construction, rather than repeating the full catalog under every cashier.
- Creation/edit forms should follow the Product form composition: one `app-card divide-y` container, multiple `app-card-body` sections with a heading and optional description, then a final in-card action footer. Do not stack a separate card for every section of one form.
- Never run Laravel tests while a local optimized/config cache may be active. `php artisan optimize` can leave `bootstrap/cache/config.php` pinned to the real MySQL database, causing PHPUnit environment overrides to be ignored and `RefreshDatabase` to drop live local data. Before every test run, use an isolated nonexistent `APP_CONFIG_CACHE` path (for example under `/tmp`) and verify the effective connection/database is SQLite; never trust `phpunit.xml` alone when cached configuration exists.
- A non-main product price's location is editable. Treat changing its scope as an atomic move: stop or cancel the source price, validate the destination timeline, and create the replacement there. The edit UI selects exactly one destination (a named location or Semua lokasi); never disable the location selector merely because a price already exists.
- Do not reject a product-price period merely because its requested end crosses a later scheduled change. Accept the period; when more than one price is effective in the same scope, the price with the latest start time wins, so the later scheduled change still takes over deterministically.
- Treat product-price periods as two optional boundaries: an empty start means effective immediately, an empty end means open-ended, and a bounded temporary price must restore the previously applicable price after it ends.
- Models that display UTC timestamps use `HasTimezoneConversion` (`formatLocalTime()`); a record tied to a specific location overrides `timezoneOffsetForConversion()` with `$this->location?->timezone_offset` instead of converting with IANA names. Write paths parse local input with the same offset from `TimezoneService::getLocationTimeoffset()` (`createFromFormat(..., 'UTC')->subMinutes($offset)`) so read and write can never disagree.
- Preserve legacy nullable date semantics when introducing scheduled records. For `product_prices`, `starts_at = null` means the price has no lower time boundary; model checks, SQL scopes, sorting, resources, and mutations must all handle it consistently.
- Before enforcing a strict resolver invariant such as “one effective price,” inspect and normalize real legacy rows in the migration. A resource or pagination helper may only expose the failure; trace through accessors and verify the underlying database cardinality before changing presentation code.
- Relations loaded with `withTrashed()` for history must explicitly exclude trashed rows in current/effective resolvers and `whereHas` availability scopes. An `is_active` flag alone does not make a soft-deleted operational row current.
- Product pricing is presented under its owning unit, not as a disconnected modal-only workflow. The product tab is **Satuan & Harga**: each unit is the parent row (`Satuan`, `Isi`, `Harga`, `Tipe`), followed by indented location-price rows (`Lokasi`, `Mulai – Berakhir`, `Harga`).
- Once current and scheduled prices are visible in the Satuan & Harga table, the price modal stays task-focused: scope, locations when needed, amount, effective time, optional reason, and save. Management actions for visible location rows belong on those rows; do not duplicate the full location matrix and history inside the modal.
- Price scope is one location selector, not separate “standard” and “specific location” steps. Show **Semua lokasi** together with named locations; selecting all maps to the shared fallback price, while named locations support manual multi-select. Label immediate/scheduled timing as **Periode harga**.
- Location selection must scale beyond a handful of branches. Use a compact searchable multi-select popover with **Semua lokasi** pinned above a fixed-height scrollable result list and summarize large selections in the trigger; never expand every location inline in the price modal.
- Keep price and period visually separate: price occupies its own full-width row, while start and end date-times are independent optional boundaries. Start-only, end-only, both, and neither must all be valid; neither means the price takes effect immediately without an end.
- In the Satuan & Harga table, location sub-rows represent actual location-specific or scheduled prices, not an empty state. When every location follows the standard price, render only the unit row; the existing Atur action is sufficient.
- Pricing must be reachable from the unit action menu as well as the inline price shortcut. Keep **Tambah harga** as the first three-dot menu item and route both entry points through the same pricing modal.
- Date-picker menus inside a Reka dialog must render within that dialog (`:teleport-to="false"`) so the modal focus and outside-pointer guards do not block date selection.
- In the price modal, show **Tanggal Mulai** and **Tanggal Berakhir** as separate full-width rows. Keep each row's date and time controls together; optionality is explained once below the period rather than repeated in both headings.
- When a price-period date is selected without a time, default the start to `00:00` and the end to `23:59` in both the UI and request normalization. Validate `location_ids` only for manual location scope; **Semua lokasi** intentionally submits no location IDs.
- Do not reject a selected price start merely because its time has already passed. Normalize a non-future start to the current moment so the new price becomes effective immediately without rewriting historical price periods; only genuinely future starts are scheduled.
- The Satuan & Harga sub-table is for every additional visible price period, not only rows with a location ID. Include scheduled and temporary **Semua lokasi** prices alongside location overrides, but never repeat the main price (sent as `main_price_id`, excluded by id). When other prices exist, mark the unit-row price with an **Utama** badge.
- The main price is stored, not inferred: `product_prices.is_main_price = 1`, all locations, open-ended. Only editing the unit (Edit Satuan → `ProductUnitService::setPrice` → `change(..., main: true)`) creates or replaces it. Every price from **Tambah harga** is `is_main_price = 0`, even a **Semua lokasi** price without an end. Main and non-main prices keep separate timelines in `ProductPricingService` (`lockedScope(..., $main)`), so a temporary or scheduled price never ends or splits the main price. Never infer "main" from time boundaries; a time-derived rule is what made a new temporary price take over the main price.
- Price resolution order: the location's own price, then a running non-main **Semua lokasi** price, then the main price (`ProductPriceResolver::resolve`). `mainRetailPrice()` is for the unit row and Edit Satuan; `standardRetailPrice()` is what locations without their own price pay now.- Product sub-prices must remain flat child rows in the main Satuan & Harga table; never render a nested table/card inside a spanning cell. The unit action cell owns a **Harga lainnya** toggle with a count badge (never "sub harga"), and expanded child rows use the columns Lokasi, Harga Jual, Periode, and an unlabeled action column. Child rows must be visually subordinate to the unit row: emerald tint (`bg-primary/5`), solid `border-primary` left bar, a `CornerDownRight` indent before the location, smaller header text, and `font-medium` (not `font-semibold`) prices.
- Sub-price rows do not need Berlaku/Terjadwal badges. Keep their action column compact with an ellipsis Button and a dropdown with exactly Edit and a destructive **Hapus**. Edit must be a working price replacement flow, not a decorative shortcut. Do not add separate actions per status (such as "Gunakan standar") when the user's intent is the same "remove this price": one `deletePrice` → `DELETE …/prices/{price}` → `ProductPricingService::delete()`, which removes a scheduled price and stops a running one now (`ends_at = now`, not soft-deleted, so sales history keeps its period). The main price is never deletable there.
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
- Resources are field lists, not formatters. Every label, local date/time part, status, period sentence, or permission flag is a model accessor (`getActivePeriodAttribute`, `getStatusLabelAttribute`, `getStartsDateAttribute`), and the Resource only maps `'key' => $this->accessor`. Nested rows get their own Resource (`ProductPriceResource`) instead of an inline `map()` closure inside a parent Resource. Period text uses `active_period`: `Start - End`, `Sampai {End}`, or `Mulai dari {Start}`.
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

## 2026-10-08 — Activity logs come only from the AppActivityLog trait

- Never write manual `activity()->performedOn(...)->log(...)` calls in services. Persistent models use `AppActivityLog`, which records created/updated/deleted with the changed attributes; a manual entry only duplicates it. A new operational model gets the trait in the same change.
- The trait resolves the causer from the auth guard. Request-scoped authentication such as the cashier API session must call `Auth::setUser()`, not only `$request->setUserResolver()`, or every cashier action is logged without a user.
- Many-to-many `sync()` / `attach()` / `detach()` fire no model events, so access assignments (staff locations, POS-machine cashiers) are not in the activity log.

## 2026-10-08 — Eceran and Grosir live on one price row

- A product price row carries both amounts: `amount` (Eceran) and `amount_wholesale` (Grosir). There is no `price_type` on `product_prices`; the type a customer paid is recorded per sale line in `sale_items.price_type`. Use `ProductPrice::amountFor($priceType)` and `hasAmounts()` instead of comparing `amount` alone, or a Grosir-only edit is treated as a no-op.
- New optional fields in a device sale payload must only enter `saleData()` / `checkoutItems()` when the device actually sent them. Adding a defaulted key changes the sync fingerprint of receipts queued before the upgrade, and their idempotent retry is rejected as a conflict.
- `HoldCashierTransactionRequest::validated()` drops every key without a rule. A new cart-line or product field needs a rule there before the hold snapshot can store it.

## 2026-10-08 — Editing a record edits that record

- Editing a price updates that row in place (`ProductPricingService::update()`): amounts, location, start, and end exactly as entered. Never turn an edit into "end the old row and create a new one"; owners see surprise rows and dates they did not type. Sales store their own `unit_price`, so in-place edits never rewrite past transactions.
- Before justifying hidden behavior with an integrity argument, verify it in code. The claim that offline sales need historical price rows was false: offline sync trusts the device's `unit_price`.
- Test price edits by asserting the row count stays the same and the resolved price before and after the edited dates.
- Times in Inertia props go through `HasTimezoneConversion` model accessors. A bare `->format()` on a datetime cast prints UTC, seven hours off for WIB stores.

## 2026-10-08 — Layout changes are not done until the widths add up

- A passing type check says nothing about layout. Before adding a column to a `table-fixed` table, sum the fixed widths at its `min-w-*` and make sure the auto column keeps room; the products units table left `Tipe` about 30px and the period overflowed into the next column.
- Never put `whitespace-nowrap` on a cell whose content is longer than its column. Wrap the cell and keep only the atomic pieces (a date, an amount) on one line.
- If the page cannot be opened in a browser, say so plainly instead of reporting the change as finished.

## 2026-10-03 — No sentinel integer constants in sorts

- Do not use `PHP_INT_MIN` / `PHP_INT_MAX` as sort fallbacks. For nullable datetime casts, use the nullsafe operator with a plain fallback (for example `$model->starts_at?->getTimestamp() ?? 0`) and skip redundant `instanceof Carbon` checks when the cast already guarantees Carbon-or-null.
- Every Mesin POS has a 6-digit Supervisor PIN, required on create and on the first save of a machine that lacks one; a blank PIN on edit keeps the current one. Store only an HMAC-SHA256 with a fresh salt per change, send only that verifier in `/api/bootstrap` for offline checks, and keep the hash and salt out of the activity log (log `supervisor_pin_changed_at` instead).

## 2026-10-09 — Stock Opname: admin owns campaigns, "draft" belongs to cashier submissions

- In the admin portal a Stock Opname is a **Campaign**: Buat/Edit Campaign Stock Opname, Simpan Campaign, Edit Campaign, Publikasikan. Never show "draft" on admin campaign pages; that word belongs to the cashier's count submission flow. The `StockOpname::STATUS_DRAFT` value is internal — render `status_label` (an unpublished campaign is "Belum Dipublikasikan"), never the raw status.
- When copy comes from an earlier flow, check which actor owns the concept now before reusing its wording.

## 2026-10-10 — Forms are one card with several sections

- A page form is a single `app-card divide-y`. Each group of fields is a `<section class="app-card-body flex flex-col gap-5">` with an `h2.font-semibold` title, an optional `text-muted-foreground mt-1 text-sm` description, and a `grid gap-5` of `app-form-field`s. The actions are the card's last `app-card-body` row (right-aligned). Never split one form into several cards or leave the buttons outside the card. Reference: `pages/products/Form.vue`.
- When a form has a long line list (receiving), keep the action row inside the card and make it `sticky bottom-0` with `bg-card rounded-b-xl`; do not use a viewport-wide `fixed inset-x-0` bar that covers the sidebar.

## 2026-10-10 — Document detail pages stack full width

- A document detail page (penerimaan, penyesuaian, transaksi, and similar) is stacked vertically: header with number and status, a full-width summary card whose fields sit in a `grid sm:grid-cols-2 lg:grid-cols-4`, then the line-item table at full width, then related records. Never put the metadata in a narrow side column that squeezes the line table into the remaining two thirds; the line items are the main content.
- Line tables with costs show a per-line Subtotal and a Total row so the owner can check them against the supplier invoice. Hide the total while any line lacks a cost instead of showing a partial sum.
- A page header with actions is `app-page-header gap-4 sm:flex-row sm:items-center sm:justify-between`. `app-page-header` is a column flexbox, so a bare `items-center` centers the title horizontally; the title must stay left-aligned.

## 2026-10-10 — Inventory operation lists share one column order

- Every inventory operation list (Penerimaan Stok, Penyesuaian Stok, and any new document type with a number, one location, and product lines) uses these columns in this order: **Nomor** (document number, always first, links to the detail page) | **Lokasi** (name, code below in muted `text-xs`) | **Alasan** | **Jumlah Produk** (right-aligned) | **Status** (pill) | **User** (creator name, no avatar) | **Dibuat Pada** (date `d M Y`, time `H:i` below in muted `text-xs`).
- When the user picks the document's date manually (Penerimaan Stok `received_at`), show it as **Tanggal** (`d M Y`) right after Nomor. That picked date is the business date: sort and date-filter the list by it. Without a picked date, sort and filter by `created_at`.
- Send `location_name`, `location_code`, `created_date_formatted`, and `created_time_formatted` from a `*ListResource`; the date and time are model accessors.
- Every inventory document gets a sequential daily number from `DocumentNumberService` (`SR-`, `SO-`, … `-YYYYMMDD-0001`), assigned inside the saving transaction. The number is the page title and the movement `Referensi`; a descriptive name (Stock Opname campaign) goes under it. Stock Opname spans several locations, so its Lokasi shows the name and code for one location, or "n lokasi" with the names below.

## 2026-10-10 — Old columns in the browser mean a stale build, not a code bug

- When the browser shows headings or fields that no longer exist in the source, check `public/hot` first. Without it Laravel serves `public/build`, and an old bundle reading renamed props renders blank cells. Confirm Vite is listening (`lsof` on `VITE_DEV_PORT`), restore `public/hot` with Vite's `server.origin` (`http://192.168.1.5:5175`), and run `npm run build` so the fallback bundle is current too.

## 2026-10-09 — LAN access must not break localhost

- When exposing the dev server on the LAN, keep `localhost` working on the host machine. Vite's `server.cors.origin` in `vite.config.ts` allows `APP_URL` plus `localhost` and `127.0.0.1` on the same port; never narrow it to a single origin, and never tell the user to "just use the IP" instead of fixing the config.
- Verify CORS with `curl -H "Origin: …"` against `@vite/client` for every origin the user will actually open, not only the new one.

## 2026-10-10 — Re-run tests after Pint

- Pint's `fully_qualified_strict_types` can shorten `\Carbon\Carbon::parse` to `Carbon::parse` without adding the `use` line. A test that passed before Pint then dies with "Class Tests\…\Carbon not found". Always run the touched tests again after Pint, not only before it.

## 2026-10-10 — Client import sheets are the source of truth for prices

- A price list or stock sheet from the client carries the client's prices. Import them as given (rounded up to whole rupiah when a formula leaves fractions); never offer "recalculate from another rule" options in place of the client's numbers. Each unit stores Eceran and Grosir on one price row, so a sheet's grosir and eceran columns land on the same unit, not on separate choices.
- Before asking how to fill a value the sheet lacks, look at how the owner already entered the same case by hand. The hand-entered Teh Gelas Kotak unit (eceran = grosir = Jual Grosir/Dus) answered the pack-price question without bothering the user.
- Opening stock goes through `products:import-opening-stock {business} [--dry-run]`, which reads the hardcoded `resource_path('import/stock-october/STOCK-1.xlsx')`: one completed Stock Receiving with reason Stok awal, generated SKUs `{LOCATION}-00001`, products matched by name. A row that cannot be mapped safely (no Isi/dus) is skipped and reported, never guessed, because posted stock locks the base unit; re-running the corrected sheet imports only those rows.

## 2026-10-10 — No Prettier in this project

- The repo has no Prettier config or dependency. Never run `npx prettier` on Vue files: it pulls a global copy with default settings and rewrites single quotes to double quotes. Format by hand to match the neighbouring page and verify with `vue-tsc`.

## 2026-10-10 — Console provisioning asks only what the store needs

- `user:create` is an operator tool, not the public signup form. Do not carry web-only signup rules (such as the 8–20 digit phone check) into console prompts; ask only for data the business actually needs, and keep every prompt cheap to retype because one late validation error forces the whole sequence again.

## 2026-10-13 — Brainstorm before turning product exploration into a specification

- When the user asks to brainstorm a new operating model, keep the response exploratory: surface alternative domain models, workflows, tradeoffs, and decision questions before changing the PRD. Do not convert the first plausible model into a requirement until the user chooses the direction.

## 2026-10-19 — Theme redesigns must cover every application shell

- When changing the product theme, audit the public landing page, split authentication layout, simple authentication layout, and authenticated admin shell together. Shared color tokens are not enough when a layout still carries hardcoded gradients or legacy accent colors; visually verify each shell before calling the redesign complete.

## 2026-10-19 — Action lime is a fill, not a structural color

- Keep `#b9ff66` for filled actions and compact active controls with dark-foundation foreground. Use PrimaPOS green `#0f8d59` for borders, rings, focus, and selected-card structure, then its darker `#0b7048` shade for small text or green fills with white text; translucent lime cannot carry state clearly on white.
- A disabled option must still communicate its label and price. Do not lower the opacity of an entire pricing row; use a muted surface and muted text while preserving legibility.
- Bind informational states explicitly to `brand` / `brand-dark` tokens instead of generic `primary`. Tabs, status badges, icons, progress bars, and selected-card borders must not change when the action-button color changes.

## 2026-10-26 — Settings need a product-level information hierarchy

- Group settings by user intent (business, operations, data, account), rather than putting every new feature under general settings. A consequential setting needs explained choices, current state, change impact, and saved/unsaved feedback; a full-width select alone is not a finished settings experience.
- All settings pages must share the same layout-owned width and title/subtitle component as Pengaturan. Avoid per-page width overrides, nested page padding, and small section headings used as page titles.

## 2026-10-27 — Verify receipt formats across both applications

- When describing the current receipt format, inspect the cashier app's receipt builder as well as the website renderer. The cashier app has unit-aware quantity formatting and weighed-item detail lines; do not generalize the website renderer's simpler layout to printed cashier receipts.
- Receipt item requirements: always print the short unit beside the product name. Print the scanned barcode on the next row, falling back to SKU, with quantity and line amount alongside it.

- Updated receipt layout: product name and short unit on the first row; quantity × unit price on the left and gross line total on the right of the second row. The latest approved example replaces the earlier barcode/SKU row.
