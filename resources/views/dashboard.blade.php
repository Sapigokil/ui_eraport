@extends('layouts.app')

@section('title', 'Dashboard E-Rapor')
@section('page-title', 'Dashboard')

@section('content')
@php
    $selectedTa       = request('tahun_ajaran', $tahunAjaranAktif ?? '');
    $selectedSemester = request('semester', $defaultSemester ?? 'GANJIL');
    $selectedKelas    = request('kelas', '');
    $selectedTingkat  = request('tingkat', '');
    $selectedRentang  = request('rentang_nilai', 'lt78');

    $raporCollection  = collect($statusRapor ?? []);
    $jmlSiap          = $raporCollection->where('status', 'Siap')->count();
    $jmlBelumSiap     = $raporCollection->where('status', '!=', 'Siap')->count();
    $totalKelasRapor  = $raporCollection->count();
@endphp

<style>
    /* Card dengan background tinted & border tegas agar tidak samar dengan halaman */
    .dash-panel {
        border-radius: 14px;
        border: 1.5px solid #cbd5e1;
        box-shadow: 0 4px 14px rgba(15, 23, 42, 0.06);
        overflow: hidden;
        transition: transform 0.18s ease, box-shadow 0.18s ease;
    }
    .dash-panel-hover:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.10);
    }
    .dash-panel-header {
        padding: 14px 18px;
        border-bottom: 1.5px solid rgba(15, 23, 42, 0.08);
    }
    .kpi-icon-circle {
        width: 46px;
        height: 46px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 19px;
        flex-shrink: 0;
        color: #ffffff;
        box-shadow: 0 4px 10px rgba(0, 0, 0, 0.12);
    }
    .dash-scroll {
        scrollbar-width: thin;
        scrollbar-color: #94a3b8 transparent;
    }
    .dash-scroll::-webkit-scrollbar {
        width: 6px;
        height: 6px;
    }
    .dash-scroll::-webkit-scrollbar-thumb {
        background-color: #94a3b8;
        border-radius: 10px;
    }
    .status-pulse {
        display: inline-block;
        width: 8px;
        height: 8px;
        border-radius: 50%;
        margin-right: 6px;
    }
    .section-divider-badge {
        background: #1e293b;
        color: #ffffff;
        padding: 6px 14px;
        border-radius: 8px;
        font-size: 12px;
        font-weight: 700;
        letter-spacing: 0.5px;
        text-transform: uppercase;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }
    /* Foldable Deskripsi Pengumuman */
    .event-desc-text {
        line-height: 1.6;
        opacity: 0.95;
        white-space: pre-line;
        word-break: break-word;
    }
    .event-desc-text.is-collapsed {
        display: -webkit-box;
        -webkit-line-clamp: 3;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }
    .toggle-event-desc-btn {
        font-size: 11.5px;
        font-weight: 700;
        color: #1e293b;
        background: rgba(255, 255, 255, 0.65);
        border: 1px solid rgba(15, 23, 42, 0.18);
        border-radius: 6px;
        padding: 2px 9px;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 4px;
        transition: background-color 0.15s ease;
    }
    .toggle-event-desc-btn:hover {
        background: rgba(255, 255, 255, 0.95);
    }
</style>

<main class="main-content position-relative max-height-vh-100 h-100 border-radius-lg">

    <x-app.navbar />

    <div class="container-fluid py-4 px-3 px-md-5">

        {{-- ===================================================================== --}}
        {{-- 1. HEADER SAPAAN & STATUS SEASON INPUT NILAI (PALING ATAS)            --}}
        {{-- ===================================================================== --}}
        <div class="dash-panel p-4 mb-4" style="background: linear-gradient(135deg, #1e293b 0%, #334155 100%); border-color: #1e293b; color: #ffffff;">
            <div class="row align-items-center g-3">
                <div class="col-lg-7">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <span class="badge bg-warning text-dark text-xs px-2 py-1 font-weight-bold">
                            <i class="far fa-calendar-alt me-1"></i>
                            {{ \Carbon\Carbon::now()->translatedFormat('l, d F Y') }}
                        </span>

                        @if($season)
                            @if($season->is_open)
                                <span class="badge bg-success text-white text-xs px-2 py-1">
                                    <span class="status-pulse bg-white"></span> INPUT NILAI DIBUKA
                                </span>
                            @else
                                <span class="badge bg-danger text-white text-xs px-2 py-1">
                                    <i class="fas fa-lock me-1"></i> INPUT NILAI TERKUNCI
                                </span>
                            @endif
                        @else
                            <span class="badge bg-warning text-dark text-xs px-2 py-1">
                                <i class="fas fa-exclamation-triangle me-1"></i> SEASON BELUM DISET
                            </span>
                        @endif
                    </div>

                    <h4 class="font-weight-bolder text-white mb-1">
                        Halo, {{ auth()->user()->guru->nama_guru ?? auth()->user()->name ?? 'Pengguna' }} 👋
                    </h4>
                    <p class="text-sm mb-0" style="color: #cbd5e1;">
                        Selamat datang di Panel Akademik E-Rapor. Silakan periksa pengumuman terbaru di bawah sebelum melakukan input nilai.
                    </p>
                </div>

                {{-- Kotak Status Season Aktif --}}
                <div class="col-lg-5">
                    @if($season)
                        <div class="p-3 rounded-3" style="background: rgba(255, 255, 255, 0.12); border: 1px solid rgba(255, 255, 255, 0.22);">
                            <div class="text-xs text-uppercase font-weight-bold mb-1" style="color: #fbbf24;">
                                <i class="fas fa-info-circle me-1"></i> Season Aktif Sistem
                            </div>
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <div>
                                    <div class="text-sm font-weight-bold text-white">
                                        Tahun Ajaran {{ $season->tahun_ajaran }}
                                    </div>
                                    <div class="text-xs" style="color: #e2e8f0;">
                                        Semester {{ $season->semester == 1 ? 'Ganjil (1)' : 'Genap (2)' }}
                                    </div>
                                </div>
                                <div class="text-end">
                                    <span class="badge {{ $season->is_open ? 'bg-success' : 'bg-danger' }} px-3 py-2 text-xs">
                                        {{ $season->is_open ? 'Akses Guru Aktif' : 'Akses Ditutup Admin' }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="p-3 rounded-3 bg-warning text-dark">
                            <strong><i class="fas fa-exclamation-triangle me-1"></i> Perhatian:</strong>
                            Season input nilai belum diatur oleh Administrator.
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- ===================================================================== --}}
        {{-- 2. PAPAN PENGUMUMAN & AGENDA (PRIORITAS PERTAMA UNTUK DIBACA)         --}}
        {{-- ===================================================================== --}}
        <div class="dash-panel mb-4" style="background-color: #fffbeb; border-color: #f59e0b;">
            <div class="dash-panel-header d-flex flex-wrap justify-content-between align-items-center gap-2" style="background-color: #fef3c7; border-bottom-color: #fcd34d;">
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-warning text-dark p-2 rounded-3">
                        <i class="fas fa-bullhorn fa-lg"></i>
                    </span>
                    <div>
                        <h6 class="font-weight-bolder text-dark mb-0">Pengumuman & Agenda Sekolah</h6>
                        <small class="text-dark opacity-8">Informasi penting dan jadwal kegiatan akademik terkini</small>
                    </div>
                </div>

                @if($events->count() > 0)
                    <div class="btn-group btn-group-sm" role="group" aria-label="Filter Event">
                        <button type="button" class="btn btn-dark active filter-event-btn" data-filter="all">Semua ({{ $events->count() }})</button>
                        <button type="button" class="btn btn-outline-dark filter-event-btn" data-filter="Acara">Acara</button>
                        <button type="button" class="btn btn-outline-dark filter-event-btn" data-filter="Informasi">Informasi</button>
                    </div>
                @endif
            </div>

            <div class="p-3 p-md-4">
                @if($events->count() > 0)
                    <div class="row g-3 align-items-start">
                        @foreach($events as $event)
                            @php
                                $isAcara     = ($event->kategori == 'Acara');
                                $cardBg      = $isAcara ? '#ede9fe' : '#ffedd5';
                                $cardBorder  = $isAcara ? '#7c3aed' : '#ea580c';
                                $badgeClass  = $isAcara ? 'bg-primary text-white' : 'bg-warning text-dark';
                                $iconTitle   = $isAcara ? 'fa-calendar-check' : 'fa-bell';
                            @endphp

                            <div class="col-md-6 event-item-col" data-kategori="{{ $event->kategori }}">
                                <div class="p-3 rounded-3 position-relative shadow-xs"
                                     style="background-color: {{ $cardBg }}; border: 1.5px solid {{ $cardBorder }}; border-left-width: 6px;">

                                    <button type="button"
                                            class="btn-close position-absolute top-0 end-0 m-2"
                                            style="font-size: 11px;"
                                            onclick="this.closest('.event-item-col').remove()"
                                            title="Tutup sementara"></button>

                                    <div class="d-flex align-items-start gap-3">
                                        {{-- Tanggal --}}
                                        <div class="text-center rounded-3 px-2 py-2 shadow-xs"
                                             style="background-color: {{ $cardBorder }}; color: #ffffff; min-width: 60px;">
                                            <span class="d-block font-weight-bolder" style="font-size: 19px; line-height: 1.1;">
                                                {{ \Carbon\Carbon::parse($event->tanggal)->format('d') }}
                                            </span>
                                            <span class="d-block text-uppercase text-xs font-weight-bold mt-1">
                                                {{ \Carbon\Carbon::parse($event->tanggal)->translatedFormat('M') }}
                                            </span>
                                        </div>

                                        {{-- Isi Pengumuman (Foldable) --}}
                                        <div class="flex-grow-1 pe-3">
                                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                                <span class="badge {{ $badgeClass }} text-xs px-2 py-1">
                                                    <i class="fas {{ $iconTitle }} me-1"></i> {{ $event->kategori }}
                                                </span>
                                                <span class="text-xs font-weight-bold text-dark">
                                                    <i class="far fa-clock me-1"></i> s/d {{ \Carbon\Carbon::parse($event->tanggal_selesai)->translatedFormat('d F Y') }}
                                                </span>
                                            </div>

                                            <h6 class="text-sm font-weight-bolder text-dark mb-1">{{ $event->judul }}</h6>

                                            <div class="text-xs text-dark mb-2 event-desc-text is-collapsed">{!! nl2br(e(trim($event->deskripsi))) !!}</div>

                                            <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                                                <button type="button" class="toggle-event-desc-btn d-none" aria-expanded="false">
                                                    <i class="fas fa-chevron-down"></i> <span>Baca selengkapnya</span>
                                                </button>

                                                @if($event->lampiran)
                                                    <a href="{{ asset('storage/' . $event->lampiran) }}"
                                                       target="_blank"
                                                       class="btn btn-xs btn-dark mb-0 py-1 px-2">
                                                        <i class="fas fa-paperclip me-1"></i> Lihat Lampiran
                                                    </a>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-center py-3 rounded-3" style="background-color: #fef3c7; border: 1px dashed #d97706;">
                        <p class="text-sm font-weight-bold text-dark mb-0">
                            <i class="fas fa-check-circle text-warning me-1"></i> Belum ada pengumuman atau agenda terbaru saat ini.
                        </p>
                    </div>
                @endif
            </div>
        </div>

        {{-- ===================================================================== --}}
        {{-- 3. RINGKASAN STATISTIK UTAMA (KPI CARDS BERWARNA & KONTRAS)           --}}
        {{-- ===================================================================== --}}
        <div class="row g-3 mb-4">
            {{-- Total Siswa --}}
            <div class="col-sm-6 col-xl-3">
                <div class="dash-panel dash-panel-hover p-3 h-100" style="background-color: #ffe4e6; border-color: #fb7185;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="text-xs font-weight-bolder text-uppercase text-danger d-block mb-1">Jumlah Siswa</span>
                            <h3 class="font-weight-bolder text-dark mb-0">{{ number_format($totalSiswa) }}</h3>
                            <span class="text-xs font-weight-bold text-dark opacity-7">Siswa aktif terdaftar</span>
                        </div>
                        <div class="kpi-icon-circle" style="background: linear-gradient(135deg, #f43f5e, #e11d48);">
                            <i class="fas fa-user-graduate"></i>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Total Guru --}}
            <div class="col-sm-6 col-xl-3">
                <div class="dash-panel dash-panel-hover p-3 h-100" style="background-color: #ffedd5; border-color: #fb923c;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="text-xs font-weight-bolder text-uppercase d-block mb-1" style="color: #c2410c;">Jumlah Guru</span>
                            <h3 class="font-weight-bolder text-dark mb-0">{{ number_format($totalGuru) }}</h3>
                            <span class="text-xs font-weight-bold text-dark opacity-7">Pendidik & wali kelas</span>
                        </div>
                        <div class="kpi-icon-circle" style="background: linear-gradient(135deg, #f97316, #ea580c);">
                            <i class="fas fa-chalkboard-teacher"></i>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Total Kelas --}}
            <div class="col-sm-6 col-xl-3">
                <div class="dash-panel dash-panel-hover p-3 h-100" style="background-color: #dcfce7; border-color: #4ade80;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="text-xs font-weight-bolder text-uppercase text-success d-block mb-1">Jumlah Kelas</span>
                            <h3 class="font-weight-bolder text-dark mb-0">{{ number_format($totalKelas) }}</h3>
                            <span class="text-xs font-weight-bold text-dark opacity-7">Rombongan belajar</span>
                        </div>
                        <div class="kpi-icon-circle" style="background: linear-gradient(135deg, #22c55e, #16a34a);">
                            <i class="fas fa-door-open"></i>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Total Mapel --}}
            <div class="col-sm-6 col-xl-3">
                <div class="dash-panel dash-panel-hover p-3 h-100" style="background-color: #e0f2fe; border-color: #38bdf8;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="text-xs font-weight-bolder text-uppercase text-info d-block mb-1">Jumlah Mapel</span>
                            <h3 class="font-weight-bolder text-dark mb-0">{{ number_format($totalMapel) }}</h3>
                            <span class="text-xs font-weight-bold text-dark opacity-7">Mata pelajaran aktif</span>
                        </div>
                        <div class="kpi-icon-circle" style="background: linear-gradient(135deg, #0ea5e9, #0284c7);">
                            <i class="fas fa-book-open"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- KPI CARDS SMART BASED ASSESSMENT (SBA) - JIKA AKTIF --}}
        @if(!empty($isSbaActive))
            @php
                $hasSbaRoute   = \Illuminate\Support\Facades\Route::has('sba.index');
                $sbaScopeQuery = auth()->user()->can('sba.view_all') ? ['user_id' => 'all'] : [];

                $sbaIndexUrl       = $hasSbaRoute ? route('sba.index', $sbaScopeQuery) : '#';
                $sbaBerlangsungUrl = $hasSbaRoute ? route('sba.index', array_merge($sbaScopeQuery, ['aktivitas' => 'berlangsung'])) : '#';
                $sbaPerluNilaiUrl  = $hasSbaRoute ? route('sba.index', array_merge($sbaScopeQuery, ['aktivitas' => 'perlu_dinilai'])) : '#';
                $sbaPelanggaranUrl = $hasSbaRoute ? route('sba.index', array_merge($sbaScopeQuery, ['aktivitas' => 'pelanggaran'])) : '#';
            @endphp
            <div class="dash-panel p-3 mb-4" style="background-color: #f3e8ff; border-color: #c084fc;">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="text-xs font-weight-bolder text-uppercase" style="color: #6b21a8;">
                        <i class="fas fa-laptop-code me-1"></i> Monitoring Smart Based Assessment (SBA)
                    </span>
                    <a href="{{ $sbaIndexUrl }}" class="btn btn-xs btn-dark mb-0">
                        Buka Panel SBA <i class="fas fa-arrow-right ms-1"></i>
                    </a>
                </div>

                <div class="row g-3">
                    <div class="col-sm-6 col-xl-3">
                        <a href="{{ $sbaIndexUrl }}" class="text-decoration-none d-block h-100">
                            <div class="dash-panel dash-panel-hover p-3 h-100" style="background-color: #ede9fe; border-color: #8b5cf6;">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <span class="text-xs font-weight-bold text-dark d-block">Jadwal Uji Aktif</span>
                                        <h4 class="font-weight-bolder text-dark mb-0 mt-1">{{ $sbaStats['jadwal_aktif'] ?? 0 }}</h4>
                                    </div>
                                    <div class="kpi-icon-circle" style="background: #7c3aed;">
                                        <i class="fas fa-calendar-check"></i>
                                    </div>
                                </div>
                            </div>
                        </a>
                    </div>

                    <div class="col-sm-6 col-xl-3">
                        <a href="{{ $sbaBerlangsungUrl }}" class="text-decoration-none d-block h-100">
                            <div class="dash-panel dash-panel-hover p-3 h-100" style="background-color: #cffafe; border-color: #06b6d4;">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <span class="text-xs font-weight-bold text-dark d-block">Siswa Sedang Ujian</span>
                                        <h4 class="font-weight-bolder text-dark mb-0 mt-1">{{ $sbaStats['siswa_berlangsung'] ?? 0 }}</h4>
                                    </div>
                                    <div class="kpi-icon-circle" style="background: #0891b2;">
                                        <i class="fas fa-user-clock"></i>
                                    </div>
                                </div>
                            </div>
                        </a>
                    </div>

                    <div class="col-sm-6 col-xl-3">
                        <a href="{{ $sbaPerluNilaiUrl }}" class="text-decoration-none d-block h-100">
                            <div class="dash-panel dash-panel-hover p-3 h-100" style="background-color: #fef3c7; border-color: #f59e0b;">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <span class="text-xs font-weight-bold text-dark d-block">Perlu Koreksi Manual</span>
                                        <h4 class="font-weight-bolder text-dark mb-0 mt-1">{{ $sbaStats['perlu_koreksi_manual'] ?? 0 }}</h4>
                                    </div>
                                    <div class="kpi-icon-circle" style="background: #d97706;">
                                        <i class="fas fa-edit"></i>
                                    </div>
                                </div>
                            </div>
                        </a>
                    </div>

                    <div class="col-sm-6 col-xl-3">
                        <a href="{{ $sbaPelanggaranUrl }}" class="text-decoration-none d-block h-100">
                            <div class="dash-panel dash-panel-hover p-3 h-100" style="background-color: #fee2e2; border-color: #ef4444;">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <span class="text-xs font-weight-bold text-dark d-block">Terkunci / Pelanggaran</span>
                                        <h4 class="font-weight-bolder text-dark mb-0 mt-1">{{ $sbaStats['gagal_pelanggaran'] ?? 0 }}</h4>
                                    </div>
                                    <div class="kpi-icon-circle" style="background: #dc2626;">
                                        <i class="fas fa-user-lock"></i>
                                    </div>
                                </div>
                            </div>
                        </a>
                    </div>
                </div>
            </div>
        @endif

        {{-- ===================================================================== --}}
        {{-- 4. AREA DATA & ANALITIK AKADEMIK (DI BAWAH BESERTA SELURUH FILTER)     --}}
        {{-- ===================================================================== --}}
        <div id="area-data-akademik" class="pt-2">

            {{-- BAR JUDUL & FILTER PERIODE DATA --}}
            <div class="dash-panel p-3 mb-4" style="background-color: #e2e8f0; border-color: #94a3b8;">
                <div class="row align-items-center g-3">
                    <div class="col-md-6">
                        <div class="section-divider-badge mb-1">
                            <i class="fas fa-chart-bar text-warning"></i> Area Data & Analitik Nilai
                        </div>
                        <p class="text-xs text-dark font-weight-bold mb-0 mt-1">
                            Gunakan filter di samping untuk melihat grafik capaian nilai, progress guru, dan kesiapan rapor per periode.
                        </p>
                    </div>

                    <div class="col-md-6">
                        <form method="GET" action="{{ url()->current() }}#area-data-akademik" class="row g-2 align-items-center justify-content-md-end">
                            <input type="hidden" name="kelas" value="{{ $selectedKelas }}">
                            <input type="hidden" name="tingkat" value="{{ $selectedTingkat }}">
                            <input type="hidden" name="rentang_nilai" value="{{ $selectedRentang }}">

                            <div class="col-5 col-sm-4">
                                <select name="tahun_ajaran" class="form-select form-select-sm font-weight-bold border-dark" style="background-color: #f8fafc;" onchange="this.form.submit()">
                                    @foreach($tahunAjaranList as $ta)
                                        <option value="{{ $ta }}" {{ $selectedTa == $ta ? 'selected' : '' }}>
                                            TA {{ $ta }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-5 col-sm-4">
                                <select name="semester" class="form-select form-select-sm font-weight-bold border-dark" style="background-color: #f8fafc;" onchange="this.form.submit()">
                                    @foreach($semesterList as $sem)
                                        <option value="{{ $sem }}" {{ $selectedSemester == $sem ? 'selected' : '' }}>
                                            Semester {{ ucfirst(strtolower($sem)) }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            @if(request()->hasAny(['kelas', 'tingkat', 'semester', 'tahun_ajaran', 'rentang_nilai']))
                                <div class="col-2 col-sm-auto">
                                    <a href="{{ url()->current() }}#area-data-akademik" class="btn btn-sm btn-danger mb-0 px-3" title="Reset Semua Filter">
                                        <i class="fas fa-undo"></i>
                                    </a>
                                </div>
                            @endif
                        </form>
                    </div>
                </div>
            </div>

            {{-- GRID 2 KOLOM DATA --}}
            <div class="row g-4">

                {{-- ===================== KOLOM KIRI ===================== --}}
                <div class="col-lg-6 d-flex flex-column gap-4">

                    {{-- A. STATISTIK SEBARAN NILAI (DONUT CHART) --}}
                    <div class="dash-panel" style="background-color: #f0f9ff; border-color: #7dd3fc;">
                        <div class="dash-panel-header d-flex flex-wrap justify-content-between align-items-center gap-2" style="background-color: #bae6fd;">
                            <div>
                                <h6 class="font-weight-bolder text-dark mb-0">
                                    <i class="fas fa-chart-pie text-primary me-1"></i> Statistik Sebaran Nilai
                                </h6>
                                <small class="text-dark opacity-8">Distribusi predikat nilai akhir siswa</small>
                            </div>

                            {{-- Filter Kelas --}}
                            <form method="GET" action="{{ url()->current() }}#area-data-akademik">
                                <input type="hidden" name="semester" value="{{ $selectedSemester }}">
                                <input type="hidden" name="tahun_ajaran" value="{{ $selectedTa }}">
                                <input type="hidden" name="tingkat" value="{{ $selectedTingkat }}">
                                <input type="hidden" name="rentang_nilai" value="{{ $selectedRentang }}">

                                <select name="kelas" class="form-select form-select-sm font-weight-bold border-primary" style="min-width: 155px; background-color: #f8fafc;" onchange="this.form.submit()">
                                    <option value="">Semua Kelas</option>
                                    @foreach ($kelasList as $k)
                                        <option value="{{ $k->id_kelas }}" {{ $selectedKelas == $k->id_kelas ? 'selected' : '' }}>
                                            {{ $k->nama_kelas }}
                                        </option>
                                    @endforeach
                                </select>
                            </form>
                        </div>

                        <div class="p-3">
                            @php
                                $totalDataDonut = collect($statistikNilai ?? [])->sum();
                            @endphp
                            @if($totalDataDonut > 0)
                                <div style="height: 255px; position: relative;">
                                    <canvas id="chart-donut"></canvas>
                                </div>
                            @else
                                <div class="text-center py-5 text-dark opacity-7">
                                    <i class="fas fa-chart-pie fa-2x mb-2"></i>
                                    <p class="text-sm font-weight-bold mb-0">Belum ada data nilai akhir untuk kelas & periode ini.</p>
                                </div>
                            @endif
                        </div>
                    </div>

                    {{-- B. PROGRESS INPUT NILAI PER JURUSAN --}}
                    <div class="dash-panel" style="background-color: #f0fdf4; border-color: #86efac;">
                        <div class="dash-panel-header d-flex flex-wrap justify-content-between align-items-center gap-2" style="background-color: #bbf7d0;">
                            <div>
                                <h6 class="font-weight-bolder text-dark mb-0">
                                    <i class="fas fa-tasks text-success me-1"></i> Progress Input Nilai per Jurusan
                                </h6>
                                <small class="text-dark opacity-8">
                                    Kelengkapan mapel ({{ $selectedTingkat ? 'Tingkat ' . $selectedTingkat : 'Semua Tingkat' }})
                                </small>
                            </div>

                            {{-- Filter Tingkat --}}
                            <form method="GET" action="{{ url()->current() }}#area-data-akademik">
                                <input type="hidden" name="kelas" value="{{ $selectedKelas }}">
                                <input type="hidden" name="semester" value="{{ $selectedSemester }}">
                                <input type="hidden" name="tahun_ajaran" value="{{ $selectedTa }}">
                                <input type="hidden" name="rentang_nilai" value="{{ $selectedRentang }}">

                                <select name="tingkat" class="form-select form-select-sm font-weight-bold border-success" style="min-width: 145px; background-color: #f8fafc;" onchange="this.form.submit()">
                                    <option value="">Semua Tingkat</option>
                                    <option value="10" {{ $selectedTingkat == '10' ? 'selected' : '' }}>Tingkat 10</option>
                                    <option value="11" {{ $selectedTingkat == '11' ? 'selected' : '' }}>Tingkat 11</option>
                                    <option value="12" {{ $selectedTingkat == '12' ? 'selected' : '' }}>Tingkat 12</option>
                                </select>
                            </form>
                        </div>

                        <div class="p-3">
                            <div style="height: 235px; position: relative;">
                                <canvas id="progressChart"></canvas>
                            </div>
                        </div>

                        {{-- Sub-Panel Rincian Mapel Belum Input --}}
                        <div class="px-3 py-2 border-top border-bottom" style="background-color: #dcfce7; border-color: #86efac !important;">
                            <span class="text-xs font-weight-bolder text-uppercase text-dark">
                                <i class="fas fa-exclamation-circle text-danger me-1"></i> Detail Mapel Belum Input Nilai
                            </span>
                        </div>

                        <div class="p-3 dash-scroll" style="max-height: 260px; overflow-y: auto;">
                            @forelse($progressDetail as $tingkat => $detail)
                                <div class="mb-3 pb-2 border-bottom" style="border-color: #bbf7d0 !important;">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <strong class="text-sm text-dark">Kelas {{ $tingkat }}</strong>
                                        <span class="badge {{ $detail['progress'] == 100 ? 'bg-success' : ($detail['progress'] >= 75 ? 'bg-info' : 'bg-danger') }}">
                                            {{ $detail['progress'] }}%
                                        </span>
                                    </div>

                                    @if(collect($detail['belum'])->isNotEmpty())
                                        <div class="d-flex flex-wrap gap-1 mt-1">
                                            @foreach($detail['belum'] as $mapel)
                                                <span class="badge text-dark border border-secondary text-xs font-weight-bold" style="background-color: #fef9c3;">
                                                    {{ $mapel }}
                                                </span>
                                            @endforeach
                                        </div>
                                    @else
                                        <div class="text-success text-xs font-weight-bold mt-1">
                                            <i class="fas fa-check-circle me-1"></i> Semua mapel sudah menginput nilai
                                        </div>
                                    @endif
                                </div>
                            @empty
                                <div class="text-center text-dark text-sm py-2">
                                    Tidak ada data rincian progress.
                                </div>
                            @endforelse
                        </div>
                    </div>

                </div>

                {{-- ===================== KOLOM KANAN ===================== --}}
                <div class="col-lg-6 d-flex flex-column gap-4">

                    {{-- C. STATUS KESIAPAN RAPOR --}}
                    <div class="dash-panel" style="background-color: #eef2ff; border-color: #a5b4fc;">
                        <div class="dash-panel-header d-flex flex-wrap justify-content-between align-items-center gap-2" style="background-color: #c7d2fe;">
                            <div>
                                <h6 class="font-weight-bolder text-dark mb-0">
                                    <i class="fas fa-clipboard-check text-primary me-1"></i> Status Kesiapan Rapor
                                </h6>
                                <small class="text-dark opacity-8">Rekap kelengkapan nilai seluruh rombel</small>
                            </div>

                            <div class="d-flex gap-2">
                                <span class="badge bg-success text-white text-xs">
                                    Siap: {{ $jmlSiap }}/{{ $totalKelasRapor }}
                                </span>
                                @if($jmlBelumSiap > 0)
                                    <span class="badge bg-danger text-white text-xs">
                                        Belum: {{ $jmlBelumSiap }}
                                    </span>
                                @endif
                            </div>
                        </div>

                        <div class="dash-scroll" style="max-height: 310px; overflow-y: auto;">
                            <table class="table table-sm table-hover align-items-center mb-0">
                                <thead class="sticky-top" style="background-color: #e0e7ff;">
                                    <tr class="text-xs text-uppercase text-dark">
                                        <th class="ps-3">Kelas</th>
                                        <th class="text-center">Tingkat</th>
                                        <th class="text-center pe-3">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($statusRapor as $row)
                                        <tr>
                                            <td class="ps-3 font-weight-bold text-sm text-dark">{{ $row['kelas'] }}</td>
                                            <td class="text-center text-sm text-dark">Tingkat {{ $row['tingkat'] }}</td>
                                            <td class="text-center pe-3">
                                                @if($row['status'] === 'Siap')
                                                    <span class="badge bg-success text-white px-3">
                                                        <i class="fas fa-check me-1"></i> Siap
                                                    </span>
                                                @elseif($row['status'] === 'Belum Siap')
                                                    <span class="badge bg-warning text-dark px-3">
                                                        <i class="fas fa-clock me-1"></i> Belum Siap
                                                    </span>
                                                @else
                                                    <span class="badge bg-danger text-white px-3">
                                                        {{ $row['status'] }}
                                                    </span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="3" class="text-center text-dark text-sm py-4">
                                                Data kesiapan rapor belum tersedia.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- D. DETAIL SISWA BERDASARKAN RENTANG NILAI --}}
                    <div class="dash-panel" style="background-color: #fff1f2; border-color: #fda4af;">
                        <div class="dash-panel-header d-flex flex-wrap justify-content-between align-items-center gap-2" style="background-color: #fecdd3;">
                            <div>
                                <h6 class="font-weight-bolder text-dark mb-0">
                                    <i class="fas fa-user-check text-danger me-1"></i> Detail Siswa per Rentang Nilai
                                </h6>
                                <small class="text-dark opacity-8">Filter siswa berdasarkan kategori capaian nilai</small>
                            </div>

                            <form method="GET" action="{{ url()->current() }}#area-data-akademik">
                                <input type="hidden" name="kelas" value="{{ $selectedKelas }}">
                                <input type="hidden" name="semester" value="{{ $selectedSemester }}">
                                <input type="hidden" name="tahun_ajaran" value="{{ $selectedTa }}">
                                <input type="hidden" name="tingkat" value="{{ $selectedTingkat }}">

                                <select name="rentang_nilai" class="form-select form-select-sm font-weight-bold border-danger" style="min-width: 155px; background-color: #f8fafc;" onchange="this.form.submit()">
                                    <option value="lt78" {{ $selectedRentang == 'lt78' ? 'selected' : '' }}>Nilai &lt; 78 (Remedial)</option>
                                    <option value="78_85" {{ $selectedRentang == '78_85' ? 'selected' : '' }}>Nilai 78 - 85</option>
                                    <option value="86_92" {{ $selectedRentang == '86_92' ? 'selected' : '' }}>Nilai 86 - 92</option>
                                    <option value="gte93" {{ $selectedRentang == 'gte93' ? 'selected' : '' }}>Nilai &ge; 93</option>
                                </select>
                            </form>
                        </div>

                        <div class="dash-scroll" style="max-height: 310px; overflow-y: auto;">
                            @if($detailNilaiMerah->count() > 0)
                                <table class="table table-sm table-hover align-items-center mb-0">
                                    <thead class="sticky-top" style="background-color: #ffe4e6;">
                                        <tr class="text-dark text-xs text-uppercase">
                                            <th class="ps-3">Nama Siswa</th>
                                            <th>Mata Pelajaran</th>
                                            <th class="text-center pe-3">Nilai</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($detailNilaiMerah as $row)
                                            <tr>
                                                <td class="ps-3 text-sm font-weight-bold text-dark">
                                                    {{ $row->siswa->nama_siswa ?? '-' }}
                                                </td>
                                                <td class="text-xs text-dark">
                                                    {{ $row->mapel->nama_mapel ?? '-' }}
                                                </td>
                                                <td class="text-center pe-3">
                                                    @php
                                                        $nilai = $row->nilai_akhir;
                                                        $warna = match(true) {
                                                            $nilai < 78 => 'danger',
                                                            $nilai <= 85 => 'warning text-dark',
                                                            $nilai <= 92 => 'info',
                                                            default => 'success'
                                                        };
                                                    @endphp
                                                    <span class="badge bg-{{ $warna }}">
                                                        {{ number_format($nilai, 1) }}
                                                    </span>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @else
                                <div class="text-dark text-sm text-center py-5">
                                    <i class="fas fa-smile-beam text-success fa-2x mb-2 d-block"></i>
                                    <strong>Tidak ada data siswa pada rentang nilai ini.</strong>
                                </div>
                            @endif
                        </div>
                    </div>

                </div>

            </div>
        </div>

    </div>

    <x-app.footer />
</main>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    // 1. Foldable Deskripsi Pengumuman (Tampilkan tombol hanya jika teks > 3 baris)
    const refreshEventToggleButtons = () => {
        document.querySelectorAll('.event-item-col').forEach(col => {
            if (col.style.display === 'none') return;

            const descEl = col.querySelector('.event-desc-text');
            const toggleBtn = col.querySelector('.toggle-event-desc-btn');
            if (!descEl || !toggleBtn) return;

            // Cek apakah konten lebih panjang dari tinggi tampilan 3 baris saat terlipat
            if (descEl.classList.contains('is-collapsed')) {
                if (descEl.scrollHeight > descEl.clientHeight + 2) {
                    toggleBtn.classList.remove('d-none');
                } else {
                    toggleBtn.classList.add('d-none');
                }
            }
        });
    };

    refreshEventToggleButtons();
    window.addEventListener('resize', refreshEventToggleButtons);

    document.querySelectorAll('.toggle-event-desc-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const cardBody = btn.closest('.flex-grow-1');
            const descEl = cardBody ? cardBody.querySelector('.event-desc-text') : null;
            if (!descEl) return;

            const isCollapsed = descEl.classList.toggle('is-collapsed');
            btn.setAttribute('aria-expanded', String(!isCollapsed));
            btn.innerHTML = isCollapsed
                ? '<i class="fas fa-chevron-down"></i> <span>Baca selengkapnya</span>'
                : '<i class="fas fa-chevron-up"></i> <span>Sembunyikan</span>';
        });
    });

    // 2. Filter Kategori Pengumuman & Agenda (Client-side)
    const eventFilterBtns = document.querySelectorAll('.filter-event-btn');
    const eventCols = document.querySelectorAll('.event-item-col');

    eventFilterBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            eventFilterBtns.forEach(b => {
                b.classList.remove('active', 'btn-dark');
                b.classList.add('btn-outline-dark');
            });
            btn.classList.remove('btn-outline-dark');
            btn.classList.add('active', 'btn-dark');

            const filter = btn.getAttribute('data-filter');
            eventCols.forEach(col => {
                const kat = col.getAttribute('data-kategori');
                col.style.display = (filter === 'all' || kat === filter) ? 'block' : 'none';
            });

            refreshEventToggleButtons();
        });
    });

    if (typeof Chart === 'undefined') {
        console.error('Chart.js belum termuat');
        return;
    }

    const progressLabels = @json($progressLabels ?? []);
    const progressData   = @json($progressData ?? []);
    const statistikNilai = @json($statistikNilai ?? []);

    // 3. BAR CHART - PROGRESS INPUT NILAI
    const progressCanvas = document.getElementById('progressChart');
    if (progressCanvas) {
        const barColors = progressData.map(val => {
            if (val >= 90) return '#16a34a'; // Hijau tegas
            if (val >= 60) return '#0284c7'; // Biru tegas
            if (val >= 30) return '#ea580c'; // Oranye tegas
            return '#dc2626';                // Merah tegas
        });

        new Chart(progressCanvas, {
            type: 'bar',
            data: {
                labels: progressLabels,
                datasets: [{
                    label: 'Kelengkapan (%)',
                    data: progressData,
                    backgroundColor: barColors,
                    borderRadius: 6,
                    maxBarThickness: 38
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: ctx => ` Progress: ${ctx.parsed.y}%`
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        max: 100,
                        ticks: {
                            callback: val => val + '%',
                            color: '#1e293b'
                        },
                        grid: {
                            borderDash: [4, 4],
                            color: 'rgba(15, 23, 42, 0.12)'
                        }
                    },
                    x: {
                        ticks: { color: '#1e293b' },
                        grid: { display: false }
                    }
                }
            }
        });
    }

    // 4. DONUT CHART - STATISTIK SEBARAN NILAI
    const donutCanvas = document.getElementById('chart-donut');
    if (donutCanvas) {
        new Chart(donutCanvas, {
            type: 'doughnut',
            data: {
                labels: ["Nilai < 78 (Perlu Bimbingan)", "78 – 85 (Cukup)", "86 – 92 (Baik)", "≥ 93 (Sangat Baik)"],
                datasets: [{
                    data: statistikNilai,
                    backgroundColor: [
                        '#e11d48',
                        '#f97316',
                        '#16a34a',
                        '#0284c7'
                    ],
                    borderWidth: 2,
                    borderColor: '#f0f9ff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '62%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: '#1e293b',
                            usePointStyle: true,
                            padding: 14,
                            font: { size: 11, weight: '600' }
                        }
                    }
                }
            }
        });
    }
});
</script>
@endpush