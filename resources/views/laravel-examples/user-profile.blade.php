@extends('layouts.app')

@section('page-title', 'Profil Pengguna')

@section('content')
@php
    $guruData = $guru ?? ($user->guru ?? null);
    $detailData = $detail ?? ($guruData ? $guruData->detailGuru : null);
    $isGuru = !empty($guruData);
@endphp

<main class="main-content position-relative max-height-vh-100 h-100 border-radius-lg">
    <x-app.navbar />

    <div class="container-fluid py-4 px-4 px-md-5">
        <div class="row justify-content-center">
            <div class="col-lg-10">

                <div class="card shadow-sm border-0">
                    {{-- Header --}}
                    <div class="card-header bg-gradient-primary text-white d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="mb-0 text-white font-weight-bold">
                                <i class="fas fa-user-circle me-2"></i>
                                {{ $isGuru ? 'Profil & Biodata Guru' : 'Profil Pengguna' }}
                            </h6>
                            <small class="text-white opacity-8">
                                {{ $isGuru ? 'Perbarui gelar nama, biodata pribadi, kontak, serta keamanan akun Anda.' : 'Kelola informasi dasar akun dan keamanan password Anda.' }}
                            </small>
                        </div>
                        @if($isGuru)
                            <span class="badge bg-white text-primary">{{ strtoupper($guruData->status ?? 'AKTIF') }}</span>
                        @endif
                    </div>

                    <div class="card-body p-4">

                        {{-- Notifikasi --}}
                        @if (session('success'))
                            <div class="alert alert-success text-dark alert-dismissible fade show" role="alert">
                                <i class="fas fa-check-circle me-1"></i> {{ session('success') }}
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        @endif

                        @if (session('error'))
                            <div class="alert alert-danger text-dark alert-dismissible fade show" role="alert">
                                <i class="fas fa-exclamation-triangle me-1"></i> {{ session('error') }}
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        @endif

                        @if ($errors->any())
                            <div class="alert alert-danger text-white">
                                <strong class="d-block mb-1"><i class="fas fa-times-circle me-1"></i> Periksa kembali inputan berikut:</strong>
                                <ul class="mb-0 ps-3">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <form action="{{ route('profile.update') }}" method="POST">
                            @csrf
                            @method('PUT')

                            {{-- ===================================================================== --}}
                            {{-- AREA 1 (PALING ATAS): KEAMANAN AKUN & UBAH PASSWORD (OPSIONAL)        --}}
                            {{-- ===================================================================== --}}
                            <div class="border border-warning rounded-3 p-3 p-md-4 mb-4 bg-light">
                                <div class="d-flex align-items-center mb-2">
                                    <span class="badge bg-warning text-dark me-2">
                                        <i class="fas fa-key"></i> KEAMANAN AKUN
                                    </span>
                                    <h6 class="text-uppercase text-sm font-weight-bold mb-0 text-dark">
                                        Ubah Password Login (Opsional)
                                    </h6>
                                </div>

                                <div class="alert alert-warning text-dark py-2 px-3 mb-3 text-xs border-0">
                                    <i class="fas fa-info-circle me-1"></i>
                                    <strong>Perhatian:</strong> Bagian ini <strong>hanya diisi bila diperlukan</strong>.
                                    <strong>Biarkan kosong</strong> pada kedua kolom di bawah ini jika Anda tidak ingin mengubah password saat ini.
                                </div>

                                <div class="row">
                                    <div class="col-md-6 mb-3 mb-md-0">
                                        <label class="form-label font-weight-bold">Password Baru</label>
                                        <div class="input-group">
                                            <input type="password"
                                                   name="password"
                                                   id="password"
                                                   class="form-control bg-white"
                                                   autocomplete="new-password"
                                                   placeholder="Biarkan kosong jika tidak diubah">
                                            <span class="input-group-text cursor-pointer bg-white"
                                                  onclick="togglePassword('password', this)"
                                                  title="Tampilkan/Sembunyikan Password">
                                                <i class="fas fa-eye"></i>
                                            </span>
                                        </div>
                                        <small class="text-muted">Minimal 6 karakter jika diisi.</small>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label font-weight-bold">Konfirmasi Password Baru</label>
                                        <div class="input-group">
                                            <input type="password"
                                                   name="password_confirmation"
                                                   id="password_confirmation"
                                                   class="form-control bg-white"
                                                   autocomplete="new-password"
                                                   placeholder="Ulangi password baru (kosongkan jika tidak diubah)">
                                            <span class="input-group-text cursor-pointer bg-white"
                                                  onclick="togglePassword('password_confirmation', this)"
                                                  title="Tampilkan/Sembunyikan Konfirmasi Password">
                                                <i class="fas fa-eye"></i>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <hr class="horizontal dark my-4">

                            @if($isGuru)
                                {{-- ===================================================================== --}}
                                {{-- AREA 2: DATA KEPEGAWAIAN (DIKUNCI / READ-ONLY - HANYA ADMIN)          --}}
                                {{-- ===================================================================== --}}
                                <div class="mb-4">
                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <h6 class="text-uppercase text-sm font-weight-bold text-secondary mb-0">
                                            <i class="fas fa-lock me-1"></i> Data Kepegawaian (Dikunci / Read-Only)
                                        </h6>
                                        <span class="text-xs text-muted">Hubungi Admin Sekolah jika terdapat ketidaksesuaian data berikut.</span>
                                    </div>

                                    <div class="row g-3 bg-gray-100 p-3 rounded-3 border">
                                        <div class="col-md-4">
                                            <label class="form-label text-xs text-uppercase text-muted mb-1">NIP</label>
                                            <input type="text" class="form-control form-control-sm bg-white" value="{{ $guruData->nip ?: '-' }}" readonly disabled>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label text-xs text-uppercase text-muted mb-1">NUPTK</label>
                                            <input type="text" class="form-control form-control-sm bg-white" value="{{ $guruData->nuptk ?: '-' }}" readonly disabled>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label text-xs text-uppercase text-muted mb-1">Jenis PTK</label>
                                            <input type="text" class="form-control form-control-sm bg-white" value="{{ $guruData->jenis_ptk ?: '-' }}" readonly disabled>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label text-xs text-uppercase text-muted mb-1">Status Kepegawaian</label>
                                            <input type="text" class="form-control form-control-sm bg-white" value="{{ $detailData->status_kepegawaian ?? '-' }}" readonly disabled>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label text-xs text-uppercase text-muted mb-1">Pangkat / Golongan</label>
                                            <input type="text" class="form-control form-control-sm bg-white" value="{{ $detailData->pangkat_gol ?? '-' }}" readonly disabled>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label text-xs text-uppercase text-muted mb-1">Tugas Tambahan</label>
                                            <input type="text" class="form-control form-control-sm bg-white" value="{{ $detailData->tugas_tambahan ?? '-' }}" readonly disabled>
                                        </div>
                                    </div>
                                </div>

                                <hr class="horizontal dark my-4">

                                {{-- ===================================================================== --}}
                                {{-- AREA 3: IDENTITAS UTAMA & GELAR (DAPAT DIUBAH GURU)                   --}}
                                {{-- ===================================================================== --}}
                                <h6 class="text-uppercase text-sm font-weight-bold text-primary mb-3">
                                    <i class="fas fa-id-card me-1"></i> Identitas Utama & Kontak
                                </h6>

                                <div class="row">
                                    <div class="col-md-8 mb-3">
                                        <label class="form-label font-weight-bold">Nama Lengkap Beserta Gelar <span class="text-danger">*</span></label>
                                        <input type="text"
                                               name="nama_guru"
                                               class="form-control"
                                               value="{{ old('nama_guru', $guruData->nama_guru) }}"
                                               placeholder="Contoh: Drs. Ahmad Fauzi, S.Pd., M.Pd."
                                               required>
                                        <small class="text-muted">Anda dapat menambahkan atau memperbarui gelar akademik/profesi pada kolom ini (akan tampil di cetakan rapor).</small>
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label font-weight-bold">Jenis Kelamin <span class="text-danger">*</span></label>
                                        @php $jkVal = old('jenis_kelamin', $guruData->jenis_kelamin); @endphp
                                        <select name="jenis_kelamin" class="form-select" required>
                                            <option value="Laki-laki" {{ in_array($jkVal, ['Laki-laki', 'L']) ? 'selected' : '' }}>Laki-laki</option>
                                            <option value="Perempuan" {{ in_array($jkVal, ['Perempuan', 'P']) ? 'selected' : '' }}>Perempuan</option>
                                        </select>
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label font-weight-bold">Email Aktif (Login & Kontak) <span class="text-danger">*</span></label>
                                        <input type="email"
                                               name="email"
                                               class="form-control"
                                               value="{{ old('email', $detailData->email ?? $user->email) }}"
                                               required>
                                    </div>

                                    <div class="col-md-3 mb-3">
                                        <label class="form-label font-weight-bold">No. HP / WhatsApp</label>
                                        <input type="text"
                                               name="no_hp"
                                               class="form-control"
                                               value="{{ old('no_hp', $detailData->no_hp ?? $user->phone) }}"
                                               placeholder="08xxxxxxxxxx">
                                    </div>

                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">No. Telepon Rumah</label>
                                        <input type="text"
                                               name="no_telp"
                                               class="form-control"
                                               value="{{ old('no_telp', $detailData->no_telp ?? '') }}">
                                    </div>
                                </div>

                                <hr class="horizontal dark my-4">

                                {{-- ===================================================================== --}}
                                {{-- AREA 4: BIODATA PRIBADI                                               --}}
                                {{-- ===================================================================== --}}
                                <h6 class="text-uppercase text-sm font-weight-bold text-primary mb-3">
                                    <i class="fas fa-user me-1"></i> Biodata Pribadi
                                </h6>

                                <div class="row">
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">Tempat Lahir</label>
                                        <input type="text"
                                               name="tempat_lahir"
                                               class="form-control"
                                               value="{{ old('tempat_lahir', $detailData->tempat_lahir ?? '') }}">
                                    </div>

                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">Tanggal Lahir</label>
                                        <input type="date"
                                               name="tanggal_lahir"
                                               class="form-control"
                                               value="{{ old('tanggal_lahir', $detailData->tanggal_lahir ?? '') }}">
                                    </div>

                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">Agama</label>
                                        @php $agamaVal = old('agama', $detailData->agama ?? ''); @endphp
                                        <select name="agama" class="form-select">
                                            <option value="">-- Pilih Agama --</option>
                                            @foreach(['Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha', 'Konghucu', 'Lainnya'] as $agm)
                                                <option value="{{ $agm }}" {{ $agamaVal === $agm ? 'selected' : '' }}>{{ $agm }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">Kewarganegaraan</label>
                                        <input type="text"
                                               name="kewarganegaraan"
                                               class="form-control"
                                               value="{{ old('kewarganegaraan', $detailData->kewarganegaraan ?? 'Indonesia') }}">
                                    </div>
                                </div>

                                <hr class="horizontal dark my-4">

                                {{-- ===================================================================== --}}
                                {{-- AREA 5: ALAMAT & DOMISILI                                             --}}
                                {{-- ===================================================================== --}}
                                <h6 class="text-uppercase text-sm font-weight-bold text-primary mb-3">
                                    <i class="fas fa-map-marker-alt me-1"></i> Alamat & Domisili
                                </h6>

                                <div class="row">
                                    <div class="col-md-8 mb-3">
                                        <label class="form-label">Alamat Jalan / Perumahan</label>
                                        <input type="text"
                                               name="alamat"
                                               class="form-control"
                                               value="{{ old('alamat', $detailData->alamat ?? '') }}">
                                    </div>

                                    <div class="col-md-2 mb-3">
                                        <label class="form-label">RT</label>
                                        <input type="text"
                                               name="rt"
                                               class="form-control"
                                               value="{{ old('rt', $detailData->rt ?? '') }}">
                                    </div>

                                    <div class="col-md-2 mb-3">
                                        <label class="form-label">RW</label>
                                        <input type="text"
                                               name="rw"
                                               class="form-control"
                                               value="{{ old('rw', $detailData->rw ?? '') }}">
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Dusun / Lingkungan</label>
                                        <input type="text"
                                               name="dusun"
                                               class="form-control"
                                               value="{{ old('dusun', $detailData->dusun ?? '') }}">
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Desa / Kelurahan</label>
                                        <input type="text"
                                               name="kelurahan"
                                               class="form-control"
                                               value="{{ old('kelurahan', $detailData->kelurahan ?? '') }}">
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Kecamatan</label>
                                        <input type="text"
                                               name="kecamatan"
                                               class="form-control"
                                               value="{{ old('kecamatan', $detailData->kecamatan ?? '') }}">
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Kode Pos</label>
                                        <input type="text"
                                               name="kode_pos"
                                               class="form-control"
                                               value="{{ old('kode_pos', $detailData->kode_pos ?? '') }}">
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Lintang (Latitude)</label>
                                        <input type="text"
                                               name="lintang"
                                               class="form-control"
                                               value="{{ old('lintang', $detailData->lintang ?? '') }}">
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Bujur (Longitude)</label>
                                        <input type="text"
                                               name="bujur"
                                               class="form-control"
                                               value="{{ old('bujur', $detailData->bujur ?? '') }}">
                                    </div>
                                </div>

                                <hr class="horizontal dark my-4">

                                {{-- ===================================================================== --}}
                                {{-- AREA 6: DATA KEPENDUDUKAN & KELUARGA                                  --}}
                                {{-- ===================================================================== --}}
                                <h6 class="text-uppercase text-sm font-weight-bold text-primary mb-3">
                                    <i class="fas fa-users me-1"></i> Data Kependudukan & Keluarga
                                </h6>

                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">NIK</label>
                                        <input type="text"
                                               name="nik"
                                               class="form-control"
                                               maxlength="20"
                                               value="{{ old('nik', $detailData->nik ?? '') }}">
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Nomor KK</label>
                                        <input type="text"
                                               name="no_kk"
                                               class="form-control"
                                               maxlength="20"
                                               value="{{ old('no_kk', $detailData->no_kk ?? '') }}">
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Status Perkawinan</label>
                                        @php $kawinVal = old('status_perkawinan', $detailData->status_perkawinan ?? ''); @endphp
                                        <select name="status_perkawinan" class="form-select">
                                            <option value="">-- Pilih Status --</option>
                                            @foreach(['Kawin', 'Belum Kawin', 'Janda/Duda'] as $stK)
                                                <option value="{{ $stK }}" {{ $kawinVal === $stK ? 'selected' : '' }}>{{ $stK }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Nama Suami / Istri</label>
                                        <input type="text"
                                               name="nama_suami_istri"
                                               class="form-control"
                                               value="{{ old('nama_suami_istri', $detailData->nama_suami_istri ?? '') }}">
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">NIP Suami / Istri</label>
                                        <input type="text"
                                               name="nip_suami_istri"
                                               class="form-control"
                                               value="{{ old('nip_suami_istri', $detailData->nip_suami_istri ?? '') }}">
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Pekerjaan Suami / Istri</label>
                                        <input type="text"
                                               name="pekerjaan_suami_istri"
                                               class="form-control"
                                               value="{{ old('pekerjaan_suami_istri', $detailData->pekerjaan_suami_istri ?? '') }}">
                                    </div>
                                </div>

                                <hr class="horizontal dark my-4">

                                {{-- ===================================================================== --}}
                                {{-- AREA 7: DATA PAJAK, REKENING BANK & KOMPETENSI KHUSUS                 --}}
                                {{-- ===================================================================== --}}
                                <h6 class="text-uppercase text-sm font-weight-bold text-primary mb-3">
                                    <i class="fas fa-university me-1"></i> Pajak, Rekening & Kompetensi Khusus
                                </h6>

                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">NPWP</label>
                                        <input type="text"
                                               name="npwp"
                                               class="form-control"
                                               value="{{ old('npwp', $detailData->npwp ?? '') }}">
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Nama Wajib Pajak</label>
                                        <input type="text"
                                               name="nama_wajib_pajak"
                                               class="form-control"
                                               value="{{ old('nama_wajib_pajak', $detailData->nama_wajib_pajak ?? '') }}">
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Nama Bank</label>
                                        <input type="text"
                                               name="bank"
                                               class="form-control"
                                               placeholder="Contoh: Bank Jateng / BRI"
                                               value="{{ old('bank', $detailData->bank ?? '') }}">
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Nomor Rekening Bank</label>
                                        <input type="text"
                                               name="norek_bank"
                                               class="form-control"
                                               value="{{ old('norek_bank', $detailData->norek_bank ?? '') }}">
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Rekening Atas Nama</label>
                                        <input type="text"
                                               name="nama_rek"
                                               class="form-control"
                                               value="{{ old('nama_rek', $detailData->nama_rek ?? '') }}">
                                    </div>

                                    <div class="col-md-6 mt-2">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input"
                                                   type="checkbox"
                                                   id="keahlian_braille"
                                                   name="keahlian_braille"
                                                   value="1"
                                                   {{ old('keahlian_braille', $detailData->keahlian_braille ?? 0) ? 'checked' : '' }}>
                                            <label class="form-check-label" for="keahlian_braille">Memiliki Keahlian Braille</label>
                                        </div>
                                    </div>

                                    <div class="col-md-6 mt-2">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input"
                                                   type="checkbox"
                                                   id="keahlian_isyarat"
                                                   name="keahlian_isyarat"
                                                   value="1"
                                                   {{ old('keahlian_isyarat', $detailData->keahlian_isyarat ?? 0) ? 'checked' : '' }}>
                                            <label class="form-check-label" for="keahlian_isyarat">Memiliki Keahlian Bahasa Isyarat</label>
                                        </div>
                                    </div>
                                </div>
                            @else
                                {{-- ===================================================================== --}}
                                {{-- TAMPILAN RINGKAS UNTUK PENGGUNA NON-GURU (ADMIN / SISWA)              --}}
                                {{-- ===================================================================== --}}
                                <h6 class="text-uppercase text-sm font-weight-bold text-primary mb-3">
                                    <i class="fas fa-user me-1"></i> Informasi Akun Dasar
                                </h6>

                                <div class="mb-3">
                                    <label class="form-label">Nama Lengkap</label>
                                    <input type="text" name="name" class="form-control"
                                           value="{{ old('name', $user->name) }}" required>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Email</label>
                                    <input type="email" name="email" class="form-control"
                                           value="{{ old('email', $user->email) }}" required>
                                </div>
                            @endif

                            {{-- Action --}}
                            <hr class="horizontal dark my-4">
                            <div class="d-flex justify-content-end gap-2">
                                <button type="submit" class="btn bg-gradient-primary px-4">
                                    <i class="fas fa-save me-1"></i> Simpan Perubahan
                                </button>
                            </div>

                        </form>
                    </div>
                </div>

            </div>
        </div>

        <x-app.footer />
    </div>
</main>

@push('scripts')
<script>
    function togglePassword(inputId, el) {
        const input = document.getElementById(inputId);
        const icon = el.querySelector('i');

        if (input.type === 'password') {
            input.type = 'text';
            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');
        } else {
            input.type = 'password';
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
        }
    }
</script>
@endpush
@endsection