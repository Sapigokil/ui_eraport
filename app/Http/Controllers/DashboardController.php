<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Traits\AuthorizesSbaAccess;
use App\Models\Siswa;
use App\Models\Guru;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\NilaiAkhir;
use App\Models\Pembelajaran;
use App\Models\Event;
use App\Models\Notifikasi;
use App\Models\Season;
use App\Models\PengajuanBiodata;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    use AuthorizesSbaAccess;
    
    public function index(Request $request)
    {
        // =========================================================
        // 🚪 PINTU PENYELEKSI UNTUK SISWA
        // =========================================================
        $user = Auth::user();
        
        // Cek apakah user yang login memiliki role 'siswa_erapor' atau level 'siswa_erapor'
        if ($user->hasRole('siswa_erapor') || $user->level == 'siswa_erapor') {
            
            // Ambil data siswa (Asumsi username = nisn, atau gunakan id_siswa)
            $siswa = Siswa::with('kelas')->where('nisn', $user->username)->orWhere('id_siswa', $user->id_siswa ?? null)->first();
            
            // Ambil Season Aktif
            $activeSeason = Season::where('is_active', 1)->first();
            
            // Ambil Pengumuman / Event aktif untuk target 'semua' atau 'siswa' yang belum melewati tanggal_selesai
            $pengumuman = Event::where('status', 'aktif')
                ->whereIn('target', ['semua', 'siswa'])
                ->where(function ($query) {
                    $query->where('tanggal_selesai', '>=', Carbon::today())
                          ->orWhere(function ($q) {
                              $q->whereNull('tanggal_selesai')
                                ->where('tanggal', '>=', Carbon::today());
                          });
                })
                ->orderBy('tanggal', 'asc')
                ->get();

            // Cek apakah siswa punya pengajuan biodata yang masih pending
            $pengajuanPending = PengajuanBiodata::where('id_siswa', $siswa->id_siswa ?? $user->id_siswa)
                                                ->where('status', 'pending')
                                                ->exists();

            // Arahkan langsung ke view dashboard siswa
            return view('dashboardsiswa', compact('user', 'siswa', 'activeSeason', 'pengumuman', 'pengajuanPending'));
        }
        // =========================================================
        // END OF PORTAL SISWA. KODE DI BAWAH INI KHUSUS ADMIN/GURU
        // =========================================================


        $rentangNilai = $request->rentang_nilai ?? 'lt78';

        // =====================
        // SEASON AKTIF
        // =====================
        $season = Season::where('is_active', 1)->first();

        // =====================
        // DEFAULT TAHUN AJARAN & SEMESTER (DARI SEASON)
        // =====================
        if ($season) {
            $defaultTahunAjaran = $season->tahun_ajaran;
            $defaultSemester   = $season->semester == 1 ? 'Ganjil' : 'Genap';
        } else {
            // fallback jika season belum diset
            $tahunSekarang = date('Y');
            $bulanSekarang = date('n');

            if ($bulanSekarang < 7) {
                $defaultTahunAjaran = ($tahunSekarang - 1) . '/' . $tahunSekarang;
                $defaultSemester = 'Genap';
            } else {
                $defaultTahunAjaran = $tahunSekarang . '/' . ($tahunSekarang + 1);
                $defaultSemester = 'Ganjil';
            }
        }

        // =====================
        // LIST SEMESTER (UNTUK DROPDOWN)
        // =====================
        $semesterList = ['Ganjil', 'Genap'];
                
        // =====================
        // CARD STATISTIK UTAMA (HANYA SISWA AKTIF)
        // =====================
        $totalSiswa = Siswa::where('status', 'aktif')->count();
        $totalGuru  = Guru::count();
        $totalKelas = Kelas::count();
        $totalMapel = MataPelajaran::count();

        // =====================
        // CARD STATISTIK MODUL SBA (TAMPIL JIKA TABEL UJI TERSEDIA)
        // =====================
        $isSbaActive = Schema::hasTable('ujis')
            && Schema::hasTable('uji_hasils')
            && Schema::hasTable('uji_soals');

        $sbaStats = [
            'jadwal_aktif'         => 0,
            'siswa_berlangsung'    => 0,
            'perlu_koreksi_manual' => 0,
            'gagal_pelanggaran'    => 0,
        ];

        if ($isSbaActive) {
            $this->closeExpiredSbaSessions(null, 10);
            $now = now();
            $canViewAllSba = $user->can('sba.view_all');
            $currentUserId = $user->id;

            // Base scope Uji sesuai hak akses (Admin/Proktor semua ujian, Guru hanya ujian miliknya)
            $baseUjiQuery = DB::table('ujis')
                ->when(!$canViewAllSba, fn($q) => $q->where('user_id', $currentUserId));

            // 1. Jumlah Jadwal Uji Aktif (published & masuk rentang jadwal aktif)
            $sbaStats['jadwal_aktif'] = (clone $baseUjiQuery)
                ->where('status', 'published')
                ->where(function ($q) use ($now) {
                    $q->whereNull('waktu_mulai')
                      ->orWhere('waktu_mulai', '<=', $now);
                })
                ->where(function ($q) use ($now) {
                    $q->whereNull('waktu_selesai')
                      ->orWhere('waktu_selesai', '>=', $now);
                })
                ->count();

            // Base scope UjiHasil sesuai hak akses
            $baseHasilQuery = DB::table('uji_hasils')
                ->join('ujis', 'uji_hasils.uji_id', '=', 'ujis.id')
                ->when(!$canViewAllSba, fn($q) => $q->where('ujis.user_id', $currentUserId));

            // 2. Jumlah Siswa Sedang Berlangsung Uji (sesi aktif)
            $sbaStats['siswa_berlangsung'] = (clone $baseHasilQuery)
                ->where('uji_hasils.status_pengerjaan', 'berlangsung')
                ->count();

            // 3. Jumlah Hasil Ujian yang Perlu Koreksi Manual (skor masih NULL, bukan 0)
            $sbaStats['perlu_koreksi_manual'] = (clone $baseHasilQuery)
                ->where('uji_hasils.status_pengerjaan', 'selesai')
                ->where(function ($q) {
                    $q->whereNull('uji_hasils.total_skor')
                      ->orWhereExists(function ($ansSub) {
                          $ansSub->select(DB::raw(1))
                              ->from('uji_jawabans')
                              ->whereColumn('uji_jawabans.uji_hasil_id', 'uji_hasils.id')
                              ->whereNull('uji_jawabans.skor_didapat');
                      });
                })
                ->whereExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('uji_soals')
                        ->whereColumn('uji_soals.uji_id', 'ujis.id')
                        ->whereIn('uji_soals.tipe', ['esai', 'pg', 'pg_kompleks'])
                        ->where(function ($kunciQ) {
                            $kunciQ->whereNull('uji_soals.kunci_jawaban')
                                   ->orWhere('uji_soals.kunci_jawaban', '')
                                   ->orWhere('uji_soals.kunci_jawaban', '[]')
                                   ->orWhere('uji_soals.kunci_jawaban', '[""]');
                        });
                })
                ->count();

            // 4. Jumlah Peserta Terkunci / Gagal Pelanggaran
            $sbaStats['gagal_pelanggaran'] = (clone $baseHasilQuery)
                ->where('uji_hasils.status_pengerjaan', 'gagal_pelanggaran')
                ->count();
        }

        // =====================
        // TAHUN AJARAN & SEMESTER AKTIF (DARI REQUEST / DEFAULT)
        // =====================
        $tahunAjaranAktif = $request->tahun_ajaran ?? $defaultTahunAjaran;

        $semesterRequest = $request->semester ?? $defaultSemester;

        $semesterAktif = match ($semesterRequest) {
            'Ganjil' => 1,
            'Genap'  => 2,
            default  => 1
        };

        // =====================
        // LIST JURUSAN
        // =====================
        $jurusanList = Kelas::select('jurusan')
            ->distinct()
            ->orderBy('jurusan')
            ->pluck('jurusan');

        $jurusan = $request->jurusan ?? null;

        // =====================
        // LIST TAHUN AJARAN
        // =====================
        $tahunAjaranList = collect();
        $tahunSekarang = date('Y'); 

        for ($i = -3; $i <= 3; $i++) {
            $awal = $tahunSekarang + $i;
            $tahunAjaranList->push($awal . '/' . ($awal + 1));
        }
     
        // =====================
        // PROGRESS INPUT NILAI (PER JURUSAN BERDASARKAN TINGKAT)
        // =====================

        $tingkatFilter = $request->tingkat ?? null;

        $progressLabels = [];
        $progressData   = [];
        $progressDetail = [];

        // ambil jurusan yang ADA di tingkat tsb
        $jurusanListProgress = Kelas::when($tingkatFilter, function ($q) use ($tingkatFilter) {
                $q->where('tingkat', $tingkatFilter);
            })
            ->select('jurusan')
            ->distinct()
            ->orderBy('jurusan')
            ->pluck('jurusan');

        foreach ($jurusanListProgress as $jurusanNama) {

            $progress = $this->hitungProgressByJurusan(
                $jurusanNama,
                $tingkatFilter,
                $tahunAjaranAktif,
                $semesterAktif
            );

            $progressLabels[] = $jurusanNama;
            $progressData[]   = $progress;

            $progressDetail[$jurusanNama] = [
                'progress' => $progress,
                'belum' => $this->getDetailMapelBelumInputByJurusan(
                    $jurusanNama,
                    $tingkatFilter,
                    $tahunAjaranAktif,
                    $semesterAktif
                )
            ];
        }

        // =====================
        // FILTER KELAS (STATISTIK NILAI)
        // =====================
        $kelasList = Kelas::orderBy('nama_kelas')->get();
        $queryNilai = NilaiAkhir::where('semester', $semesterAktif)
            ->where('tahun_ajaran', $tahunAjaranAktif)
            ->where('nilai_akhir', '>', 0);

        if ($request->filled('kelas')) {
            $queryNilai->where('id_kelas', $request->kelas);
        }

        // =====================
        // STATISTIK NILAI
        // =====================
        $statistikNilai = [
            (clone $queryNilai)->where('nilai_akhir', '<', 78)->count(),
            (clone $queryNilai)->whereBetween('nilai_akhir', [78, 85])->count(),
            (clone $queryNilai)->whereBetween('nilai_akhir', [86, 92])->count(),
            (clone $queryNilai)->where('nilai_akhir', '>=', 93)->count(),
        ];

        // =====================
        // DETAIL SISWA NILAI MERAH (<78) + MAPEL
        // =====================
        $detailNilaiMerahQuery = NilaiAkhir::with(['siswa', 'mapel'])
        ->where('tahun_ajaran', $tahunAjaranAktif)
        ->where('semester', $semesterAktif)
        ->where('nilai_akhir', '>', 0);

        switch ($rentangNilai) {
            case '78_85':
                $detailNilaiMerahQuery->whereBetween('nilai_akhir', [78, 85]);
                break;

            case '86_92':
                $detailNilaiMerahQuery->whereBetween('nilai_akhir', [86, 92]);
                break;

            case 'gte93':
                $detailNilaiMerahQuery->where('nilai_akhir', '>=', 93);
                break;

            default: // lt78
                $detailNilaiMerahQuery->where('nilai_akhir', '<', 78);
                break;
        }

        if ($request->filled('kelas')) {
            $detailNilaiMerahQuery->where('id_kelas', $request->kelas);
        }

        $detailNilaiMerah = $detailNilaiMerahQuery
            ->orderBy('id_siswa')
            ->orderBy('nilai_akhir')
            ->get();

        $judulDetailNilai = match ($rentangNilai) {
            '78_85' => 'Nilai 78 – 85',
            '86_92' => 'Nilai 86 – 92',
            'gte93' => 'Nilai ≥ 93',
            default => 'Nilai di Bawah 78'
        };

        // =====================
        // STATUS RAPOR
        // =====================
        $statusRapor = $this->getStatusRapor($tahunAjaranAktif, $semesterAktif);

        // =====================
        // EVENT AKTIF (KHUSUS ADMIN / GURU)
        // =====================
        $events = Event::where('status', 'aktif')
            ->whereIn('target', ['semua', 'guru'])
            ->where('tanggal_selesai', '>=', Carbon::today())
            ->orderBy('tanggal', 'asc')
            ->get();

        return view('dashboard', compact(
            'season',
            'totalSiswa',
            'totalGuru',
            'totalKelas',
            'totalMapel',
            'isSbaActive',
            'sbaStats',
            'jurusanList',
            'progressLabels',
            'progressData',
            'progressDetail',
            'kelasList',
            'statistikNilai',
            'statusRapor',
            'events',
            'detailNilaiMerah',
            'semesterAktif',
            'semesterList',  
            'tahunAjaranAktif',
            'tahunAjaranList',   
            'defaultSemester',
            'defaultTahunAjaran',
            'judulDetailNilai'
        ));
    }

    // =====================
    // HITUNG PROGRESS PER TINGKAT
    // =====================
    private function hitungProgressByJurusan(
        $jurusan,
        $tingkat,
        $tahunAjaran,
        $semester
    ) {
        $kelasIds = Kelas::where('jurusan', $jurusan)
            ->when($tingkat, fn($q) => $q->where('tingkat', $tingkat))
            ->pluck('id_kelas');

        if ($kelasIds->isEmpty()) return 0;

        $mapelList = Pembelajaran::whereIn('id_kelas', $kelasIds)
            ->select('id_mapel')
            ->distinct()
            ->get();

        $totalMapel = $mapelList->count();
        $mapelLengkap = 0;

        foreach ($mapelList as $mapel) {

            $kelasMapel = Pembelajaran::where('id_mapel', $mapel->id_mapel)
                ->whereIn('id_kelas', $kelasIds)
                ->pluck('id_kelas');

            $totalTarget = Siswa::whereIn('id_kelas', $kelasMapel)
                ->where('status', 'aktif')
                ->count();
            if ($totalTarget === 0) continue;

            $totalSudah = NilaiAkhir::whereIn('id_kelas', $kelasMapel)
                ->where('id_mapel', $mapel->id_mapel)
                ->where('tahun_ajaran', $tahunAjaran)
                ->where('semester', $semester)
                ->where('nilai_akhir', '>', 0)
                ->distinct('id_siswa')
                ->count('id_siswa');

            if ($totalSudah === $totalTarget) {
                $mapelLengkap++;
            }
        }

        return $totalMapel > 0
            ? round(($mapelLengkap / $totalMapel) * 100)
            : 0;
    }

    // =====================
    // DETAIL MAPEL BELUM INPUT NILAI
    // =====================
    private function getDetailMapelBelumInputByJurusan(
        $jurusan,
        $tingkat,
        $tahunAjaran,
        $semester
    ) {
        $kelasIds = Kelas::where('jurusan', $jurusan)
            ->when($tingkat, fn($q) => $q->where('tingkat', $tingkat))
            ->pluck('id_kelas');

        if ($kelasIds->isEmpty()) return collect();

        $mapelList = Pembelajaran::whereIn('id_kelas', $kelasIds)
            ->select('id_mapel')
            ->distinct()
            ->get();

        $mapelBelum = collect();

        foreach ($mapelList as $mapel) {

            $kelasMapel = Pembelajaran::where('id_mapel', $mapel->id_mapel)
                ->whereIn('id_kelas', $kelasIds)
                ->pluck('id_kelas');

            $totalTarget = Siswa::whereIn('id_kelas', $kelasMapel)
                ->where('status', 'aktif')
                ->count();
            if ($totalTarget === 0) continue;

            $totalSudah = NilaiAkhir::whereIn('id_kelas', $kelasMapel)
                ->where('id_mapel', $mapel->id_mapel)
                ->where('tahun_ajaran', $tahunAjaran)
                ->where('semester', $semester)
                ->where('nilai_akhir', '>', 0)
                ->distinct('id_siswa')
                ->count('id_siswa');

            if ($totalSudah < $totalTarget) {
                $mapelBelum->push(
                    MataPelajaran::where('id_mapel', $mapel->id_mapel)
                        ->value('nama_mapel')
                );
            }
        }

        return $mapelBelum;
    }

    // =====================
    // STATUS RAPOR
    // =====================
    private function getStatusRapor($tahunAjaranAktif, $semesterAktif)
    {
        return Kelas::orderBy('nama_kelas')->get()->map(
            function ($kelas) use ($tahunAjaranAktif, $semesterAktif) {

            // TOTAL MAPEL SESUAI PEMBELAJARAN KELAS
            $totalMapel = Pembelajaran::where('id_kelas', $kelas->id_kelas)
                ->distinct()
                ->count('id_mapel');

            // MAPEL YANG SUDAH ADA NILAI
            $mapelTerisi = NilaiAkhir::where('id_kelas', $kelas->id_kelas)
            ->where('tahun_ajaran', $tahunAjaranAktif)
            ->where('semester', $semesterAktif)
            ->where('nilai_akhir', '>', 0)
            ->distinct()
            ->count('id_mapel');

            // LOGIKA STATUS
            if ($mapelTerisi === 0) {
                return [
                    'kelas' => $kelas->nama_kelas,
                    'tingkat' => $kelas->tingkat,
                    'status' => 'Belum Input',
                    'warna' => 'danger'
                ];
            }

            if ($mapelTerisi < $totalMapel) {
                return [
                    'kelas' => $kelas->nama_kelas,
                    'tingkat' => $kelas->tingkat,
                    'status' => 'Belum Lengkap',
                    'warna' => 'warning'
                ];
            }

            return [
                'kelas' => $kelas->nama_kelas,
                'tingkat' => $kelas->tingkat,
                'status' => 'Siap',
                'warna' => 'success'
            ];
        });
    }
}