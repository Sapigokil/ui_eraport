<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Application Version Information
    |--------------------------------------------------------------------------
    |
    | File ini digunakan untuk menyimpan riwayat versi aplikasi secara hardcode.
    | Anda dapat memanggilnya di mana saja menggunakan helper config().
    |
    */

    'current_version' => '1.0.31',
    
    'last_updated' => '2026-12-7',

    'changelog' => [
        [
            'version' => '1.0.31',
            'date'    => '2026-12-7',
            'notes'   => [
                'Bug Fix, Data Siswa untuk Tahun ajaran sebelumnya tidak muncul di halaman ',
                'Optimasi Sistem',
            ],
        ],
        [
            'version' => '1.0.30',
            'date'    => '2026-11-25',
            'notes'   => [
                'Penambahan Target Asesmen untuk menentukan kelas atau kelompok siswa yang dapat mengakses ujian tertentu pada modul Smart Based Assessment (SBA).',
                'Perbaikan Export Excel rekap hasil peserta agar menampilkan data yang lebih lengkap dan akurat, termasuk informasi kelas dan analisis skor per nomor soal.',
            ],
        ],
        [
            'version' => '1.0.29',
            'date'    => '2026-11-23',
            'notes'   => [
                'Penambahan fitur Equation Editor untuk input soal matematika, fisika, dan kimia pada modul Smart Based Assessment (SBA).',
                'Penambahan Fitur Text editor untuk input soal dengan format teks yang lebih kaya (bold, italic, underline, bullet list, numbered list, dan lainnya).',
                'Penambahan Fitur anti sleep screen pada halaman ujian untuk mencegah layar perangkat peserta ujian mati selama ujian berlangsung.',
                'Kunci Jawaban pada soal esai dapat diatur secara opsional untuk memudahkan penilaian otomatis pada soal esai tertentu.',
            ],
        ],
        [
            'version' => '1.0.28',
            'date'    => '2026-11-21',
            'notes'   => [
                'Penambahan tipe soal Benar / Salah dengan pengaturan bobot nilai pada masing-masing pernyataan.',
                'Penambahan fitur sisipkan lampiran gambar pada setiap pilihan jawaban (PG dan PG Kompleks).',
                'Penambahan klasifikasi kategori asesmen (PSTS, PSAS, Sumatif, Umum) serta pemilihan mata pelajaran.',
                'Penambahan fitur export daftar soal sebagai bank data dalam format Excel (.xlsx) dan PDF.',
                'Penyempurnaan Export Excel rekap hasil peserta dengan penambahan kolom NISN, kelas, dan analisis skor per nomor soal.',
                'Integrasi penuh data asesi dengan database induk siswa (NISN dan kelas) serta penambahan filter kelas pada halaman hasil.',
                'Penambahan informasi jumlah pelanggaran peserta pada daftar tabel rekap hasil ujian.',
                'Penambahan fitur screenshot dan opsi unduh bukti hasil skor peserta pada halaman selesai sebelum kembali ke portal.',
                'Perbaikan validasi pencarian kode asesmen pada portal peserta saat kode asesmen diperbarui.',
                'Perbaikan stabilitas form asesmen untuk mencegah halaman blank saat reset, gagal simpan ujian, maupun daftar soal yang hilang.',
            ],
        ],
        [
            'version' => '1.0.27',
            'date'    => '2026-11-14',
            'notes'   => [
                'Penambahan Modul Smart Based Assessment (SBA) untuk manajemen bank soal, pembuatan ujian, CBT engine, dan analytics hasil ujian.',
                'Penyesuaian modul SBA dengan sistem utama untuk integrasi data guru, siswa, dan kelas.',
            ],
        ],
        [
            'version' => '1.0.27',
            'date'    => '2026-11-14',
            'notes'   => [
                'Penambahan Modul Smart Based Assessment (SBA) untuk manajemen bank soal, pembuatan ujian, CBT engine, dan analytics hasil ujian.',
                'Penyesuaian modul SBA dengan sistem utama untuk integrasi data guru, siswa, dan kelas.',
                ],
        ],
        [
            'version' => '1.0.26',
            'date'    => '2026-07-31',
            'notes'   => [
                'Perbaikan Halaman Data kelas agar jumlah siswa yang tampil sesuai dengan data yang ada di database',
                'Perbaikan Halaman Mutasi Keluar',
                ],
        ],
        [
            'version' => '1.0.25',
            'date'    => '2026-06-13',
            'notes'   => [
                'Perbaikan Halaman Finalisasi Walikelas untuk menampilkan data yang lebih lengkap dan akurat',
                'Perbaikan Bug Mapel yang tidak muncul di Ledger Wali Kelas',
                'Perbaikan Bug pada halaman input nilai Sumatif dan Project untuk menampilkan data yang lebih akurat',
                'Penambahan Inputan Naik Kelas dan Tinggal Kelas pada Halaman Walikelas untuk memudahkan pemantauan siswa yang naik kelas',
                'Menambahkan Input data Kenaikan Kelas pada Ledger Wali Kelas untuk memudahkan pemantauan siswa yang naik kelas',
                'Perubahan pada halaman Cetak Rapor semester Genap untuk menampilkan data kenaikan kelas siswa yang naik kelas',
                'Perubahan Event dan tampilannya di Dashboard sehingga mudah terbaca',
                ],
        ],
        [
            'version' => '1.0.24',
            'date'    => '2026-06-03',
            'notes'   => [
                'Perbaikan Halaman Cetak Cover Rapor untuk menampilkan data yang lebih lengkap dan akurat',
                ],
        ],
        [
            'version' => '1.0.23',
            'date'    => '2026-05-03',
            'notes'   => [
                'Penambahan Fitur Download SKL (Surat Keterangan Lulus) pada Halaman Pengumuman Siswa yang dinyatakan Lulus',
                'Fitur ini memungkinkan siswa yang sudah dinyatakan Lulus untuk langsung mendownload SKL mereka dalam format PDF sebagai bukti resmi kelulusan',
                'Bug Fix, Export Data Siswa',
                ],
        ],
        [
            'version' => '1.0.22',
            'date'    => '2026-04-27',
            'notes'   => [
                'Perombakan Halaman Mutasi Untuk mengakomodasi fitur Pengumuman di Halaman Siswa',
                'Penambahan Jadwal Pengumuman Kenaikan Kelas dan Kelulusan untuk memudahkan admin dalam mengatur jadwal pengumuman kepada siswa',
                'Halaman Eksekusi Mutasi Kenaikan Kelas dan Kelulusan untuk memproses data mutasi yang sudah disimpan sebagai draf menjadi final dan langsung mengupdate data siswa serta mengirimkan pengumuman kepada siswa',
                'Halaman Riwayat Mutasi Kenaikan Kelas dan Kelulusan untuk melihat data mutasi yang sudah final beserta detailnya',
                'Perombakan Sidebar agar lebih mudah diakses dan menampilkan menu yang relevan berdasarkan role pengguna',
                ],
        ],
        [
            'version' => '1.0.21',
            'date'    => '2026-04-16',
            'notes'   => [
                'Perbaikan Halaman Mutasi Keluar serta menambahkan fitur cetak surat mutasi keluar dalam format PDF',
                'Perbaikan Halaman pada menu siswa penggantian text dan label',
                'Optimasi Session pada chrome versi mobile sering muncul page expired',
                ],
        ],
        [
            'version' => '1.0.20',
            'date'    => '2026-04-14',
            'notes'   => [
                'Penambahan Season Pada Form Biodata untuk mengatur periode pembaruan biodata siswa',
                'Penambahan Validasi pada Form Biodata untuk memastikan data yang diinput sesuai dengan periode yang sudah diatur',
                'Penambahan Fitur Reset Jadwal Biodata untuk mengembalikan status portal biodata menjadi belum diatur',
                'Penambahan Menu Laporan PSTS, untuk melihat dan mencetak laporan PSTS per periode (tahun ajaran + semester) dan kelas',
                'Rollback halaman login sistem agar lebuh aman menggunakan Username dan Password',
                ],
        ],
        [
            'version' => '1.0.19',
            'date'    => '2026-04-10',
            'notes'   => [
                'Perbaikah Halaman Data Siswa, untuk mendukung pengajuan perubahan Data',
                'Penambahan Menu Validasi Biodata untuk Admin memproses pengajuan perubahan biodata siswa',
                'Optimasi Proses Pengajuan Perubahan Biodata dengan menggunakan JSON untuk menyimpan data perubahan dan keputusan admin agar lebih fleksibel dan mudah dikembangkan di masa depan',
            ],
        ],
        [
            'version' => '1.0.18',
            'date'    => '2026-04-02',
            'notes'   => [
                'Penambahan Tombol Massal pada halaman cetak Rapor PKL',
                'Perbaikan Halaman Input Nilai PKL',
                'Optimasi Proses Generate Rapor PKL untuk meningkatkan kecepatan dan mengurangi beban server',
            ],
        ],
        [
            'version' => '1.0.17',
            'date'    => '2026-04-01',
            'notes'   => [
                'Perbaikan Halaman Input Nilai PKL',
                'Perbaikan Halaman Cetak Rapor PKL',
                'Perbaikan Template PDF Rapor PKL',
                'Penambahan Kolom Program Keahlian dan Konsentrasi Keahlian pada Data Kelas',
                'Menautkan Data PKL dengan Data Kelas untuk digunakan dalam Rapor PKL',
            ],
        ],
        [
            'version' => '1.0.16',
            'date'    => '2026-03-31',
            'notes'   => [
                'Penambahan Fitur Import Pada Input Nilai Prakerin untuk memudahkan input nilai dari file Excel',
                'Perbaikan Halaman User untuk opsi menambah pengguna baru dengan role guru dan siswa agar bisa langsung menautkan ke data guru/siswa yang sudah ada',
                'Perbaikan Bug pada halaman Penempatan PKL',
                'Perbaikan Bug pada halaman cetak Rapor',
                'Perbaikan Bug pada fitur Import Excel untuk Tempat PKL',
                'Perbaikan proses generate Rapor agar melakukan pengecekan data lebih ketat untuk menghindari error saat generate',
                'Portal Siswa (on progress) untuk memudahkan siswa melihat nilai dan rapor mereka secara online',
            ],
        ],
        [
            'version' => '1.0.15',
            'date'    => '2026-03-16',
            'notes'   => [
                'Perbaikan Template PDF Rapor PKL untuk penyesuaian format baru',
            ],
        ],
        [
            'version' => '1.0.14',
            'date'    => '2026-03-14',
            'notes'   => [
                'Menambahkan Mode Simulasi kedalam sistem',
                'Menambahkan Database simulasi untuk testing fitur baru tanpa mengganggu data utama',
                'Menambahkan Middleware untuk switch database secara otomatis berdasarkan session mode_simulasi',
                'Menambahkan tombol toggle mode simulasi di sidebar untuk memudahkan pengujian fitur baru',
                'Dengan mode simulasi, admin dapat menguji fitur baru dengan data dummy tanpa risiko',
                'Menambahkan menu pengaturan simulasi untuk mengelola data dummy dan melihat status sinkronisasi terakhir',
                'Memidahkan Backup & Restore ke menu terpisah agar lebih fokus pada fitur simulasi',
            ],
        ],
        [
            'version' => '1.0.13',
            'date'    => '2026-03-13',
            'notes'   => [
                'Memperbaiki Bug Import Export Excel untuk Tempat PKL',
                'Memperbaiki halaman user agar Admin bisa mengupdate password user lain tanpa harus mengisi password baru (password tetap jika kolom password dikosongkan)',
                'Menu Baru backup & restore database untuk keamanan data',    
                'Penerapan Filter Data bagi Role Guru untuk hanya melihat data yang relevan dengan kelas dan mapel yang dia ampu',
            ],
        ],
        [
            'version' => '1.0.12',
            'date'    => '2026-03-11',
            'notes'   => [
                'Menambahkan halaman Cetak Cover Rapor',
                'Optimasi beberapa query untuk meningkatkan performa aplikasi',
                'Perombakan ulang terkait roles dan permissions untuk menyesuaikan dengan fitur rapor PKL',
            ],
        ],
        [
            'version' => '1.0.11',
            'date'    => '2026-03-10',
            'notes'   => [
                'Menambahkan menu monitoring rapor PKL untuk memantau kesiapan data rapor sebelum dicetak',
                'Menambahkan menu cetak rapor PKL untuk memudahkan proses generate dan finalisasi rapor PKL',
                'Menambahkan fitur finalisasi rapor PKL untuk mengunci data rapor agar tidak bisa diubah setelah final',
                'Menambahkan fitur unlock rapor PKL untuk membuka kunci data rapor jika diperlukan',
                'Menambahkan fitur pencarian dan filter pada halaman monitoring rapor PKL',
                'Menambahkan fitur download PDF rapor PKL per siswa ataupun massal dengan opsi merge menjadi satu file PDF',
            ],
        ],
        [
            'version' => '1.0.10',
            'date'    => '2026-03-09',
            'notes'   => [
                'Menambahkan Menu Prakerin sebagai menu utama untuk menampung semua fitur terkait Prakerin / PKL / Magang',
                'menambahkan Menu Pengaturan Rapor PKL untuk mengelola indikator penilaian dan setting terkait PKL',
                'Menambahkan Menu Input Nilai Prakerin untuk memudahkan input nilai PKL',
            ],
        ],
        [
            'version' => '1.0.9',
            'date'    => '2026-03-04',
            'notes'   => [
                'Menambahkan Menu Daftar Tempat Prakerin / PKL / Magang',
                'Menambahkan Menu Guru Pembimbing PKL',
                'Menambahkan Menu Penempatan PKL',
                'Merombak Ledger untuk mendukung pembacaan data history setelah mutasi siswa',
            ],
        ],
        [
            'version' => '1.0.8',
            'date'    => '2026-02-21',
            'notes'   => [
                'Menambahkan Fitur Mutasi Siswa Keluar, Pindah, Kenaikan, dan Kelulusan',
                'Menambahkan Hak Akses untuk fitur mutasi siswa',
                'Perbaikan Rule terkait inputan nilai dan generate Rapor untuk siswa mutasi',
                'Penataan ulang beberapa tampilan halaman untuk menyesuaikan dengan fitur mutasi',
            ],
        ],
        [
            'version' => '1.0.7',
            'date'    => '2026-02-10',
            'notes'   => [
                'Memisahkan menu input ekstrakurikuler dan input wali kelas untuk memudahkan pengelolaan nilai',
                'Halaman Input Nilai Ekstrakurikuler diperbarui',
                'Halaman Input Walikelas diperbarui menyesuaiakan dengan perubahan data Ekstrakurikuler',
                'Penataan beberapa tampilan halaman',
                'Merombak beberapa fungsi untuk meningkatkan performa aplikasi',
            ],
        ],
        [
            'version' => '1.0.6',
            'date'    => '2026-01-27',
            'notes'   => [
                'Memperbaiki Rapor Siswa agar data selalu konsisten',
                'Update database nilai_akhir_rapor izinkan null pada kolom status_kenaikan',
                'Menambahkan Helper NilaiCalculator untuk perhitungan nilai akhir',
                'Penataan ulang halaman Ledger dan Sorting Data',
            ],
        ],
        [
            'version' => '1.0.5',
            'date'    => '2026-01-25',
            'notes'   => [
                'Menambahkan fitur Rekap Nilai Siswa',
                'Memperbaiki beberapa bug',
                'Optimasi performa aplikasi',
                'Memisahkan menu input nilai dan inputan wali kelas',
            ],
        ],
        
    ],
];