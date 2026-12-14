@extends('layouts.app') 

@section('page-title', 'Finalisasi Nilai Rapor')

@section('content')

<main class="main-content position-relative max-height-vh-100 h-100 border-radius-lg">
    <x-app.navbar />

    <div class="container-fluid py-4 px-5">
        
        {{-- ALERT SYSTEM (Jika Ada Error Misal Kelas Kosong) --}}
        @if (session('error'))
            <div class="alert bg-gradient-danger alert-dismissible text-white fade show" role="alert">
                <span class="text-sm"><strong>Peringatan!</strong> {{ session('error') }}</span>
                <button type="button" class="btn-close text-lg py-3 opacity-10" data-bs-dismiss="alert" aria-label="Close">&times;</button>
            </div>
        @endif
        @if (session('success'))
            <div class="alert bg-gradient-success alert-dismissible text-white fade show" role="alert">
                <span class="text-sm"><strong>Sukses!</strong> {{ session('success') }}</span>
                <button type="button" class="btn-close text-lg py-3 opacity-10" data-bs-dismiss="alert" aria-label="Close">&times;</button>
            </div>
        @endif

        {{-- CARD FILTER --}}
        <div class="card shadow-sm border mb-4">
            <div class="card-body p-3">
                <form id="filterFormWali" action="{{ route('walikelas.monitoring.wali') }}" method="GET" class="row g-3 align-items-end mb-0">
                    <div class="col-md-4">
                        <label class="form-label fw-bold text-xs text-uppercase text-secondary">Pilih Kelas</label>
                        <select name="id_kelas" class="form-select border-secondary ps-2" onchange="showLoading('Memuat kelas...');">
                            {{-- Jika tidak ada kelas, munculkan pesan --}}
                            @if($kelasList->isEmpty())
                                <option value="">- Tidak ada kelas binaan -</option>
                            @endif
                            
                            @foreach($kelasList as $k)
                                <option value="{{ $k->id_kelas }}" {{ $selected_kelas_id == $k->id_kelas ? 'selected' : '' }}>
                                    {{ $k->nama_kelas }} ({{ $k->wali_kelas ?? 'Tanpa Wali' }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold text-xs text-uppercase text-secondary">Semester</label>
                        <select name="semester" class="form-select border-secondary ps-2" onchange="showLoading('Memuat data semester...');">
                            <option value="Ganjil" {{ $semester == 'Ganjil' ? 'selected' : '' }}>Ganjil</option>
                            <option value="Genap" {{ $semester == 'Genap' ? 'selected' : '' }}>Genap</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold text-xs text-uppercase text-secondary">Tahun Ajaran</label>
                        <select name="tahun_ajaran" class="form-select border-secondary ps-2" onchange="showLoading('Memuat tahun ajaran...');">
                            @foreach($tahunAjaranList as $ta)
                                <option value="{{ $ta }}" {{ $tahun_ajaran == $ta ? 'selected' : '' }}>{{ $ta }}</option>
                            @endforeach
                        </select>
                    </div>
                    {{-- Hidden Submit untuk Handle Event Onchange --}}
                    <button type="submit" class="d-none"></button>
                </form>
            </div>
        </div>

        {{-- JIKA DATA KELAS DITEMUKAN, TAMPILKAN UI BERIKUT --}}
        @if($dataKelas)
            
            {{-- HEADER BANNER --}}
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card shadow-sm border-0 bg-gradient-primary overflow-hidden position-relative">
                        <div class="position-absolute top-0 end-0 opacity-1 pe-3 pt-3">
                            <i class="fas fa-clipboard-check text-white" style="font-size: 10rem;"></i>
                        </div>
                        <div class="card-body p-4 position-relative z-index-1">
                            <div class="row align-items-center text-white">
                                <div class="col-md-7">
                                    <h3 class="text-white font-weight-bold mb-1">{{ $dataKelas->kelas->nama_kelas }}</h3>
                                    <p class="text-white opacity-8 mb-2"><i class="fas fa-user-tie me-2"></i> Wali Kelas: {{ $dataKelas->wali_kelas }}</p>
                                    
                                    <span class="badge border border-white text-white fw-bold bg-transparent">
                                        Semester {{ $semester }} - {{ $tahun_ajaran }}
                                    </span>
                                </div>
                                <div class="col-md-5 text-end mt-4 mt-md-0">
                                    <div class="d-flex justify-content-md-end justify-content-between gap-4">
                                        <div class="text-center">
                                            <span class="text-xs text-uppercase font-weight-bold d-block opacity-8 mb-1">Nilai Mapel</span>
                                            <h4 class="text-white mb-0">{{ $dataKelas->mapel_selesai }} <span class="text-sm fw-normal opacity-8">/ {{ $dataKelas->jml_mapel }} Mapel</span></h4>
                                            <div class="progress mt-2 mx-auto" style="height: 4px; width: 100px; background: rgba(255,255,255,0.3);">
                                                <div class="progress-bar bg-white" role="progressbar" style="width: {{ $dataKelas->persen }}%"></div>
                                            </div>
                                        </div>
                                        <div class="text-center">
                                            <span class="text-xs text-uppercase font-weight-bold d-block opacity-8 mb-1">Catatan Wali</span>
                                            <h4 class="text-white mb-0">{{ $dataKelas->persen_catatan }}% <span class="text-sm fw-normal opacity-8">Siswa</span></h4>
                                            <div class="progress mt-2 mx-auto" style="height: 4px; width: 100px; background: rgba(255,255,255,0.3);">
                                                <div class="progress-bar bg-warning" role="progressbar" style="width: {{ $dataKelas->persen_catatan }}%"></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- INFO BOBOT NILAI --}}
            @if(isset($bobotInfo) && $bobotInfo)
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card shadow-sm border border-light bg-gray-50">
                        <div class="card-body p-3 d-flex align-items-center">
                            <div class="icon icon-shape bg-gradient-info shadow-info text-center border-radius-md me-3">
                                <i class="fas fa-balance-scale text-white text-lg opacity-10"></i>
                            </div>
                            <div>
                                <h6 class="mb-0 text-sm font-weight-bold text-dark">Informasi Bobot Penilaian (Semester {{ $semester }})</h6>
                                <p class="text-xs text-secondary mb-0">
                                    Hitungan Nilai Akhir (NA) saat proses Take-Over akan dikalkulasi berdasarkan: 
                                    <b>{{ $bobotInfo->bobot_sumatif }}%</b> Rata-rata Sumatif Harian <i class="fas fa-plus mx-1 text-muted text-xxs"></i> 
                                    <b>{{ $bobotInfo->bobot_project }}%</b> Nilai Akhir Semester (Sumatif Akhir).
                                    <span class="d-block mt-1 text-info font-weight-bold">
                                        <i class="fas fa-info-circle me-1"></i> Syarat minimal Nilai Sumatif Harian yang wajib diinput oleh Guru adalah <b>{{ $bobotInfo->jumlah_sumatif }} Nilai</b>.
                                    </span>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            @endif
            
            {{-- AREA AKSI / TRIGGER --}}
            @php
                $gateColor = $gate['color'] ?? 'primary';
                $gateIcon  = $gate['icon'] ?? 'fas fa-file-signature';
                $gateTitle = $gate['title'] ?? 'Finalisasi Data Rapor';
                $btnLabel  = $gate['btn_label'] ?? ($gate['allowed'] ? 'GENERATE RAPOR' : 'GENERATE TERKUNCI');
                $msgTextClass = match($gateColor) {
                    'success' => 'text-success',
                    'primary' => 'text-primary',
                    'warning' => 'text-dark',
                    'dark'    => 'text-dark',
                    default   => 'text-danger',
                };
            @endphp
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card shadow-sm border border-start-5 border-{{ $gateColor }}">
                        <div class="card-body d-flex flex-column flex-md-row justify-content-between align-items-center p-3">
                            <div class="pe-md-4 mb-3 mb-md-0">
                                <h5 class="mb-1 text-dark font-weight-bold">
                                    <i class="{{ $gateIcon }} me-2 text-{{ $gateColor }}"></i> {{ $gateTitle }}
                                </h5>
                                <p class="text-sm {{ $msgTextClass }} font-weight-bold mb-0">
                                    {{ $gate['message'] }}
                                </p>
                            </div>
                            <div>
                                {{-- FORM GENERATE --}}
                                <form id="formGenerateRapor" action="{{ route('walikelas.generate.rapor.walikelas') }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="id_kelas" value="{{ $dataKelas->kelas->id_kelas }}">
                                    <input type="hidden" name="tahun_ajaran" value="{{ $tahun_ajaran }}">
                                    <input type="hidden" name="semester" value="{{ $semester }}">
                                    
                                    @if($gate['allowed'])
                                        <button type="button" onclick="prosesGenerate()" class="btn btn-{{ $gateColor }} bg-gradient-{{ $gateColor }} btn-lg mb-0 shadow-sm text-nowrap">
                                            <i class="fas fa-check-double me-2"></i> {{ $btnLabel }}
                                        </button>
                                    @else
                                        <button type="button" class="btn {{ $gateColor === 'success' ? 'btn-success opacity-8' : 'btn-secondary' }} btn-lg mb-0 cursor-not-allowed text-nowrap" disabled>
                                            <i class="{{ $gateColor === 'success' ? 'fas fa-check-circle' : 'fas fa-lock' }} me-2"></i> {{ $btnLabel }}
                                        </button>
                                    @endif
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- KONTEN UTAMA --}}
            <div class="row">
                <div class="col-12">
                    <div class="card shadow-sm border">
                        <div class="card-header p-3 pb-0">
                            <ul class="nav nav-tabs border-bottom-0" id="waliTab" role="tablist">
                                <li class="nav-item"><a class="nav-link active font-weight-bold" id="nilai-tab" data-bs-toggle="tab" href="#nilai" role="tab"><i class="fas fa-book me-1 text-primary"></i> Status Nilai Mapel</a></li>
                                <li class="nav-item"><a class="nav-link font-weight-bold" id="catatan-tab" data-bs-toggle="tab" href="#catatan" role="tab"><i class="fas fa-user-edit me-1 text-warning"></i> Status Catatan & Absen</a></li>
                            </ul>
                        </div>

                        <div class="card-body p-0">
                            <div class="tab-content" id="waliTabContent">
                                <div class="tab-pane fade show active" id="nilai" role="tabpanel">
                                    <div class="table-responsive">
                                        <table class="table table-hover align-items-center mb-0">
                                            <thead class="bg-gray-100">
                                                <tr>
                                                    <th class="ps-3 text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Mata Pelajaran</th>
                                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Guru Pengampu</th>
                                                    <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Progress Input</th>
                                                    <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Status</th>
                                                    <th></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($dataKelas->detail as $m)
                                                <tr>
                                                    <td class="ps-3 py-3">
                                                        <div class="d-flex flex-column justify-content-center">
                                                            <h6 class="mb-0 text-sm text-dark">{{ $m['mapel'] }}</h6>
                                                            <span class="text-xs text-secondary">Kelompok {{ $m['kategori'] ?? '-' }}</span>
                                                        </div>
                                                    </td>
                                                    <td><p class="text-xs font-weight-bold mb-0 text-dark">{{ $m['guru'] }}</p></td>
                                                    <td class="align-middle text-center">
                                                        <div class="d-flex align-items-center justify-content-center">
                                                            <span class="me-2 text-xs font-weight-bold">{{ $m['persen'] }}%</span>
                                                            <div class="progress" style="width: 80px; height: 4px;">
                                                                <div class="progress-bar bg-gradient-{{ $m['persen'] >= 100 ? 'success' : 'info' }}" role="progressbar" style="width: {{ $m['persen'] }}%"></div>
                                                            </div>
                                                        </div>
                                                        <span class="text-xxs text-secondary">({{ $m['progress'] }} / {{ $m['total'] }} Siswa)</span>
                                                    </td>
                                                    <td class="align-middle text-center">
                                                        @if($m['status'] == 'cetak') 
                                                            <span class="badge badge-sm bg-dark text-white"><i class="fas fa-lock me-1"></i> TERCETAK</span>
                                                        @elseif($m['status'] == 'final') 
                                                            <span class="badge badge-sm bg-gradient-success"><i class="fas fa-check me-1"></i> FINAL</span>
                                                        @elseif($m['status'] == 'update') 
                                                            <span class="badge badge-sm bg-gradient-warning text-dark"><i class="fas fa-exclamation-triangle me-1"></i> UPDATE</span>
                                                        @elseif($m['status'] == 'ready') 
                                                            <span class="badge badge-sm bg-gradient-info" title="Nilai lengkap dan guru sudah melakukan Simpan Finalisasi di Rekap Nilai"><i class="fas fa-check-circle me-1"></i> SIAP</span>
                                                        @elseif($m['status'] == 'ready_unfinal') 
                                                            <span class="badge badge-sm bg-warning-soft border border-warning" title="Nilai sudah lengkap namun guru belum menekan Simpan Finalisasi di Rekap Nilai"><i class="fas fa-hourglass-half me-1"></i> SIAP (BELUM FINAL)</span>
                                                        @elseif($m['status'] == 'proses') 
                                                            <span class="badge badge-sm bg-gradient-secondary"><i class="fas fa-spinner fa-spin me-1"></i> PROSES</span>
                                                        @else 
                                                            <span class="badge badge-sm bg-gradient-danger"><i class="fas fa-times me-1"></i> KOSONG</span> 
                                                        @endif
                                                    </td>
                                                    <td class="align-middle text-center">
                                                        <a href="{{ route('nilai.rekap.index', ['id_kelas' => $dataKelas->kelas->id_kelas, 'id_mapel' => $m['id_mapel'], 'semester' => $semester, 'tahun_ajaran' => $tahun_ajaran]) }}" target="_blank" class="btn btn-xs btn-outline-primary mb-0" title="Lihat Detail"><i class="fas fa-search"></i></a>
                                                    </td>
                                                </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <div class="tab-pane fade" id="catatan" role="tabpanel">
                                    <div class="table-responsive p-0">
                                        <table class="table table-hover align-items-center mb-0">
                                            <thead class="bg-gray-100">
                                                <tr>
                                                    <th class="ps-3 text-uppercase text-secondary text-xxs font-weight-bolder opacity-7" style="width: 20%;">Siswa</th>
                                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7" style="width: 20%;">Kokurikuler</th>
                                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7" style="width: 20%;">Ekstrakurikuler</th>
                                                    <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7" style="width: 10%;">Absensi</th>
                                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7" style="width: 15%;">Catatan</th>
                                                    <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7" style="width: 5%;">Kenaikan</th>
                                                    <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7" style="width: 10%;">Status</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($dataKelas->detail_catatan as $cat)
                                                <tr class="{{ $cat['status'] == 'kosong' ? 'bg-white' : '' }}">
                                                    <td class="ps-3 py-3 align-top">
                                                        <div class="d-flex flex-column">
                                                            <h6 class="mb-0 text-sm {{ $cat['status'] == 'kosong' ? 'text-danger' : 'text-dark' }}">{{ $cat['nama_siswa'] }}</h6>
                                                            <span class="text-xs text-secondary">{{ $cat['nisn'] }}</span>
                                                        </div>
                                                    </td>
                                                    <td class="align-top py-3"><span class="text-xs text-secondary text-wrap d-block" style="max-width: 200px;" data-bs-toggle="tooltip" title="{{ $cat['kokurikuler_full'] }}">{{ $cat['kokurikuler_short'] }}</span></td>
                                                    <td class="align-top py-3"><span class="text-xs text-secondary d-block text-wrap">{!! $cat['ekskul_html'] !!}</span></td>
                                                    <td class="align-middle text-center align-top py-3">
                                                        <span class="badge badge-sm bg-light text-dark border">S: <b class="text-danger">{{ $cat['sakit'] }}</b> | I: <b class="text-warning">{{ $cat['ijin'] }}</b> | A: <b class="text-dark">{{ $cat['alpha'] }}</b></span>
                                                    </td>
                                                    <td class="align-top py-3"><span class="text-xs text-secondary text-wrap d-block" style="max-width: 200px;" data-bs-toggle="tooltip" title="{{ $cat['catatan_full'] }}">{{ $cat['catatan_short'] }}</span></td>
                                                    <td class="align-top py-3 text-center">
                                                        {{-- LOGIKA TAMPILAN STATUS KENAIKAN --}}
                                                        @if(strtoupper($semester) == 'GENAP')
                                                            @if(isset($cat['status_kenaikan']))
                                                                @if($cat['status_kenaikan'] == 'naik_kelas')
                                                                    <span class="badge badge-sm bg-gradient-success"><i class="fas fa-level-up-alt"></i> NAIK</span>
                                                                @elseif($cat['status_kenaikan'] == 'tinggal_kelas')
                                                                    <span class="badge badge-sm bg-gradient-danger"><i class="fas fa-level-down-alt"></i> TINGGAL</span>
                                                                @else
                                                                    <span class="badge badge-sm bg-secondary opacity-5">-</span>
                                                                @endif
                                                            @else
                                                                <span class="badge badge-sm bg-secondary opacity-5">-</span>
                                                            @endif
                                                        @else
                                                            <span class="text-xs text-secondary">-</span>
                                                        @endif
                                                    </td>
                                                    <td class="align-middle text-center align-top py-3">
                                                        @if($cat['status'] == 'cetak') 
                                                            <span class="badge badge-sm bg-dark text-white"><i class="fas fa-lock me-1"></i> TERCETAK</span>
                                                        @elseif($cat['status'] == 'final') 
                                                            <span class="badge badge-sm bg-gradient-success"><i class="fas fa-check me-1"></i> FINAL</span>
                                                        @elseif($cat['status'] == 'update') 
                                                            <span class="badge badge-sm bg-gradient-warning text-dark"><i class="fas fa-exclamation-triangle me-1"></i> UPDATE</span>
                                                        @elseif($cat['status'] == 'ready') 
                                                            <span class="badge badge-sm bg-gradient-info"><i class="fas fa-check-circle me-1"></i> SIAP</span>
                                                        @elseif($cat['status'] == 'proses') 
                                                            <span class="badge badge-sm bg-gradient-secondary"><i class="fas fa-spinner fa-spin me-1"></i> PROSES</span>
                                                        @else 
                                                            <span class="badge badge-sm bg-gradient-danger"><i class="fas fa-times me-1"></i> KOSONG</span> 
                                                        @endif
                                                    </td>
                                                </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
    <x-app.footer />
</main>

{{-- OVERLAY LOADING (DI LUAR MAIN) --}}
<div id="loadingOverlay" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.7); justify-content: center; align-items: center; color: white; font-size: 1.5rem; z-index: 999999;">
    <div class="d-flex flex-column align-items: center">
        <div class="spinner-border text-light mb-3" style="width: 3rem; height: 3rem;" role="status"></div> 
        <span>Sedang memproses...</span>
    </div>
</div>

<style>
    /* Styling khusus agar mirip referensi */
    .bg-gray-100 { background-color: #f3f4f6 !important; }
    
    /* Soft Red Alert */
    .bg-danger-soft { background-color: #fee2e2 !important; color: #b91c1c !important; }
    
    /* Soft Orange Alert */
    .bg-warning-soft { background-color: #ffedd5 !important; color: #c2410c !important; }

    .badge.bg-dark { background-color: #1f2937 !important; color: white; }
    
    /* Custom Border for Gatekeeper */
    .border-start-5 {
        border-left: 5px solid !important;
    }
</style>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
    // Init Tooltip Bootstrap
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) { return new bootstrap.Tooltip(tooltipTriggerEl) })

    // FUNGSI LOADING UNTUK FILTER DROPDOWN
    function showLoading(textMsg = 'Memuat data...') {
        $('#loadingOverlay span').text(textMsg);
        $('#loadingOverlay').attr('style', 'display: flex !important; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.7); justify-content: center; align-items: center; color: white; font-size: 1.5rem; z-index: 999999;');
        $('#filterFormWali').submit();
    }

    // FUNGSI MANUAL UNTUK GENERATE
    function prosesGenerate() {
        if (confirm('Apakah Anda yakin data sudah lengkap? Data Rapor akan digenerate dan dikunci.')) {
            $('#loadingOverlay span').text('Sedang memproses penyusunan rapor...');
            $('#loadingOverlay').attr('style', 'display: flex !important; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.7); justify-content: center; align-items: center; color: white; font-size: 1.5rem; z-index: 999999;');
            
            setTimeout(function() {
                document.getElementById('formGenerateRapor').submit();
            }, 100);
        }
    }
</script>

@endsection