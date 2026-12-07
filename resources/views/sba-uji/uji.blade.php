<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <!-- Masukkan meta CSRF token di header layout blade -->
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <script>
        // Ping server setiap 5 menit + random jitter (0-30 detik) agar 200 browser tidak menembak bersamaan
        (function scheduleCsrfPing() {
            const baseIntervalMs = 5 * 60 * 1000;
            const jitterMs = Math.floor(Math.random() * 30000);
            setTimeout(function() {
                fetch('/ping-csrf', {
                    method: 'GET',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                .then(response => response.json())
                .then(data => {
                    if (data.token) {
                        document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', data.token);
                        document.querySelectorAll('input[name="_token"]').forEach(input => {
                            input.value = data.token;
                        });
                    }
                })
                .catch(() => {})
                .finally(scheduleCsrfPing);
            }, baseIntervalMs + jitterMs);
        })();
    </script>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SBA Engine - {{ $uji->judul }}</title>
    
    <!-- Bootstrap 5 & FontAwesome -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">

    <!-- KaTeX untuk Render Rumus Matematika -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.css">
    <script defer src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.js"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/contrib/auto-render.min.js"></script>
    
    <style>
        :root {
            --sba-primary: #6f42c1;
            --sba-secondary: #8392ab;
            --sba-dark: #172b4d;
            --sba-light: #f7fafc;
            --sba-purple: #6f42c1;
            --sba-purple-light: #f6f2ff;
        }

        body {
            background-color: #f4f5f9;
            font-family: 'Open Sans', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            user-select: none;
            -webkit-user-select: none;
            min-height: 100vh;
        }

        /* Penyesuaian Rumus KaTeX agar Responsif di Layar HP */
        .katex {
            font-size: 1.08em;
        }
        .katex-display {
            overflow-x: auto;
            overflow-y: hidden;
            padding: 6px 2px;
            margin: 0.6em 0;
            max-width: 100%;
        }

        /* Header Navbar & Banner Ungu Gradasi */
        .navbar-cbt {
            background: linear-gradient(135deg, #6f42c1 0%, #825ee4 100%);
            box-shadow: 0 4px 15px rgba(111, 66, 193, 0.22);
        }

        /* Card Styling */
        .card-custom {
            border: none;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            background: #ffffff;
        }

        .header-gradient {
            background: linear-gradient(135deg, #6f42c1 0%, #825ee4 100%);
            color: white;
            border-top-left-radius: 16px;
            border-top-right-radius: 16px;
        }

        .text-sba-purple {
            color: #6f42c1 !important;
        }

        .badge-sba-purple {
            background-color: rgba(111, 66, 193, 0.12) !important;
            color: #6f42c1 !important;
        }

        .btn-sba-purple {
            background-color: #6f42c1 !important;
            border-color: #6f42c1 !important;
            color: #ffffff !important;
        }

        .btn-sba-purple:hover {
            background-color: #59339d !important;
            border-color: #59339d !important;
            color: #ffffff !important;
        }

        /* Styling Media / Gambar Soal & Kontrol Zoom / Reload */
        .soal-media-wrapper {
            background-color: #f8f6fc;
            border: 1px solid #e9e3f5;
            border-radius: 12px;
            padding: 12px;
            margin-bottom: 20px;
            text-align: center;
            position: relative;
        }

        .soal-media-img {
            max-height: 380px;
            max-width: 100%;
            object-fit: contain;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            cursor: zoom-in;
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }

        .soal-media-img:hover {
            box-shadow: 0 6px 18px rgba(111, 66, 193, 0.22);
        }

        .option-media-box {
            display: inline-flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 6px;
            max-width: 100%;
        }

        .option-media-img {
            max-height: 190px;
            max-width: 100%;
            object-fit: contain;
            border-radius: 8px;
            border: 1px solid #e9ecef;
            background-color: #fff;
            padding: 3px;
            cursor: zoom-in;
            transition: border-color 0.18s ease, box-shadow 0.18s ease;
        }

        .option-media-img:hover {
            border-color: #6f42c1;
            box-shadow: 0 4px 12px rgba(111, 66, 193, 0.18);
        }

        .media-action-bar {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 8px;
        }

        .btn-media-tool {
            font-size: 0.74rem;
            padding: 3px 10px;
            border-radius: 8px;
            background-color: #ffffff;
            border: 1px solid #d8cef0;
            color: #6f42c1;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.15s ease;
        }

        .btn-media-tool:hover {
            background-color: #6f42c1;
            border-color: #6f42c1;
            color: #ffffff;
        }

        .img-error-placeholder {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 16px 20px;
            border-radius: 10px;
            border: 1.5px dashed #dc3545;
            background-color: #fff5f5;
            color: #842029;
            font-size: 0.82rem;
            max-width: 100%;
        }

        /* Modal Zoom Lightbox Ala Marketplace (In-DOM, Aman Anti-Cheat) */
        .sba-zoom-overlay {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.92);
            z-index: 9999;
            display: none;
            flex-direction: column;
            backdrop-filter: blur(3px);
        }

        .sba-zoom-overlay.active {
            display: flex;
        }

        .sba-zoom-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 20px;
            background: rgba(15, 23, 42, 0.85);
            border-bottom: 1px solid rgba(255, 255, 255, 0.12);
            color: #ffffff;
            z-index: 2;
        }

        .sba-zoom-stage {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            position: relative;
            touch-action: none;
            cursor: grab;
        }

        .sba-zoom-stage.is-dragging {
            cursor: grabbing;
        }

        .sba-zoom-stage img {
            max-width: 92vw;
            max-height: 78vh;
            object-fit: contain;
            border-radius: 8px;
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.55);
            background: #ffffff;
            transform-origin: center center;
            transition: transform 0.12s ease-out;
            user-select: none;
            -webkit-user-drag: none;
        }

        .sba-zoom-stage.is-dragging img {
            transition: none;
        }

        .sba-zoom-controls {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 12px 16px;
            background: rgba(15, 23, 42, 0.88);
            border-top: 1px solid rgba(255, 255, 255, 0.12);
            z-index: 2;
        }

        /* Custom Radio & Checkbox Opsi Jawaban (Ungu Konsisten) */
        .option-card {
            border: 2px solid #e9ecef;
            border-radius: 12px;
            padding: 14px 18px;
            margin-bottom: 12px;
            cursor: pointer;
            transition: all 0.2s ease-in-out;
            background-color: #fff;
        }

        .option-card:hover {
            border-color: #6f42c1;
            background-color: #faf7ff;
            transform: translateY(-1px);
        }

        .option-card.selected-option {
            border-color: #6f42c1 !important;
            background-color: #f6f2ff !important;
            box-shadow: 0 3px 10px rgba(111, 66, 193, 0.14);
        }

        .option-badge {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background-color: #e9ecef;
            color: #495057;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 0.9rem;
            margin-right: 14px;
            flex-shrink: 0;
            transition: all 0.2s ease;
        }

        .selected-option .option-badge {
            background-color: #6f42c1;
            color: #ffffff;
        }

        /* Styling Pernyataan Benar / Salah (Satu Warna Ungu Netral + Ikon Radio) */
        .bs-statement-row {
            border: 2px solid #cbd5e1;
            border-radius: 12px;
            padding: 14px 16px;
            margin-bottom: 12px;
            background-color: #ffffff;
            transition: all 0.2s ease-in-out;
        }

        .bs-statement-row.bs-answered {
            border-color: #6f42c1;
            background-color: #f6f2ff;
            box-shadow: 0 3px 10px rgba(111, 66, 193, 0.12);
        }

        .bs-choice-btn {
            min-width: 104px;
            border-radius: 10px;
            font-weight: 700;
            font-size: 0.85rem;
            padding: 8px 14px;
            cursor: pointer;
            border: 2px solid #cbd5e1;
            background-color: #ffffff;
            color: #495057;
            transition: all 0.15s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            user-select: none;
        }

        .bs-choice-btn:hover {
            border-color: #6f42c1;
            background-color: #faf7ff;
            color: #6f42c1;
        }

        .bs-choice-btn .bs-radio-icon {
            font-size: 0.95rem;
            color: #8392ab;
            transition: color 0.15s ease;
        }

        .bs-choice-btn:hover .bs-radio-icon {
            color: #6f42c1;
        }

        .radio-bs:checked + .bs-choice-btn {
            background-color: #6f42c1;
            border-color: #6f42c1;
            color: #ffffff;
            box-shadow: 0 4px 10px rgba(111, 66, 193, 0.28);
        }

        .radio-bs:checked + .bs-choice-btn .bs-radio-icon {
            color: #ffffff;
        }

        /* Grid Navigasi Soal */
        .nav-grid-btn {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            font-weight: 700;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.15s ease;
            border: 2px solid #e9ecef;
            background-color: #fff;
            color: #495057;
        }

        .nav-grid-btn:hover {
            border-color: #6f42c1;
            color: #6f42c1;
        }

        .nav-grid-btn.active-grid {
            border-color: #6f42c1 !important;
            box-shadow: 0 0 0 3px rgba(111, 66, 193, 0.25);
        }

        .nav-grid-btn.btn-answered {
            background-color: #2dce89 !important;
            border-color: #2dce89 !important;
            color: #ffffff !important;
        }

        .nav-grid-btn.btn-partial {
            background-color: #f3ebff !important;
            border-color: #825ee4 !important;
            color: #6f42c1 !important;
        }

        .nav-grid-btn.btn-ragu {
            background-color: #fb6340 !important;
            border-color: #fb6340 !important;
            color: #ffffff !important;
        }

        /* Sticky Navigation Column */
        @media (min-width: 992px) {
            .sticky-sidebar {
                position: sticky;
                top: 90px;
            }
        }
    </style>
</head>
<body class="d-flex flex-column min-vh-100">

    {{-- ====================================================================== --}}
    {{-- TAMPILAN 1: PERSIAPAN ASESMEN --}}
    {{-- ====================================================================== --}}
    <div id="section-persiapan" class="container py-5 my-auto">
        <div class="row justify-content-center">
            <div class="col-md-8 col-lg-7">
                
                <div class="card card-custom overflow-hidden">
                    <div class="card-header header-gradient py-4 text-center">
                        <i class="fas fa-user-shield display-5 mb-2 opacity-8"></i>
                        <h4 class="mb-1 fw-bold text-white">PERSIAPAN ASESMEN DIGITAL</h4>
                        <p class="mb-0 text-white-50 text-sm">Smart Based Assessment System</p>
                    </div>
                    
                    <div class="card-body p-4 p-md-5">
                        <div class="bg-light border rounded-3 p-3 mb-4">
                            <div class="d-flex justify-content-between mb-2 border-bottom pb-2">
                                <span class="text-muted small"><i class="fas fa-user text-sba-purple me-2"></i>Nama Peserta:</span>
                                <span class="fw-bold text-dark">{{ $namaPeserta }}</span>
                            </div>
                            <div class="d-flex justify-content-between mb-2 border-bottom pb-2">
                                <span class="text-muted small"><i class="fas fa-book-open text-sba-purple me-2"></i>Judul Asesmen:</span>
                                <span class="fw-bold text-dark text-end">{{ $uji->judul }}</span>
                            </div>
                            <div class="d-flex justify-content-between {{ $uji->waktu_selesai ? 'mb-2 border-bottom pb-2' : '' }}">
                                <span class="text-muted small"><i class="fas fa-hourglass-half text-sba-purple me-2"></i>Durasi Ujian:</span>
                                <span class="fw-bold text-sba-purple">
                                    {{ $uji->durasi_menit > 0 ? $uji->durasi_menit . ' Menit' : 'Tanpa Batas Waktu' }}
                                </span>
                            </div>
                            @if($uji->waktu_selesai)
                                <div class="d-flex justify-content-between">
                                    <span class="text-muted small"><i class="fas fa-calendar-times text-danger me-2"></i>Jadwal Berakhir:</span>
                                    <span class="fw-bold text-danger">{{ $uji->waktu_selesai->format('d/m/Y H:i') }} WIB</span>
                                </div>
                            @endif
                        </div>

                        @if($uji->waktu_selesai && $uji->durasi_menit > 0 && $hasil->waktu_mulai->copy()->addMinutes($uji->durasi_menit)->gt($uji->waktu_selesai))
                            <div class="alert alert-warning border-0 rounded-3 p-3 mb-4" style="background-color: #fff8e1;">
                                <div class="d-flex align-items-center text-dark small">
                                    <i class="fas fa-clock text-warning fs-5 me-3"></i>
                                    <div>
                                        <strong>Perhatian Jadwal Berakhir:</strong> Sisa waktu pengerjaan mengikuti batas jadwal selesai ujian pada pukul <strong>{{ $uji->waktu_selesai->format('H:i') }} WIB</strong> dan akan terkumpul otomatis saat jadwal berakhir.
                                    </div>
                                </div>
                            </div>
                        @endif

                        @if(isset($jawabanTersimpan) && $jawabanTersimpan->count() > 0)
                            <div class="alert border-0 rounded-3 p-3 mb-4" style="background-color: #f3ebff;">
                                <div class="d-flex align-items-center text-sba-purple small">
                                    <i class="fas fa-history fs-5 me-3"></i>
                                    <div>
                                        <strong>Melanjutkan Sesi Sebelumnya:</strong> Sebanyak <strong>{{ $jawabanTersimpan->count() }} jawaban</strong> Anda telah dipulihkan otomatis. Sisa waktu mengikuti waktu mulai awal dan jadwal ujian.
                                    </div>
                                </div>
                            </div>
                        @endif

                        {{-- CARD DESKRIPSI ASESMEN (Tampil jika terisi > 10 karakter) --}}
                        @if(!empty($uji->deskripsi) && mb_strlen(trim($uji->deskripsi)) > 10)
                            <div class="card border rounded-3 p-3 mb-4 bg-white shadow-none">
                                <h6 class="fw-bold text-dark mb-2 small">
                                    <i class="fas fa-align-left text-sba-purple me-2"></i>Informasi Asesmen
                                </h6>
                                <div class="text-dark small mb-0 math-render-area" style="line-height: 1.6;">{{ $uji->deskripsi }}</div>
                            </div>
                        @endif

                        @if($uji->open_book)
                            <h6 class="fw-bold text-success mb-3">
                                <i class="fas fa-book-open me-2"></i>Mode Asesmen: Open Book
                            </h6>
                            
                            <div class="alert alert-success border-0 rounded-3 p-3 mb-4 bg-opacity-10" style="background-color: #e6f7ed;">
                                <ul class="text-dark small ps-3 mb-0" style="line-height: 1.6;">
                                    <li>Asesmen ini menggunakan <strong>Mode Open Book</strong>.</li>
                                    <li>Anda diperbolehkan membuka tab lain, catatan, atau referensi materi selama waktu ujian masih berjalan.</li>
                                    <li>Pastikan menekan tombol <strong>Kumpulkan Ujian</strong> sebelum durasi atau jadwal ujian berakhir.</li>
                                </ul>
                            </div>

                            <div class="form-check mb-4 bg-light p-3 rounded border">
                                <input class="form-check-input ms-1 border-secondary" type="checkbox" id="checkSetuju" style="transform: scale(1.2); cursor: pointer;">
                                <label class="form-check-label ms-3 text-sm text-dark fw-bold" for="checkSetuju" style="cursor: pointer;">
                                    Saya memahami petunjuk di atas dan siap memulai/melanjutkan ujian.
                                </label>
                            </div>
                        @else
                            <h6 class="fw-bold text-danger mb-3">
                                <i class="fas fa-exclamation-triangle me-2"></i>Peraturan & Keamanan
                            </h6>
                            
                            <div class="alert alert-danger border-0 rounded-3 p-3 mb-4 bg-opacity-10" style="background-color: #fce8e6;">
                                <ul class="text-dark small ps-3 mb-0" style="line-height: 1.6;">
                                    <li>Asesmen dikerjakan penuh dalam mode <strong>Layar Penuh (Fullscreen)</strong> pada perangkat yang mendukung.</li>
                                    <li>Setiap tindakan <strong>pindah tab, membuka aplikasi lain, atau keluar dari area ujian</strong> dianggap sebagai pelanggaran.</li>
                                    <li>Sisa toleransi pelanggaran Anda: <strong class="text-danger fs-6">{{ $uji->toleransi_pelanggaran }} kali</strong>. Melebihi batas akan membuat sistem mengunci ujian otomatis.</li>
                                </ul>
                            </div>

                            <div class="form-check mb-4 bg-light p-3 rounded border">
                                <input class="form-check-input ms-1 border-secondary" type="checkbox" id="checkSetuju" style="transform: scale(1.2); cursor: pointer;">
                                <label class="form-check-label ms-3 text-sm text-dark fw-bold" for="checkSetuju" style="cursor: pointer;">
                                    Saya memahami aturan dan siap memulai ujian.
                                </label>
                            </div>
                        @endif

                        <button type="button" id="btnMulaiUji" class="btn btn-secondary w-100 py-3 fw-bold rounded-3 shadow-sm text-white" disabled style="transition: all 0.3s ease;">
                            <i class="fas fa-play-circle me-2"></i> {{ (isset($jawabanTersimpan) && $jawabanTersimpan->count() > 0) ? 'LANJUTKAN ASESMEN SEKARANG' : 'MULAI ASESMEN SEKARANG' }}
                        </button>
                    </div>
                </div>

            </div>
        </div>
    </div>


    {{-- ====================================================================== --}}
    {{-- TAMPILAN 2: RUANG UJIAN (CBT ENGINE) --}}
    {{-- ====================================================================== --}}
    <div id="section-ujian" class="d-none d-flex flex-column min-vh-100 w-100">
        
        <!-- NAVBAR HEAD (UNGU GRADASI) -->
        <nav class="navbar navbar-expand navbar-cbt px-3 px-md-4 py-3 shadow-sm sticky-top">
            <div class="container-fluid">
                <div class="d-flex align-items-center" style="min-width: 0;">
                    <div class="bg-white text-sba-purple rounded-circle p-2 me-3 d-none d-md-block flex-shrink-0" style="width:40px; height:40px; text-align:center;">
                        <i class="fas fa-laptop-code"></i>
                    </div>
                    <div class="text-truncate">
                        <h6 class="mb-0 fw-bold text-white fs-6 text-truncate">{{ $uji->judul }}</h6>
                        <small class="text-white-50" style="font-size: 0.8rem;">
                            Peserta: <strong>{{ $namaPeserta }}</strong>
                            @if($uji->open_book)
                                <span class="badge bg-success ms-2">Open Book</span>
                            @endif
                        </small>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 gap-md-3 flex-shrink-0">
                    <span id="sync-status-badge" class="badge bg-white text-success px-2 py-2 rounded-3 shadow-sm d-none d-md-inline-flex align-items-center gap-1" style="font-size: 0.75rem;">
                        <i class="fas fa-check-circle"></i> <span>Tersimpan</span>
                    </span>
                    <button type="button" class="btn btn-light btn-sm px-2 px-md-3 py-2 rounded-3 shadow-sm fw-bold text-sba-purple d-inline-flex align-items-center gap-1" id="btnReloadHalaman" title="Muat Ulang Halaman Ujian (Jika Gambar / Halaman Gagal Dimuat)">
                        <i class="fas fa-sync-alt"></i>
                        <span class="d-none d-sm-inline">Muat Ulang</span>
                    </button>
                    <div class="bg-white text-dark px-2 px-md-3 py-2 rounded-3 shadow-sm fw-bold border">
                        <i class="fas fa-clock text-danger me-1 me-md-2"></i><span id="timer-countdown">--:--:--</span>
                    </div>
                    <button type="button" class="btn btn-light btn-sm rounded-circle p-2" id="btnFullscreen" title="Mode Layar Penuh" style="width:38px; height:38px;">
                        <i class="fas fa-expand text-sba-purple"></i>
                    </button>
                </div>
            </div>
        </nav>

        <!-- KONTEN UTAMA -->
        <div class="container-fluid py-4 px-4 flex-grow-1">
            <div class="row">
                
                <!-- PANELS SOAL -->
                <div class="col-lg-8 mb-4">
                    <form id="form-pengerjaan">
                        @csrf
                        @foreach($soals as $index => $soal)
                            @php
                                $savedItem = isset($jawabanTersimpan) ? $jawabanTersimpan->get($soal->id) : null;
                                $savedVal = $savedItem ? $savedItem->jawaban : null;
                                $isSavedRagu = $savedItem ? (bool) $savedItem->ragu_ragu : false;
                                $savedArr = (in_array($soal->tipe, ['pg_kompleks', 'benar_salah']) && $savedVal)
                                    ? (is_array($savedVal) ? $savedVal : (json_decode((string) $savedVal, true) ?? []))
                                    : [];

                                $opsiTeksList = is_array($soal->opsi_jawaban) ? $soal->opsi_jawaban : [];
                                $opsiMediaList = is_array($soal->opsi_media) ? $soal->opsi_media : [];
                                $jumlahSlotOpsi = max(count($opsiTeksList), count($opsiMediaList));
                            @endphp

                            <div class="card card-custom soal-item-pane mb-4 {{ $index === 0 ? '' : 'd-none' }}" data-index="{{ $index }}" data-soal-id="{{ $soal->id }}" data-soal-tipe="{{ $soal->tipe }}">
                                
                                <div class="card-header bg-white py-3 px-4 border-bottom d-flex justify-content-between align-items-center">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge badge-sba-purple fw-bold px-3 py-2 rounded-pill" style="font-size: 0.85rem;">
                                            Soal Nomor {{ $index + 1 }}
                                        </span>
                                        @if($soal->tipe === 'benar_salah')
                                            <span class="badge badge-sba-purple fw-bold px-3 py-2 rounded-pill" style="font-size: 0.8rem;">
                                                Pernyataan Benar / Salah
                                            </span>
                                        @endif
                                    </div>
                                    <span class="text-muted small">Bobot: <strong class="text-dark">{{ $soal->bobot_nilai }} Poin</strong></span>
                                </div>
                                
                                <div class="card-body p-4">
                                    
                                    {{-- 1. MEDIA GAMBAR SOAL (DITAMPILKAN SEBELUM TEKS SOAL) --}}
                                    @if(!empty($soal->media))
                                        <div class="soal-media-wrapper" data-media-container>
                                            <img src="{{ asset('storage/' . $soal->media) }}"
                                                 data-original-src="{{ asset('storage/' . $soal->media) }}"
                                                 data-caption="Gambar Soal Nomor {{ $index + 1 }}"
                                                 alt="Gambar Soal {{ $index + 1 }}"
                                                 class="soal-media-img sba-zoomable-img">
                                            <div class="img-error-placeholder d-none" data-error-box>
                                                <span><i class="fas fa-image me-1"></i> Gambar soal gagal dimuat karena koneksi.</span>
                                                <button type="button" class="btn btn-sm btn-danger px-3 rounded-3 btn-reload-single-img">
                                                    <i class="fas fa-sync-alt me-1"></i> Muat Ulang Gambar
                                                </button>
                                            </div>
                                            <div class="d-block" data-media-tools>
                                                <div class="media-action-bar">
                                                    <button type="button" class="btn-media-tool btn-open-zoom">
                                                        <i class="fas fa-search-plus"></i> Perbesar Gambar
                                                    </button>
                                                    <button type="button" class="btn-media-tool btn-reload-single-img" title="Muat ulang gambar ini saja">
                                                        <i class="fas fa-sync-alt"></i> Muat Ulang Gambar
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    @endif

                                    {{-- 2. TEKS PERTANYAAN / STIMULUS BACAAN --}}
                                    <div class="mb-4 text-dark fs-6 math-render-area" style="line-height: 1.7; font-weight: 500;">{{ $soal->pertanyaan }}</div>

                                    {{-- 3. OPSI JAWABAN (TEKS &/ATAU GAMBAR + PEMULIHAN JAWABAN TERSIMPAN) --}}
                                    <div class="options-container">
                                        @if($soal->tipe === 'pg')
                                            @for($optIndex = 0; $optIndex < $jumlahSlotOpsi; $optIndex++)
                                                @php
                                                    $opsiTeks = trim((string) ($opsiTeksList[$optIndex] ?? ''));
                                                    $opsiMediaPath = $opsiMediaList[$optIndex] ?? null;
                                                @endphp
                                                @if($opsiTeks !== '' || !empty($opsiMediaPath))
                                                    @php
                                                        $isChecked = ($savedVal !== null && (string) $savedVal === (string) $optIndex);
                                                    @endphp
                                                    <div class="option-card d-flex align-items-center {{ $isChecked ? 'selected-option' : '' }}">
                                                        <input class="form-check-input d-none radio-jawaban" type="radio" name="jawaban_{{ $soal->id }}" value="{{ $optIndex }}" id="opt_{{ $soal->id }}_{{ $optIndex }}" data-soal-id="{{ $soal->id }}" {{ $isChecked ? 'checked' : '' }}>
                                                        <label class="w-100 d-flex align-items-center m-0 cursor-pointer text-dark" for="opt_{{ $soal->id }}_{{ $optIndex }}">
                                                            <div class="option-badge">{{ chr(65 + $optIndex) }}</div>
                                                            <div class="flex-grow-1" style="min-width: 0;">
                                                                @if($opsiTeks !== '')
                                                                    <div class="math-render-area" style="line-height: 1.5;">{{ $opsiTeks }}</div>
                                                                @endif
                                                                @if(!empty($opsiMediaPath))
                                                                    <div class="{{ $opsiTeks !== '' ? 'mt-2' : '' }} option-media-box" data-media-container>
                                                                        <img src="{{ asset('storage/' . $opsiMediaPath) }}"
                                                                             data-original-src="{{ asset('storage/' . $opsiMediaPath) }}"
                                                                             data-caption="Soal {{ $index + 1 }} - Opsi {{ chr(65 + $optIndex) }}"
                                                                             alt="Gambar Opsi {{ chr(65 + $optIndex) }}"
                                                                             class="option-media-img sba-zoomable-img">
                                                                        <div class="img-error-placeholder d-none" data-error-box>
                                                                            <span><i class="fas fa-image me-1"></i> Gambar opsi gagal dimuat.</span>
                                                                            <button type="button" class="btn btn-sm btn-danger px-2 py-1 rounded-3 btn-reload-single-img">
                                                                                <i class="fas fa-sync-alt me-1"></i> Muat Ulang Gambar
                                                                            </button>
                                                                        </div>
                                                                        <div class="media-action-bar mt-1" data-media-tools>
                                                                            <button type="button" class="btn-media-tool btn-open-zoom">
                                                                                <i class="fas fa-search-plus"></i> Perbesar
                                                                            </button>
                                                                            <button type="button" class="btn-media-tool btn-reload-single-img" title="Muat ulang gambar opsi ini">
                                                                                <i class="fas fa-sync-alt"></i> Muat Ulang
                                                                            </button>
                                                                        </div>
                                                                    </div>
                                                                @endif
                                                            </div>
                                                        </label>
                                                    </div>
                                                @endif
                                            @endfor

                                        @elseif($soal->tipe === 'pg_kompleks')
                                            <div class="alert py-2 px-3 text-xs mb-3 border-0 text-sba-purple fw-bold" style="background-color: #f3ebff;">
                                                <i class="fas fa-info-circle me-1"></i> Jawaban kompleks: Pilih satu atau lebih pilihan yang menurut Anda benar.
                                            </div>
                                            @for($optIndex = 0; $optIndex < $jumlahSlotOpsi; $optIndex++)
                                                @php
                                                    $opsiTeks = trim((string) ($opsiTeksList[$optIndex] ?? ''));
                                                    $opsiMediaPath = $opsiMediaList[$optIndex] ?? null;
                                                @endphp
                                                @if($opsiTeks !== '' || !empty($opsiMediaPath))
                                                    @php
                                                        $isChecked = in_array((string) $optIndex, array_map('strval', $savedArr));
                                                    @endphp
                                                    <div class="option-card d-flex align-items-center {{ $isChecked ? 'selected-option' : '' }}">
                                                        <input class="form-check-input me-3 checkbox-jawaban" type="checkbox" name="jawaban_{{ $soal->id }}[]" value="{{ $optIndex }}" id="opt_{{ $soal->id }}_{{ $optIndex }}" data-soal-id="{{ $soal->id }}" style="transform: scale(1.2);" {{ $isChecked ? 'checked' : '' }}>
                                                        <label class="w-100 d-flex align-items-center m-0 cursor-pointer text-dark" for="opt_{{ $soal->id }}_{{ $optIndex }}">
                                                            <div class="option-badge">{{ chr(65 + $optIndex) }}</div>
                                                            <div class="flex-grow-1" style="min-width: 0;">
                                                                @if($opsiTeks !== '')
                                                                    <div class="math-render-area" style="line-height: 1.5;">{{ $opsiTeks }}</div>
                                                                @endif
                                                                @if(!empty($opsiMediaPath))
                                                                    <div class="{{ $opsiTeks !== '' ? 'mt-2' : '' }} option-media-box" data-media-container>
                                                                        <img src="{{ asset('storage/' . $opsiMediaPath) }}"
                                                                             data-original-src="{{ asset('storage/' . $opsiMediaPath) }}"
                                                                             data-caption="Soal {{ $index + 1 }} - Opsi {{ chr(65 + $optIndex) }}"
                                                                             alt="Gambar Opsi {{ chr(65 + $optIndex) }}"
                                                                             class="option-media-img sba-zoomable-img">
                                                                        <div class="img-error-placeholder d-none" data-error-box>
                                                                            <span><i class="fas fa-image me-1"></i> Gambar opsi gagal dimuat.</span>
                                                                            <button type="button" class="btn btn-sm btn-danger px-2 py-1 rounded-3 btn-reload-single-img">
                                                                                <i class="fas fa-sync-alt me-1"></i> Muat Ulang Gambar
                                                                            </button>
                                                                        </div>
                                                                        <div class="media-action-bar mt-1" data-media-tools>
                                                                            <button type="button" class="btn-media-tool btn-open-zoom">
                                                                                <i class="fas fa-search-plus"></i> Perbesar
                                                                            </button>
                                                                            <button type="button" class="btn-media-tool btn-reload-single-img" title="Muat ulang gambar opsi ini">
                                                                                <i class="fas fa-sync-alt"></i> Muat Ulang
                                                                            </button>
                                                                        </div>
                                                                    </div>
                                                                @endif
                                                            </div>
                                                        </label>
                                                    </div>
                                                @endif
                                            @endfor

                                        @elseif($soal->tipe === 'benar_salah')
                                            @php
                                                $pernyataanList = is_array($soal->opsi_jawaban) ? $soal->opsi_jawaban : [];
                                                $totalPernyataan = count($pernyataanList);
                                            @endphp
                                            <div class="alert py-2 px-3 small mb-3 border-0 text-sba-purple fw-bold d-flex justify-content-between align-items-center flex-wrap gap-2" style="background-color: #f3ebff;">
                                                <span>
                                                    <i class="fas fa-check-double me-1"></i> Tentukan <strong>Benar</strong> atau <strong>Salah</strong> untuk setiap pernyataan di bawah ini.
                                                </span>
                                                <span class="badge text-white bs-progress-badge" style="background-color: #6f42c1;" data-soal-id="{{ $soal->id }}">
                                                    Terjawab: 0 / {{ $totalPernyataan }} pernyataan
                                                </span>
                                            </div>

                                            <div class="bs-statements-container" data-soal-id="{{ $soal->id }}" data-total-statements="{{ $totalPernyataan }}">
                                                @foreach($pernyataanList as $stmtIndex => $stmtItem)
                                                    @php
                                                        $teksPernyataan = is_array($stmtItem) ? ($stmtItem['teks'] ?? '') : (string) $stmtItem;
                                                        $savedChoice = strtolower(trim((string) ($savedArr[$stmtIndex] ?? '')));
                                                        $isAnsweredRow = in_array($savedChoice, ['benar', 'salah'], true);
                                                    @endphp
                                                    <div class="bs-statement-row {{ $isAnsweredRow ? 'bs-answered' : '' }}" data-stmt-index="{{ $stmtIndex }}">
                                                        <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
                                                            <div class="d-flex align-items-start flex-grow-1" style="min-width: 0;">
                                                                <span class="badge bg-secondary bg-opacity-10 text-dark fw-bold me-3 mt-1 px-2 py-1" style="min-width: 28px;">
                                                                    {{ $stmtIndex + 1 }}.
                                                                </span>
                                                                <div class="text-dark math-render-area" style="line-height: 1.6; min-width: 0;">{{ $teksPernyataan }}</div>
                                                            </div>

                                                            <div class="d-flex align-items-center gap-2 flex-shrink-0 justify-content-end">
                                                                <div>
                                                                    <input type="radio"
                                                                           class="d-none radio-bs radio-bs-benar"
                                                                           name="bs_{{ $soal->id }}_{{ $stmtIndex }}"
                                                                           id="bs_{{ $soal->id }}_{{ $stmtIndex }}_benar"
                                                                           value="benar"
                                                                           data-soal-id="{{ $soal->id }}"
                                                                           data-stmt-index="{{ $stmtIndex }}"
                                                                           {{ $savedChoice === 'benar' ? 'checked' : '' }}>
                                                                    <label class="bs-choice-btn bs-choice-btn-benar mb-0" for="bs_{{ $soal->id }}_{{ $stmtIndex }}_benar">
                                                                        <i class="{{ $savedChoice === 'benar' ? 'fas fa-dot-circle' : 'far fa-circle' }} bs-radio-icon"></i>
                                                                        <span>Benar</span>
                                                                    </label>
                                                                </div>

                                                                <div>
                                                                    <input type="radio"
                                                                           class="d-none radio-bs radio-bs-salah"
                                                                           name="bs_{{ $soal->id }}_{{ $stmtIndex }}"
                                                                           id="bs_{{ $soal->id }}_{{ $stmtIndex }}_salah"
                                                                           value="salah"
                                                                           data-soal-id="{{ $soal->id }}"
                                                                           data-stmt-index="{{ $stmtIndex }}"
                                                                           {{ $savedChoice === 'salah' ? 'checked' : '' }}>
                                                                    <label class="bs-choice-btn bs-choice-btn-salah mb-0" for="bs_{{ $soal->id }}_{{ $stmtIndex }}_salah">
                                                                        <i class="{{ $savedChoice === 'salah' ? 'fas fa-dot-circle' : 'far fa-circle' }} bs-radio-icon"></i>
                                                                        <span>Salah</span>
                                                                    </label>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>

                                        @elseif($soal->tipe === 'esai')
                                            <div class="form-group">
                                                <label class="form-label text-muted small fw-bold">Tuliskan Jawaban Uraian Anda:</label>
                                                <textarea class="form-control text-area-esai border p-3 rounded-3" rows="6" placeholder="Ketik jawaban esai secara rinci di sini..." data-soal-id="{{ $soal->id }}">{{ $savedVal ?? '' }}</textarea>
                                            </div>
                                        @endif
                                    </div>
                                </div>

                                <div class="card-footer bg-white py-3 px-4 d-flex justify-content-between align-items-center border-top">
                                    <button type="button" class="btn btn-outline-secondary px-4 rounded-3 btn-prev" {{ $index === 0 ? 'disabled' : '' }}>
                                        <i class="fas fa-chevron-left me-2"></i> Sebelumnya
                                    </button>
                                    
                                    <div class="form-check d-flex align-items-center m-0">
                                        <input class="form-check-input me-2 check-ragu" type="checkbox" id="ragu_{{ $soal->id }}" data-soal-id="{{ $soal->id }}" style="transform: scale(1.2); cursor: pointer;" {{ $isSavedRagu ? 'checked' : '' }}>
                                        <label class="form-check-label text-xs fw-bold text-warning cursor-pointer" for="ragu_{{ $soal->id }}">
                                            Ragu-Ragu
                                        </label>
                                    </div>

                                    @if($index < count($soals) - 1)
                                        <button type="button" class="btn btn-sba-purple px-4 rounded-3 btn-next">
                                            Selanjutnya <i class="fas fa-chevron-right ms-2"></i>
                                        </button>
                                    @else
                                        <button type="button" class="btn btn-success px-4 rounded-3 fw-bold" data-bs-toggle="modal" data-bs-target="#modalFinalisasi">
                                            <i class="fas fa-check-circle me-2"></i> Selesai
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </form>
                </div>

                <!-- NAVIGASI NOMOR SOAL -->
                <div class="col-lg-4">
                    <div class="sticky-sidebar">
                        <div class="card card-custom mb-3">
                            <div class="card-header bg-white py-3 px-4 border-bottom">
                                <h6 class="fw-bold mb-0 text-dark"><i class="fas fa-th me-2 text-sba-purple"></i> Navigasi Soal</h6>
                            </div>
                            <div class="card-body p-3">
                                <div class="d-flex flex-wrap gap-2 justify-content-center" id="nav-grid-container">
                                    @foreach($soals as $index => $soal)
                                        <button type="button" class="nav-grid-btn {{ $index === 0 ? 'active-grid' : '' }}" data-target-index="{{ $index }}" id="grid_btn_{{ $index }}">
                                            {{ $index + 1 }}
                                        </button>
                                    @endforeach
                                </div>
                                <hr class="my-3 opacity-2">
                                <div class="d-flex flex-wrap justify-content-between gap-2 text-xs text-muted px-2">
                                    <div><span class="badge bg-success rounded-circle p-1 me-1">&nbsp;</span> Terjawab</div>
                                    <div><span class="badge rounded-circle p-1 me-1" style="background-color: #825ee4;">&nbsp;</span> Sebagian</div>
                                    <div><span class="badge bg-warning rounded-circle p-1 me-1">&nbsp;</span> Ragu-Ragu</div>
                                    <div><span class="badge bg-light text-dark border rounded-circle p-1 me-1">&nbsp;</span> Belum</div>
                                </div>
                            </div>
                        </div>

                        <div class="d-grid">
                            <button type="button" class="btn btn-danger py-3 fw-bold rounded-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalFinalisasi">
                                <i class="fas fa-paper-plane me-2"></i> KUMPULKAN UJIAN
                            </button>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <!-- MODAL ZOOM GAMBAR LIGHTBOX (IN-DOM OVERLAY) -->
    <div id="sbaZoomOverlay" class="sba-zoom-overlay" role="dialog" aria-modal="true" aria-label="Perbesar Gambar Soal">
        <div class="sba-zoom-topbar">
            <div class="d-flex align-items-center gap-2 text-truncate">
                <i class="fas fa-search-plus text-info"></i>
                <span id="sbaZoomCaption" class="fw-bold small text-truncate">Pratinjau Gambar</span>
            </div>
            <button type="button" id="btnZoomClose" class="btn btn-sm btn-outline-light rounded-3 px-3">
                <i class="fas fa-times me-1"></i> Tutup
            </button>
        </div>
        <div id="sbaZoomStage" class="sba-zoom-stage">
            <img id="sbaZoomImage" src="" alt="Perbesar Gambar">
        </div>
        <div class="sba-zoom-controls">
            <button type="button" id="btnZoomOut" class="btn btn-sm btn-light rounded-3 px-3 fw-bold" title="Perkecil">
                <i class="fas fa-search-minus"></i>
            </button>
            <span id="sbaZoomLevelText" class="badge bg-dark border border-secondary px-3 py-2">100%</span>
            <button type="button" id="btnZoomIn" class="btn btn-sm btn-light rounded-3 px-3 fw-bold" title="Perbesar">
                <i class="fas fa-search-plus"></i>
            </button>
            <button type="button" id="btnZoomReset" class="btn btn-sm btn-outline-light rounded-3 px-3" title="Ukuran Awal">
                Reset
            </button>
        </div>
    </div>

    <!-- MODAL FINALISASI -->
    <div class="modal fade" id="modalFinalisasi" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 card-custom">
                <div class="modal-header header-gradient">
                    <h5 class="modal-title fw-bold text-white"><i class="fas fa-clipboard-check me-2"></i> Finalisasi Ujian</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <p class="text-muted small">Pastikan semua soal telah terjawab dengan benar sebelum menyelesaikan ujian.</p>
                    <div class="row g-2 mb-3 text-center">
                        <div class="col-4">
                            <div class="p-3 bg-light rounded-3 border">
                                <span class="d-block text-muted small">Total Soal</span>
                                <strong class="fs-4 text-dark">{{ count($soals) }}</strong>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="p-3 bg-light rounded-3 border">
                                <span class="d-block text-muted small">Terjawab</span>
                                <strong class="fs-4 text-success" id="stat-terjawab">0</strong>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="p-3 bg-light rounded-3 border">
                                <span class="d-block text-muted small">Belum</span>
                                <strong class="fs-4 text-danger" id="stat-belum">0</strong>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light px-4 py-3 border-0">
                    <button type="button" class="btn btn-outline-secondary px-4 rounded-3" data-bs-dismiss="modal">Kembali</button>
                    <form action="{{ route('sba.uji.selesai', $uji->id) }}" method="POST" id="form-finalisasi">
                        @csrf
                        <input type="hidden" name="hasil_id" value="{{ $hasil->id }}">
                        <button type="submit" class="btn btn-success px-4 fw-bold rounded-3">Ya, Kumpulkan</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL PERINGATAN PELANGGARAN -->
    <div class="modal fade" id="modalPelanggaran" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 card-custom">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title fw-bold"><i class="fas fa-exclamation-triangle me-2"></i> PERINGATAN PELANGGARAN</h5>
                </div>
                <div class="modal-body p-4 text-center">
                    <p class="fs-6 text-dark mb-2" id="text-pesan-pelanggaran">Anda terdeteksi keluar dari area ujian!</p>
                    <div class="alert alert-warning py-2 mb-0 border-0 rounded-3">
                        Sisa toleransi kesempatan Anda: <strong id="text-sisa-toleransi" class="fs-5 text-danger">0</strong> kali lagi.
                    </div>
                </div>
                <div class="modal-footer bg-light justify-content-center border-0">
                    <button type="button" class="btn btn-danger px-4 fw-bold rounded-3" id="btnKembaliUjian">
                        <i class="fas fa-expand me-2"></i> Kembalikan Layar Penuh & Lanjutkan
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL DISKUALIFIKASI / GAGAL UJIAN -->
    <div class="modal fade" id="modalGagal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 card-custom">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold text-danger"><i class="fas fa-user-slash me-2"></i> UJIAN DIBATALKAN</h5>
                </div>
                <div class="modal-body p-4 text-center">
                    <i class="fas fa-times-circle text-danger display-3 mb-3"></i>
                    <h5 class="fw-bold text-dark">Batas Toleransi Terlampaui</h5>
                    <p class="text-muted small mb-0" id="text-pesan-gagal">Anda telah melewati batas toleransi pelanggaran. Ujian dihentikan secara otomatis.</p>
                </div>
                <div class="modal-footer bg-light justify-content-center border-0">
                    <button type="button" class="btn btn-secondary px-4 fw-bold rounded-3" id="btnKeluarPortal">
                        Kembali ke Portal
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const checkSetuju = document.getElementById('checkSetuju');
            const btnMulaiUji = document.getElementById('btnMulaiUji');
            const secPersiapan = document.getElementById('section-persiapan');
            const secUjian = document.getElementById('section-ujian');
            const btnFullscreen = document.getElementById('btnFullscreen');
            const btnKembaliUjian = document.getElementById('btnKembaliUjian');
            const btnReloadHalaman = document.getElementById('btnReloadHalaman');
            const syncStatusBadge = document.getElementById('sync-status-badge');

            const simpanEndpointUrl = "{{ route('sba.uji.simpan', $uji->id) }}";
            const localStorageKey = "sba_ujian_draft_{{ $uji->id }}_{{ $hasil->id }}";

            // --- RENDER FORMAT TEKS (B/I/U/SUB/SUP) & RUMUS MATEMATIKA (KATEX) TANPA BENTROK ---
            function buildSafeRichHtmlWithMathTokens(rawText) {
                const mathTokens = [];
                const protectedText = rawText.replace(/(\$\$[\s\S]+?\$\$|\$[^$\n]+?\$)/g, function(match) {
                    const token = `@@MATH_TOKEN_${mathTokens.length}@@`;
                    mathTokens.push(match);
                    return token;
                });

                let safeHtml = protectedText
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;');

                safeHtml = safeHtml.replace(/&lt;(\/?(b|i|u|sub|sup|strong|em))&gt;/gi, '<$1>');
                safeHtml = safeHtml.replace(/\n/g, '<br>');

                safeHtml = safeHtml.replace(/@@MATH_TOKEN_(\d+)@@/g, function(_, idx) {
                    return mathTokens[Number(idx)] ?? '';
                });

                return safeHtml;
            }

            function renderAllRichTextAndKatex() {
                document.querySelectorAll('.math-render-area').forEach(el => {
                    if (el.dataset.richFormatted !== '1') {
                        const rawText = el.textContent || '';
                        el.innerHTML = buildSafeRichHtmlWithMathTokens(rawText);
                        el.dataset.richFormatted = '1';
                    }

                    if (el.dataset.katexRendered !== '1' && typeof renderMathInElement === 'function') {
                        if ((el.textContent || '').includes('$')) {
                            renderMathInElement(el, {
                                delimiters: [
                                    { left: '$$', right: '$$', display: true },
                                    { left: '$', right: '$', display: false }
                                ],
                                throwOnError: false
                            });
                        }
                        el.dataset.katexRendered = '1';
                    }
                });
            }

            window.addEventListener('load', renderAllRichTextAndKatex);
            renderAllRichTextAndKatex();
            
            const isOpenBook = {{ $uji->open_book ? 'true' : 'false' }};
            let isUjianDimulai = false;
            let isLockedGagal = false;
            let isSubmittingFinal = false;
            let isIntentionalReload = false;

            const initialRemainingSeconds = {{ $sisaDetikAwal !== null ? (int) $sisaDetikAwal : 'null' }};
            const clientPageLoadTimestamp = Date.now();

            const docEl = document.documentElement;
            const isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) ||
                (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
            const supportsFullscreen = !isIOS && Boolean(
                (docEl.requestFullscreen || docEl.webkitRequestFullscreen || docEl.msRequestFullscreen) &&
                (document.fullscreenEnabled || document.webkitFullscreenEnabled || document.msFullscreenEnabled)
            );

            if (!supportsFullscreen) {
                if (btnFullscreen) {
                    btnFullscreen.classList.add('d-none');
                }
                if (btnKembaliUjian) {
                    btnKembaliUjian.innerHTML = '<i class="fas fa-play me-2"></i> Lanjutkan Ujian';
                }
            }

            // --- MODAL ZOOM GAMBAR LIGHTBOX & RELOAD PER GAMBAR ---
            const zoomOverlay = document.getElementById('sbaZoomOverlay');
            const zoomStage = document.getElementById('sbaZoomStage');
            const zoomImage = document.getElementById('sbaZoomImage');
            const zoomCaption = document.getElementById('sbaZoomCaption');
            const zoomLevelText = document.getElementById('sbaZoomLevelText');
            const btnZoomIn = document.getElementById('btnZoomIn');
            const btnZoomOut = document.getElementById('btnZoomOut');
            const btnZoomReset = document.getElementById('btnZoomReset');
            const btnZoomClose = document.getElementById('btnZoomClose');

            let currentZoomScale = 1;
            let panOffsetX = 0;
            let panOffsetY = 0;
            let isPanning = false;
            let panStartX = 0;
            let panStartY = 0;

            function applyZoomTransform() {
                if (!zoomImage) return;
                if (currentZoomScale <= 1) {
                    panOffsetX = 0;
                    panOffsetY = 0;
                }
                zoomImage.style.transform = `translate(${panOffsetX}px, ${panOffsetY}px) scale(${currentZoomScale})`;
                if (zoomLevelText) {
                    zoomLevelText.textContent = `${Math.round(currentZoomScale * 100)}%`;
                }
            }

            function openImageZoomModal(imgEl) {
                if (!zoomOverlay || !zoomImage || !imgEl || imgEl.classList.contains('d-none')) return;
                currentZoomScale = 1;
                panOffsetX = 0;
                panOffsetY = 0;
                zoomImage.src = imgEl.currentSrc || imgEl.src;
                if (zoomCaption) {
                    zoomCaption.textContent = imgEl.dataset.caption || imgEl.alt || 'Pratinjau Gambar';
                }
                applyZoomTransform();
                zoomOverlay.classList.add('active');
            }

            function closeImageZoomModal() {
                if (!zoomOverlay) return;
                zoomOverlay.classList.remove('active');
                currentZoomScale = 1;
                panOffsetX = 0;
                panOffsetY = 0;
            }

            function adjustZoom(delta) {
                currentZoomScale = Math.min(4, Math.max(0.5, +(currentZoomScale + delta).toFixed(2)));
                applyZoomTransform();
            }

            btnZoomIn?.addEventListener('click', () => adjustZoom(0.25));
            btnZoomOut?.addEventListener('click', () => adjustZoom(-0.25));
            btnZoomReset?.addEventListener('click', () => {
                currentZoomScale = 1;
                panOffsetX = 0;
                panOffsetY = 0;
                applyZoomTransform();
            });
            btnZoomClose?.addEventListener('click', closeImageZoomModal);

            zoomStage?.addEventListener('click', function(e) {
                if (e.target === zoomStage) {
                    closeImageZoomModal();
                }
            });

            zoomStage?.addEventListener('wheel', function(e) {
                e.preventDefault();
                adjustZoom(e.deltaY < 0 ? 0.2 : -0.2);
            }, { passive: false });

            zoomStage?.addEventListener('pointerdown', function(e) {
                if (e.target !== zoomImage || currentZoomScale <= 1) return;
                isPanning = true;
                panStartX = e.clientX - panOffsetX;
                panStartY = e.clientY - panOffsetY;
                zoomStage.classList.add('is-dragging');
                zoomStage.setPointerCapture(e.pointerId);
            });

            zoomStage?.addEventListener('pointermove', function(e) {
                if (!isPanning) return;
                panOffsetX = e.clientX - panStartX;
                panOffsetY = e.clientY - panStartY;
                applyZoomTransform();
            });

            function stopPanning(e) {
                if (!isPanning) return;
                isPanning = false;
                zoomStage?.classList.remove('is-dragging');
                if (e && e.pointerId !== undefined) {
                    try { zoomStage?.releasePointerCapture(e.pointerId); } catch (err) {}
                }
            }

            zoomStage?.addEventListener('pointerup', stopPanning);
            zoomStage?.addEventListener('pointercancel', stopPanning);

            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && zoomOverlay?.classList.contains('active')) {
                    closeImageZoomModal();
                }
            });

            // Penanganan Error Gambar (Tanpa Auto-Retry) & Reload Manual Per Gambar
            function markImageAsFailed(imgEl) {
                const container = imgEl.closest('[data-media-container]');
                if (!container) return;
                const errorBox = container.querySelector('[data-error-box]');
                const mediaTools = container.querySelector('[data-media-tools]');
                imgEl.classList.add('d-none');
                if (errorBox) errorBox.classList.remove('d-none');
                if (mediaTools) mediaTools.classList.add('d-none');
            }

            function markImageAsLoaded(imgEl) {
                const container = imgEl.closest('[data-media-container]');
                if (!container) return;
                const errorBox = container.querySelector('[data-error-box]');
                const mediaTools = container.querySelector('[data-media-tools]');
                imgEl.classList.remove('d-none');
                if (errorBox) errorBox.classList.add('d-none');
                if (mediaTools) mediaTools.classList.remove('d-none');
            }

            function reloadSingleImage(container) {
                if (!container) return;
                const imgEl = container.querySelector('img.sba-zoomable-img');
                if (!imgEl) return;

                const baseSrc = imgEl.dataset.originalSrc || imgEl.getAttribute('src');
                if (!baseSrc) return;

                const separator = baseSrc.includes('?') ? '&' : '?';
                const reloadBtns = container.querySelectorAll('.btn-reload-single-img');
                reloadBtns.forEach(btn => {
                    btn.disabled = true;
                    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Memuat...';
                });

                imgEl.onload = function() {
                    markImageAsLoaded(imgEl);
                    reloadBtns.forEach(btn => {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="fas fa-sync-alt me-1"></i> Muat Ulang Gambar';
                    });
                };

                imgEl.onerror = function() {
                    markImageAsFailed(imgEl);
                    reloadBtns.forEach(btn => {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="fas fa-sync-alt me-1"></i> Muat Ulang Gambar';
                    });
                };

                imgEl.src = `${baseSrc}${separator}reload=${Date.now()}`;
            }

            document.querySelectorAll('img.sba-zoomable-img').forEach(imgEl => {
                if (imgEl.complete && imgEl.naturalWidth === 0) {
                    markImageAsFailed(imgEl);
                }
                imgEl.addEventListener('error', function() {
                    markImageAsFailed(this);
                });
                imgEl.addEventListener('load', function() {
                    markImageAsLoaded(this);
                });
            });

            // Delegasi Klik Gambar & Tombol Media (Mencegah Toggle Radio/Checkbox Saat Klik Gambar Opsi)
            document.addEventListener('click', function(e) {
                const zoomImg = e.target.closest('img.sba-zoomable-img');
                if (zoomImg) {
                    e.preventDefault();
                    e.stopPropagation();
                    openImageZoomModal(zoomImg);
                    return;
                }

                const btnZoom = e.target.closest('.btn-open-zoom');
                if (btnZoom) {
                    e.preventDefault();
                    e.stopPropagation();
                    const container = btnZoom.closest('[data-media-container]');
                    const imgEl = container?.querySelector('img.sba-zoomable-img');
                    if (imgEl) openImageZoomModal(imgEl);
                    return;
                }

                const btnReloadImg = e.target.closest('.btn-reload-single-img');
                if (btnReloadImg) {
                    e.preventDefault();
                    e.stopPropagation();
                    const container = btnReloadImg.closest('[data-media-container]');
                    reloadSingleImage(container);
                }
            });

            // --- SCREEN WAKE LOCK (MENCEGAH LAYAR ANDROID SLEEP SAAT UJIAN) ---
            let wakeLockSentinel = null;
            let fallbackVideoEl = null;

            function startFallbackNoSleepVideo() {
                try {
                    if (!fallbackVideoEl) {
                        const canvas = document.createElement('canvas');
                        canvas.width = 2;
                        canvas.height = 2;
                        const ctx = canvas.getContext('2d');
                        if (ctx) {
                            ctx.fillStyle = '#000000';
                            ctx.fillRect(0, 0, 2, 2);
                        }
                        if (typeof canvas.captureStream === 'function') {
                            fallbackVideoEl = document.createElement('video');
                            fallbackVideoEl.setAttribute('playsinline', '');
                            fallbackVideoEl.setAttribute('muted', '');
                            fallbackVideoEl.muted = true;
                            fallbackVideoEl.loop = true;
                            fallbackVideoEl.style.position = 'fixed';
                            fallbackVideoEl.style.width = '1px';
                            fallbackVideoEl.style.height = '1px';
                            fallbackVideoEl.style.opacity = '0.01';
                            fallbackVideoEl.style.pointerEvents = 'none';
                            fallbackVideoEl.style.zIndex = '-1';
                            fallbackVideoEl.srcObject = canvas.captureStream(1);
                            document.body.appendChild(fallbackVideoEl);
                        }
                    }
                    if (fallbackVideoEl && fallbackVideoEl.paused) {
                        fallbackVideoEl.play().catch(() => {});
                    }
                } catch (e) {}
            }

            async function requestScreenWakeLock() {
                if (!isUjianDimulai || isLockedGagal || isSubmittingFinal) return;

                if ('wakeLock' in navigator) {
                    try {
                        if (!wakeLockSentinel || wakeLockSentinel.released) {
                            wakeLockSentinel = await navigator.wakeLock.request('screen');
                            wakeLockSentinel.addEventListener('release', () => {
                                wakeLockSentinel = null;
                            });
                        }
                        return;
                    } catch (err) {}
                }

                startFallbackNoSleepVideo();
            }

            function releaseScreenWakeLock() {
                if (wakeLockSentinel) {
                    wakeLockSentinel.release().catch(() => {});
                    wakeLockSentinel = null;
                }
                if (fallbackVideoEl) {
                    try {
                        fallbackVideoEl.pause();
                        fallbackVideoEl.srcObject = null;
                        fallbackVideoEl.remove();
                    } catch (e) {}
                    fallbackVideoEl = null;
                }
            }

            function getCsrfToken() {
                return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
            }

            function isSedangFullscreen() {
                return Boolean(
                    document.fullscreenElement ||
                    document.webkitFullscreenElement ||
                    document.msFullscreenElement
                );
            }

            // --- ENGINE AUTO-SAVE: DEBOUNCE, BATCHING & LOCALSTORAGE ---
            const pendingChangesMap = new Map();
            let debounceSaveTimer = null;
            let isFlushingSave = false;
            const DEBOUNCE_SAVE_DELAY_MS = 1800;

            function setSyncStatus(state) {
                if (!syncStatusBadge) return;
                if (state === 'saving') {
                    syncStatusBadge.className = 'badge bg-white text-warning px-2 py-2 rounded-3 shadow-sm d-none d-md-inline-flex align-items-center gap-1';
                    syncStatusBadge.innerHTML = '<i class="fas fa-spinner fa-spin"></i> <span>Menyimpan...</span>';
                } else if (state === 'offline') {
                    syncStatusBadge.className = 'badge bg-white text-danger px-2 py-2 rounded-3 shadow-sm d-none d-md-inline-flex align-items-center gap-1';
                    syncStatusBadge.innerHTML = '<i class="fas fa-hdd"></i> <span>Tersimpan Lokal</span>';
                } else {
                    syncStatusBadge.className = 'badge bg-white text-success px-2 py-2 rounded-3 shadow-sm d-none d-md-inline-flex align-items-center gap-1';
                    syncStatusBadge.innerHTML = '<i class="fas fa-check-circle"></i> <span>Tersimpan</span>';
                }
            }

            function collectBenarSalahValues(soalId) {
                const container = document.querySelector(`.bs-statements-container[data-soal-id="${soalId}"]`);
                if (!container) return null;

                const totalStatements = parseInt(container.dataset.totalStatements || '0', 10);
                const result = [];
                let anyAnswered = false;

                for (let i = 0; i < totalStatements; i++) {
                    const checked = container.querySelector(`input[name="bs_${soalId}_${i}"]:checked`);
                    if (checked) {
                        result.push(checked.value);
                        anyAnswered = true;
                    } else {
                        result.push('');
                    }
                }

                return anyAnswered ? result : null;
            }

            function extractSoalStateFromDom(pane) {
                const sId = String(pane.dataset.soalId);
                const tipe = pane.dataset.soalTipe;
                const ragu = pane.querySelector('.check-ragu')?.checked ? 1 : 0;
                let jawabanVal = null;

                if (tipe === 'benar_salah') {
                    jawabanVal = collectBenarSalahValues(sId);
                } else if (tipe === 'pg') {
                    const r = pane.querySelector('.radio-jawaban:checked');
                    if (r) jawabanVal = r.value;
                } else if (tipe === 'pg_kompleks') {
                    const cb = pane.querySelectorAll('.checkbox-jawaban:checked');
                    if (cb.length > 0) {
                        jawabanVal = [];
                        cb.forEach(b => jawabanVal.push(b.value));
                    }
                } else if (tipe === 'esai') {
                    const es = pane.querySelector('.text-area-esai');
                    if (es) jawabanVal = es.value;
                }

                return {
                    uji_soal_id: Number(sId),
                    jawaban: jawabanVal,
                    ragu_ragu: ragu
                };
            }

            function buildAllAnswersSnapshot() {
                const snapshot = [];
                document.querySelectorAll('.soal-item-pane').forEach(pane => {
                    const item = extractSoalStateFromDom(pane);
                    const hasVal = Array.isArray(item.jawaban)
                        ? item.jawaban.length > 0
                        : (item.jawaban !== null && String(item.jawaban) !== '');
                    if (hasVal || item.ragu_ragu === 1) {
                        snapshot.push(item);
                    }
                });
                return snapshot;
            }

            function saveDraftToLocalStorage() {
                try {
                    const mapObj = {};
                    document.querySelectorAll('.soal-item-pane').forEach(pane => {
                        const item = extractSoalStateFromDom(pane);
                        mapObj[String(item.uji_soal_id)] = item;
                    });
                    localStorage.setItem(localStorageKey, JSON.stringify({
                        updated_at: Date.now(),
                        answers: mapObj
                    }));
                } catch (e) {}
            }

            function restoreDraftFromLocalStorageIfAny() {
                try {
                    const raw = localStorage.getItem(localStorageKey);
                    if (!raw) return;
                    const parsed = JSON.parse(raw);
                    if (!parsed || !parsed.answers || typeof parsed.answers !== 'object') return;

                    let restoredCount = 0;

                    document.querySelectorAll('.soal-item-pane').forEach(pane => {
                        const sId = String(pane.dataset.soalId);
                        const saved = parsed.answers[sId];
                        if (!saved) return;

                        const tipe = pane.dataset.soalTipe;
                        const currentDom = extractSoalStateFromDom(pane);
                        const domEmpty = Array.isArray(currentDom.jawaban)
                            ? currentDom.jawaban.length === 0
                            : (currentDom.jawaban === null || String(currentDom.jawaban) === '');

                        // Pulihkan jika di DOM masih kosong namun di localStorage sudah ada jawaban
                        if (domEmpty && saved.jawaban !== null && saved.jawaban !== '') {
                            if (tipe === 'pg') {
                                const radio = pane.querySelector(`.radio-jawaban[value="${saved.jawaban}"]`);
                                if (radio) {
                                    radio.checked = true;
                                    pendingChangesMap.set(sId, saved);
                                    restoredCount++;
                                }
                            } else if (tipe === 'pg_kompleks' && Array.isArray(saved.jawaban)) {
                                saved.jawaban.forEach(val => {
                                    const chk = pane.querySelector(`.checkbox-jawaban[value="${val}"]`);
                                    if (chk) chk.checked = true;
                                });
                                pendingChangesMap.set(sId, saved);
                                restoredCount++;
                            } else if (tipe === 'benar_salah' && Array.isArray(saved.jawaban)) {
                                saved.jawaban.forEach((choice, idx) => {
                                    if (choice === 'benar' || choice === 'salah') {
                                        const rb = pane.querySelector(`input[name="bs_${sId}_${idx}"][value="${choice}"]`);
                                        if (rb) rb.checked = true;
                                    }
                                });
                                pendingChangesMap.set(sId, saved);
                                restoredCount++;
                            } else if (tipe === 'esai' && typeof saved.jawaban === 'string') {
                                const ta = pane.querySelector('.text-area-esai');
                                if (ta) {
                                    ta.value = saved.jawaban;
                                    pendingChangesMap.set(sId, saved);
                                    restoredCount++;
                                }
                            }
                        }

                        if (saved.ragu_ragu === 1) {
                            const raguChk = pane.querySelector('.check-ragu');
                            if (raguChk && !raguChk.checked) {
                                raguChk.checked = true;
                                pendingChangesMap.set(sId, extractSoalStateFromDom(pane));
                                restoredCount++;
                            }
                        }
                    });

                    if (restoredCount > 0) {
                        flushPendingChangesToServer(false);
                    }
                } catch (e) {}
            }

            function clearLocalStorageDraft() {
                try {
                    localStorage.removeItem(localStorageKey);
                } catch (e) {}
            }

            function flushPendingChangesToServer(useKeepalive = false) {
                if (isLockedGagal || isSubmittingFinal) return;

                if (debounceSaveTimer) {
                    clearTimeout(debounceSaveTimer);
                    debounceSaveTimer = null;
                }

                if (pendingChangesMap.size === 0) {
                    return;
                }

                if (isFlushingSave && !useKeepalive) {
                    debounceSaveTimer = setTimeout(() => flushPendingChangesToServer(false), 600);
                    return;
                }

                const batchPayload = Array.from(pendingChangesMap.values());
                const sentKeys = Array.from(pendingChangesMap.keys());
                pendingChangesMap.clear();
                isFlushingSave = true;
                setSyncStatus('saving');

                fetch(simpanEndpointUrl, {
                    method: 'POST',
                    keepalive: useKeepalive,
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': getCsrfToken()
                    },
                    body: JSON.stringify({
                        changes: batchPayload
                    })
                })
                .then(res => res.json())
                .then(data => {
                    isFlushingSave = false;
                    if (data && data.status === 'expired') {
                        submitFinalisasiOtomatis();
                        return;
                    }
                    if (pendingChangesMap.size === 0) {
                        setSyncStatus('saved');
                    } else {
                        flushPendingChangesToServer(false);
                    }
                })
                .catch(() => {
                    isFlushingSave = false;
                    batchPayload.forEach((item, idx) => {
                        const key = sentKeys[idx];
                        if (!pendingChangesMap.has(key)) {
                            pendingChangesMap.set(key, item);
                        }
                    });
                    setSyncStatus('offline');
                });
            }

            function queueSimpanJawaban(soalId, jawabanVal, raguVal, immediate = false) {
                if (isLockedGagal || isSubmittingFinal) return;

                const key = String(soalId);
                pendingChangesMap.set(key, {
                    uji_soal_id: Number(soalId),
                    jawaban: jawabanVal,
                    ragu_ragu: raguVal ? 1 : 0
                });

                saveDraftToLocalStorage();
                updateGridStatus();
                setSyncStatus('saving');

                if (immediate) {
                    flushPendingChangesToServer(false);
                    return;
                }

                if (debounceSaveTimer) {
                    clearTimeout(debounceSaveTimer);
                }
                debounceSaveTimer = setTimeout(() => {
                    flushPendingChangesToServer(false);
                }, DEBOUNCE_SAVE_DELAY_MS);
            }

            function lampirkanJawabanKeFormFinalisasi() {
                const formFinal = document.getElementById('form-finalisasi');
                if (!formFinal) return;

                formFinal.querySelectorAll('.hidden-snapshot-final, .hidden-esai-final').forEach(el => el.remove());

                const snapshotInput = document.createElement('input');
                snapshotInput.type = 'hidden';
                snapshotInput.name = 'jawaban_snapshot';
                snapshotInput.value = JSON.stringify(buildAllAnswersSnapshot());
                snapshotInput.className = 'hidden-snapshot-final';
                formFinal.appendChild(snapshotInput);
            }

            function submitFinalisasiOtomatis() {
                if (isSubmittingFinal || isLockedGagal) return;
                isSubmittingFinal = true;
                if (debounceSaveTimer) clearTimeout(debounceSaveTimer);
                releaseScreenWakeLock();
                lampirkanJawabanKeFormFinalisasi();
                clearLocalStorageDraft();
                document.getElementById('form-finalisasi').submit();
            }

            // --- TOMBOL MUAT ULANG HALAMAN (AMAN DARI KEHILANGAN JAWABAN & ANTI-CHEAT) ---
            btnReloadHalaman?.addEventListener('click', function() {
                if (isLockedGagal || isSubmittingFinal) return;
                isIntentionalReload = true;
                btnReloadHalaman.disabled = true;
                btnReloadHalaman.innerHTML = '<i class="fas fa-spinner fa-spin"></i> <span class="d-none d-sm-inline">Memuat...</span>';

                saveDraftToLocalStorage();
                flushPendingChangesToServer(true);

                setTimeout(function() {
                    window.location.reload();
                }, 250);
            });

            // --- 1. TOGGLE TOMBOL MULAI PERSIAPAN ---
            checkSetuju.addEventListener('change', function() {
                if(this.checked) {
                    btnMulaiUji.removeAttribute('disabled');
                    btnMulaiUji.classList.remove('btn-secondary');
                    btnMulaiUji.style.backgroundColor = '#6f42c1';
                } else {
                    btnMulaiUji.setAttribute('disabled', 'true');
                    btnMulaiUji.classList.add('btn-secondary');
                    btnMulaiUji.style.backgroundColor = '';
                }
            });

            // --- 2. FUNGSI FULLSCREEN ---
            function mintaFullscreen() {
                if (isLockedGagal || !supportsFullscreen) return;
                if (!isSedangFullscreen()) {
                    if (docEl.requestFullscreen) {
                        docEl.requestFullscreen().catch(() => {});
                    } else if (docEl.webkitRequestFullscreen) {
                        docEl.webkitRequestFullscreen();
                    } else if (docEl.msRequestFullscreen) {
                        docEl.msRequestFullscreen();
                    }
                }
            }

            btnFullscreen?.addEventListener('click', function() {
                mintaFullscreen();
                requestScreenWakeLock();
            });

            // --- 3. KLIK MULAI UJIAN ---
            btnMulaiUji.addEventListener('click', function() {
                if (!isOpenBook && supportsFullscreen) {
                    mintaFullscreen();
                }

                secPersiapan.classList.add('d-none');
                secUjian.classList.remove('d-none');
                isUjianDimulai = true;

                renderAllRichTextAndKatex();
                restoreDraftFromLocalStorageIfAny();
                requestScreenWakeLock();
                mulaiTimer();
                updateGridStatus();
                highlightRadioSelection();
            });

            // --- 4. SYSTEM DETEKSI PELANGGARAN STRICT MODE ---
            let sedangMelapor = false;
            let waktuPelanggaranTerakhir = 0;
            const jedaPelanggaranMs = 2500;

            const modalPelanggaranEl = document.getElementById('modalPelanggaran');
            const bsModalPelanggaran = new bootstrap.Modal(modalPelanggaranEl);
            
            const modalGagalEl = document.getElementById('modalGagal');
            const bsModalGagal = new bootstrap.Modal(modalGagalEl);
            
            const btnKeluarPortal = document.getElementById('btnKeluarPortal');

            function kunciFormUjian() {
                isLockedGagal = true;
                if (debounceSaveTimer) clearTimeout(debounceSaveTimer);
                releaseScreenWakeLock();
                document.querySelectorAll('input, button, select, textarea').forEach(el => {
                    if (el.id !== 'btnKeluarPortal') {
                        el.disabled = true;
                    }
                });
            }

            function laporkanPelanggaran(tipeSpesifik = '') {
                if (isOpenBook || isIntentionalReload) return;

                const sekarang = new Date().getTime();

                if (!isUjianDimulai || isSubmittingFinal || isLockedGagal || sedangMelapor || (sekarang - waktuPelanggaranTerakhir < jedaPelanggaranMs)) {
                    return;
                }

                sedangMelapor = true;
                waktuPelanggaranTerakhir = sekarang;

                fetch("{{ route('sba.uji.pelanggaran', $uji->id) }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': getCsrfToken()
                    },
                    body: JSON.stringify({ tipe: tipeSpesifik })
                })
                .then(res => res.json())
                .then(data => {
                    sedangMelapor = false;
                    
                    if (data.status === 'gagal') {
                        kunciFormUjian();
                        clearLocalStorageDraft();
                        document.getElementById('text-pesan-gagal').innerText = data.message;
                        bsModalPelanggaran.hide();
                        bsModalGagal.show();
                    } else if (data.status === 'warning') {
                        document.getElementById('text-pesan-pelanggaran').innerText = data.message;
                        document.getElementById('text-sisa-toleransi').innerText = data.sisa_toleransi;
                        bsModalPelanggaran.show();
                    }
                })
                .catch(() => { 
                    sedangMelapor = false; 
                });
            }

            btnKembaliUjian.addEventListener('click', function() {
                if (isLockedGagal) return;
                bsModalPelanggaran.hide();
                if (!isOpenBook && supportsFullscreen) {
                    mintaFullscreen();
                }
                requestScreenWakeLock();
            });

            btnKeluarPortal.addEventListener('click', function() {
                releaseScreenWakeLock();
                window.location.href = "{{ route('sba.portal') }}";
            });

            document.addEventListener("visibilitychange", function() {
                if (document.hidden) {
                    flushPendingChangesToServer(true);
                    if (!isOpenBook && !isIntentionalReload) {
                        laporkanPelanggaran('pindah_tab');
                    }
                } else {
                    requestScreenWakeLock();
                }
            });

            window.addEventListener('pagehide', function() {
                flushPendingChangesToServer(true);
            });

            document.addEventListener('pointerdown', function() {
                if (isUjianDimulai && (!wakeLockSentinel || wakeLockSentinel.released)) {
                    requestScreenWakeLock();
                }
            }, { passive: true });

            if (!isOpenBook) {
                if (supportsFullscreen) {
                    window.addEventListener('blur', function() {
                        if (!document.hidden && !isIntentionalReload) {
                            laporkanPelanggaran('loss_focus');
                        }
                    });

                    document.addEventListener("fullscreenchange", function() {
                        if (!isSedangFullscreen() && isUjianDimulai && !document.hidden && !isIntentionalReload) {
                            laporkanPelanggaran('keluar_fullscreen');
                        } else if (isSedangFullscreen()) {
                            requestScreenWakeLock();
                        }
                    });

                    document.addEventListener("webkitfullscreenchange", function() {
                        if (!isSedangFullscreen() && isUjianDimulai && !document.hidden && !isIntentionalReload) {
                            laporkanPelanggaran('keluar_fullscreen');
                        } else if (isSedangFullscreen()) {
                            requestScreenWakeLock();
                        }
                    });
                }
            }

            document.getElementById('form-finalisasi')?.addEventListener('submit', function(e) {
                if (isLockedGagal) {
                    e.preventDefault();
                    alert('Ujian Anda telah dihentikan oleh sistem.');
                    return;
                }
                isSubmittingFinal = true;
                if (debounceSaveTimer) clearTimeout(debounceSaveTimer);
                releaseScreenWakeLock();
                lampirkanJawabanKeFormFinalisasi();
                clearLocalStorageDraft();
            });

            // --- 5. LOGIKA NAVIGASI & FLUSH BATCH SAAT PINDAH SOAL ---
            let currentIndex = 0;
            const totalSoal = {{ count($soals) }};
            const panes = document.querySelectorAll('.soal-item-pane');
            const gridBtns = document.querySelectorAll('.nav-grid-btn');

            function switchSoal(targetIndex) {
                if (isLockedGagal) return;

                if (pendingChangesMap.size > 0) {
                    flushPendingChangesToServer(false);
                }

                if (!isOpenBook && supportsFullscreen && isUjianDimulai && !isSedangFullscreen() && !isIntentionalReload) {
                    laporkanPelanggaran('ganti_soal_non_fullscreen');
                }

                panes[currentIndex].classList.add('d-none');
                gridBtns[currentIndex].classList.remove('active-grid');

                currentIndex = targetIndex;

                panes[currentIndex].classList.remove('d-none');
                gridBtns[currentIndex].classList.add('active-grid');
            }

            gridBtns.forEach((btn, idx) => btn.addEventListener('click', () => switchSoal(idx)));
            document.querySelectorAll('.btn-next').forEach(btn => btn.addEventListener('click', () => { if(currentIndex < totalSoal - 1) switchSoal(currentIndex + 1); }));
            document.querySelectorAll('.btn-prev').forEach(btn => btn.addEventListener('click', () => { if(currentIndex > 0) switchSoal(currentIndex - 1); }));

            function highlightRadioSelection() {
                document.querySelectorAll('.option-card').forEach(card => {
                    const input = card.querySelector('input');
                    if(input && input.checked) {
                        card.classList.add('selected-option');
                    } else {
                        card.classList.remove('selected-option');
                    }
                });

                document.querySelectorAll('.bs-statement-row').forEach(row => {
                    const checkedBs = row.querySelector('.radio-bs:checked');
                    row.classList.toggle('bs-answered', Boolean(checkedBs));

                    row.querySelectorAll('.radio-bs').forEach(radio => {
                        const icon = radio.nextElementSibling?.querySelector('.bs-radio-icon');
                        if (!icon) return;
                        if (radio.checked) {
                            icon.classList.remove('far', 'fa-circle');
                            icon.classList.add('fas', 'fa-dot-circle');
                        } else {
                            icon.classList.remove('fas', 'fa-dot-circle');
                            icon.classList.add('far', 'fa-circle');
                        }
                    });
                });
            }

            document.querySelectorAll('.radio-jawaban').forEach(r => {
                r.addEventListener('change', function() {
                    highlightRadioSelection();
                    const sId = this.dataset.soalId;
                    const ragu = document.getElementById(`ragu_${sId}`).checked;
                    queueSimpanJawaban(sId, this.value, ragu, false);
                });
            });

            document.querySelectorAll('.checkbox-jawaban').forEach(c => {
                c.addEventListener('change', function() {
                    highlightRadioSelection();
                    const sId = this.dataset.soalId;
                    let vals = [];
                    document.querySelectorAll(`input[name="jawaban_${sId}[]"]:checked`).forEach(b => vals.push(b.value));
                    const ragu = document.getElementById(`ragu_${sId}`).checked;
                    queueSimpanJawaban(sId, vals, ragu, false);
                });
            });

            document.querySelectorAll('.radio-bs').forEach(rb => {
                rb.addEventListener('change', function() {
                    highlightRadioSelection();
                    const sId = this.dataset.soalId;
                    const vals = collectBenarSalahValues(sId);
                    const ragu = document.getElementById(`ragu_${sId}`).checked;
                    queueSimpanJawaban(sId, vals, ragu, false);
                });
            });

            document.querySelectorAll('.text-area-esai').forEach(t => {
                t.addEventListener('input', function() {
                    const sId = this.dataset.soalId;
                    const ragu = document.getElementById(`ragu_${sId}`).checked;
                    queueSimpanJawaban(sId, this.value, ragu, false);
                });
                t.addEventListener('blur', function() {
                    const sId = this.dataset.soalId;
                    const ragu = document.getElementById(`ragu_${sId}`).checked;
                    queueSimpanJawaban(sId, this.value, ragu, true);
                });
            });

            document.querySelectorAll('.check-ragu').forEach(chk => {
                chk.addEventListener('change', function() {
                    const sId = this.dataset.soalId;
                    const pane = this.closest('.soal-item-pane');
                    const state = extractSoalStateFromDom(pane);
                    queueSimpanJawaban(sId, state.jawaban, this.checked, false);
                });
            });

            function updateGridStatus() {
                let terjawabCount = 0;
                panes.forEach((pane, idx) => {
                    const btnGrid = document.getElementById(`grid_btn_${idx}`);
                    const isRagu = pane.querySelector('.check-ragu').checked;
                    const tipe = pane.dataset.soalTipe;
                    const sId = pane.dataset.soalId;

                    let hasFullAnswer = false;
                    let hasPartialAnswer = false;

                    if (tipe === 'benar_salah') {
                        const totalStatements = pane.querySelectorAll('.bs-statement-row').length;
                        const answeredStatements = pane.querySelectorAll('.radio-bs:checked').length;

                        const badgeProgress = pane.querySelector(`.bs-progress-badge[data-soal-id="${sId}"]`);
                        if (badgeProgress) {
                            badgeProgress.innerText = `Terjawab: ${answeredStatements} / ${totalStatements} pernyataan`;
                        }

                        if (totalStatements > 0 && answeredStatements === totalStatements) {
                            hasFullAnswer = true;
                        } else if (answeredStatements > 0) {
                            hasPartialAnswer = true;
                        }
                    } else {
                        if(pane.querySelector('.radio-jawaban:checked')) hasFullAnswer = true;
                        if(pane.querySelectorAll('.checkbox-jawaban:checked').length > 0) hasFullAnswer = true;
                        const es = pane.querySelector('.text-area-esai');
                        if(es && es.value.trim() !== '') hasFullAnswer = true;
                    }

                    btnGrid.className = "nav-grid-btn " + (idx === currentIndex ? "active-grid " : "");
                    if(isRagu) {
                        btnGrid.classList.add('btn-ragu');
                    } else if(hasFullAnswer) {
                        btnGrid.classList.add('btn-answered');
                        terjawabCount++;
                    } else if(hasPartialAnswer) {
                        btnGrid.classList.add('btn-partial');
                    }
                });

                document.getElementById('stat-terjawab').innerText = terjawabCount;
                document.getElementById('stat-belum').innerText = totalSoal - terjawabCount;
            }

            updateGridStatus();
            highlightRadioSelection();

            // --- 6. TIMER ---
            function renderCountdown(timeLeft) {
                let safeSeconds = Math.max(0, timeLeft);
                let hours = Math.floor(safeSeconds / 3600);
                let minutes = Math.floor((safeSeconds % 3600) / 60);
                let seconds = safeSeconds % 60;

                document.getElementById('timer-countdown').innerText = 
                    String(hours).padStart(2, '0') + ":" + 
                    String(minutes).padStart(2, '0') + ":" + 
                    String(seconds).padStart(2, '0');
            }

            function mulaiTimer() {
                if (initialRemainingSeconds !== null) {
                    renderCountdown(initialRemainingSeconds);

                    let x = setInterval(function() {
                        let elapsedSeconds = Math.floor((Date.now() - clientPageLoadTimestamp) / 1000);
                        let timeLeft = initialRemainingSeconds - elapsedSeconds;

                        if (timeLeft <= 0) {
                            renderCountdown(0);
                            clearInterval(x);
                            submitFinalisasiOtomatis();
                        } else {
                            renderCountdown(timeLeft);
                        }
                    }, 1000);
                } else {
                    document.getElementById('timer-countdown').innerText = "Tanpa Batas";
                }
            }
        });
    </script>
</body>
</html>