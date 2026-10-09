<?php

return [
    'terms-conditions' => [
        'title' => 'Syarat dan Ketentuan',
        'updated_label' => 'Terakhir diperbarui',
        'updated_at' => '26 September 2026',
        'intro' => 'Syarat dan Ketentuan ini mengatur penggunaan PrimaPOS. Dengan membuat akun, Anda menyetujui ketentuan ini dan Kebijakan Privasi.',
        'related' => [
            'href' => '/privacy-policy',
            'label' => 'Kebijakan Privasi',
        ],
        'sections' => [
            [
                'id' => 'penerimaan',
                'title' => '1. Penerimaan',
                'paragraphs' => [
                    'PrimaPOS adalah layanan pencatatan kasir, produk, stok, Shift, dan penjualan untuk toko.',
                    'Jika Anda mendaftar atas nama sebuah toko, Anda menyatakan berwenang mengikat toko tersebut pada ketentuan ini.',
                    'Jika Anda tidak setuju, jangan membuat akun dan jangan menggunakan PrimaPOS.',
                ],
            ],
            [
                'id' => 'akun',
                'title' => '2. Akun',
                'paragraphs' => [
                    'Anda harus berusia minimal 18 tahun untuk membuat akun.',
                    'Nama, email, dan nomor telepon yang didaftarkan harus benar dan masih dapat dihubungi.',
                    'Anda menjaga password dan bertanggung jawab atas aktivitas yang dilakukan lewat akun serta perangkat kasir toko Anda.',
                ],
            ],
            [
                'id' => 'uji-coba',
                'title' => '3. Uji coba dan langganan',
                'paragraphs' => [
                    'Akun baru mendapat uji coba 14 hari dengan satu mesin POS aktif. Pendaftaran tidak meminta kartu kredit.',
                    'Harga dan batas paket berbayar ditampilkan sebelum Anda berlangganan. Uji coba berakhir jika tidak dilanjutkan.',
                ],
            ],
            [
                'id' => 'data-toko',
                'title' => '4. Data toko',
                'paragraphs' => [
                    'Toko bertanggung jawab atas produk, harga, stok, transaksi, struk, pajak, dan data pelanggan yang dicatat di PrimaPOS.',
                    'PrimaPOS menyimpan data itu agar kasir, laporan, dan Shift dapat berjalan. Pencatatan di aplikasi tidak menggantikan kewajiban hukum toko kepada pembeli atau otoritas pajak.',
                ],
            ],
            [
                'id' => 'larangan',
                'title' => '5. Penggunaan yang tidak diizinkan',
                'paragraphs' => [
                    'Anda tidak boleh memakai PrimaPOS untuk:',
                ],
                'list' => [
                    'Kegiatan yang melanggar hukum.',
                    'Menipu pembeli, pemasok, atau staf.',
                    'Mengakses akun atau data toko lain tanpa izin.',
                    'Mengganggu layanan, menyalin layanan untuk dijual kembali, atau memasukkan perangkat lunak berbahaya.',
                ],
            ],
            [
                'id' => 'penghentian',
                'title' => '6. Penghentian',
                'paragraphs' => [
                    'Anda dapat berhenti memakai PrimaPOS. Kami dapat menangguhkan akun yang melanggar ketentuan ini atau membahayakan toko lain.',
                    'Data transaksi yang sudah tercatat tetap menjadi catatan toko selama akun masih aktif dan selama masa penyimpanan yang diperlukan untuk layanan serta kewajiban hukum.',
                ],
            ],
            [
                'id' => 'kontak',
                'title' => '7. Pertanyaan',
                'paragraphs' => [
                    'Pertanyaan tentang ketentuan ini dapat dikirim dengan membalas email dari PrimaPOS.',
                ],
            ],
        ],
    ],
    'privacy-policy' => [
        'title' => 'Kebijakan Privasi',
        'updated_label' => 'Terakhir diperbarui',
        'updated_at' => '26 September 2026',
        'intro' => 'Kebijakan ini menjelaskan data yang PrimaPOS kumpulkan saat Anda membuat akun dan menjalankan toko, serta untuk apa data itu dipakai.',
        'related' => [
            'href' => '/terms-conditions',
            'label' => 'Syarat dan Ketentuan',
        ],
        'sections' => [
            [
                'id' => 'data',
                'title' => '1. Data yang dikumpulkan',
                'paragraphs' => [
                    'Saat mendaftar, kami menyimpan nama, email, nomor telepon, dan zona waktu toko yang dikenali dari perangkat Anda.',
                    'Saat toko dipakai, kami menyimpan data yang Anda masukkan: nama toko, alamat dan telepon struk, produk, stok, penjualan, Shift, staf, dan identitas mesin POS.',
                ],
            ],
            [
                'id' => 'pemakaian',
                'title' => '2. Pemakaian data',
                'paragraphs' => [
                    'Data dipakai untuk membuat akun, mengirim kode verifikasi email, menjalankan kasir, menyusun laporan, dan menjaga agar setiap toko hanya melihat datanya sendiri.',
                    'Kami tidak menjual data toko atau data pembeli.',
                ],
            ],
            [
                'id' => 'penyimpanan',
                'title' => '3. Penyimpanan dan akses',
                'paragraphs' => [
                    'Data disimpan selama akun toko aktif dan selama masih diperlukan untuk layanan, sengketa, atau kewajiban hukum.',
                    'Akses dibatasi pada pemilik toko, staf yang diberi izin, dan pihak yang menjalankan infrastruktur PrimaPOS.',
                ],
            ],
            [
                'id' => 'hak',
                'title' => '4. Koreksi dan penghapusan',
                'paragraphs' => [
                    'Anda dapat memperbaiki data toko dari dalam aplikasi. Permintaan penghapusan akun dapat dikirim dengan membalas email dari PrimaPOS.',
                    'Catatan transaksi yang wajib disimpan untuk pembukuan atau hukum dapat tetap disimpan setelah permintaan penghapusan.',
                ],
            ],
        ],
    ],
];
