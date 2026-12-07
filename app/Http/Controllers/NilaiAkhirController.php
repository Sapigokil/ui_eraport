<?php
// File: app/Http/Controllers/NilaiAkhirController.php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Siswa;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\NilaiAkhir;
use App\Models\NilaiAkhirRapor;
use App\Models\Pembelajaran;
use App\Models\Sumatif; 
use App\Models\Project; 
use App\Models\BobotNilai;
use App\Models\Season;
use App\Http\Controllers\RaporController;
use App\Services\NilaiAkhirService;
use App\Services\CapaianAkhirService;

class NilaiAkhirController extends Controller
{
    private function mapSemesterToInt(string $semester): ?int
    {
        $map = [
            'GANJIL' => 1,
            'GENAP' => 2,
        ];
        return $map[strtoupper(trim($semester))] ?? null;
    }

    /**
     * Deteksi Tahun Ajaran Aktif berdasarkan database (Season / Eksekusi Kenaikan) dengan fallback kalender
     */
    private function resolveTahunAjaranAktif(): string
    {
        $activeSeasonTa = Season::where('is_active', 1)
            ->orderBy('tahun_ajaran', 'desc')
            ->value('tahun_ajaran');

        if (!empty($activeSeasonTa)) {
            return trim($activeSeasonTa);
        }

        $openSeasonTa = Season::where('is_open', 1)
            ->orderBy('tahun_ajaran', 'desc')
            ->value('tahun_ajaran');

        if (!empty($openSeasonTa)) {
            return trim($openSeasonTa);
        }

        $lastExecutedTa = DB::table('riwayat_kenaikan_kelas')
            ->where('status_eksekusi', 'final')
            ->whereNotNull('tahun_ajaran_baru')
            ->where('tahun_ajaran_baru', '!=', '')
            ->where('tahun_ajaran_baru', '!=', 'LULUS')
            ->orderBy('tahun_ajaran_baru', 'desc')
            ->value('tahun_ajaran_baru');

        if (!empty($lastExecutedTa)) {
            return trim($lastExecutedTa);
        }

        $tahunSekarang = date('Y');
        $bulanSekarang = date('n');

        return ($bulanSekarang < 7)
            ? ($tahunSekarang - 1) . '/' . $tahunSekarang
            : $tahunSekarang . '/' . ($tahunSekarang + 1);
    }

    /**
     * Helper untuk menangani keberagaman nama agama di database
     */
    private function getAgamaAliases(?string $agama_khusus): array
    {
        if (!$agama_khusus) return [];

        $agama = trim(strtolower($agama_khusus));

        $aliases = [
            'katholik' => ['katholik', 'katolik'],
            'katolik'  => ['katholik', 'katolik'],
            'kristen'  => ['kristen', 'protestan', 'kristen protestan'],
            'konghucu' => ['konghucu', 'kong hucu', 'khonghucu'],
            'buddha'   => ['buddha', 'budha'],
            'budha'    => ['buddha', 'budha'],
        ];

        return $aliases[$agama] ?? [$agama];
    }

    public function generateCapaianAkhir($siswa, $semuaNilai): ?string
    {
        if ($semuaNilai->count() === 0) {
            return "Data nilai intrakurikuler dan project belum tersedia.";
        }

        // ===============================
        // 🔥 BATASI MAKSIMAL 2 TP SAJA
        // ===============================
        if ($semuaNilai->count() > 2) {
            $terendahTmp  = $semuaNilai->sortBy('nilai')->first();
            $tertinggiTmp = $semuaNilai->sortByDesc('nilai')->first();

            // Kalau TP terendah & tertinggi sama (edge case)
            if ($terendahTmp['tp'] === $tertinggiTmp['tp']) {
                $semuaNilai = collect([$terendahTmp]);
            } else {
                $semuaNilai = collect([$terendahTmp, $tertinggiTmp]);
            }
        }

        $nilaiValid = $semuaNilai
            ->filter(fn ($n) => !empty(trim((string) $n['tp'])));

        if ($nilaiValid->isEmpty()) {
            return null;
        }

        // === BARU LANJUT KE LOGIKA LAMA ===
        $terendah  = $nilaiValid->sortBy('nilai')->first();
        $tertinggi = $nilaiValid->sortByDesc('nilai')->first();

        // Kasus 1: Nilai Tunggal atau Sama Semua
        if ($nilaiValid->count() === 1 || $terendah['nilai'] === $tertinggi['nilai']) {
            $nilaiKomparasi = $terendah['nilai']; 
            
            if ($nilaiKomparasi > 84) {
                $narasi = "Menunjukkan penguasaan yang baik dalam hal";
            } else {
                $narasi = "Perlu penguatan dalam hal";
            }
            
            $allTujuan = $nilaiValid
            ->pluck('tp')
            ->filter(fn ($tp) => !empty(trim((string) $tp)))
            ->unique()
            ->implode(', ');
            
            if ($allTujuan === '') {
                return null;
            }

            return $narasi . " " . $allTujuan . ".";
        } 
        
        // Kasus 2: Nilai Bervariasi
        $nilaiRendah = $terendah['nilai'];
        $tpRendah = trim((string) ($terendah['tp'] ?? ''));

        if ($nilaiRendah < 81) {
            $kunciRendah = "Perlu peningkatan dalam hal";
        } else {
            $kunciRendah = "Perlu penguatan dalam hal";
        }
        
        $nilaiTinggi = $tertinggi['nilai'];
        $tpTinggi = trim((string) ($tertinggi['tp'] ?? ''));

        if ($nilaiTinggi > 89) {
            $kunciTinggi = "Mahir dalam hal";
        } else {
            $kunciTinggi = "Baik dalam hal";
        }

        $narasi = "{$kunciRendah} {$tpRendah}, namun menunjukkan capaian {$kunciTinggi} {$tpTinggi}.";
        
        return $narasi;
    }

    public function index(Request $request)
    {
        // 1. SETUP DEFAULT
        $bulanSekarang = date('n');
        $taAktif       = $this->resolveTahunAjaranAktif();
        $semDefault    = ($bulanSekarang >= 7) ? 'Ganjil' : 'Genap';

        $id_kelas     = $request->id_kelas;
        $id_mapel     = $request->id_mapel;
        $semesterRaw  = $request->semester ?? $semDefault;
        $tahun_ajaran = trim($request->tahun_ajaran ?? $taAktif);
        $semesterDB   = $this->mapSemesterToInt($semesterRaw);
        $isTahunAktif = ($tahun_ajaran === $taAktif);

        // 2. DATA MASTER (DROPDOWN)
        $kelas = Kelas::orderBy('nama_kelas')->get();
        $mapel = collect();
        
        // Ambil List Mapel (Mendukung mapel aktif & mapel historis pada tahun lampau)
        if ($id_kelas) {
            $mapelCollection = Pembelajaran::with(['mapel' => function ($q) {
                $q->where('is_active', 1);
            }])
            ->where('id_kelas', $id_kelas)
            ->get()
            ->pluck('mapel')
            ->filter();

            if (!$isTahunAktif) {
                $histMapelIds = NilaiAkhir::where('id_kelas', $id_kelas)
                    ->where('tahun_ajaran', $tahun_ajaran)
                    ->when($semesterDB, fn ($q) => $q->where('semester', $semesterDB))
                    ->pluck('id_mapel')
                    ->merge(
                        Sumatif::where('id_kelas', $id_kelas)
                            ->where('tahun_ajaran', $tahun_ajaran)
                            ->when($semesterDB, fn ($q) => $q->where('semester', $semesterDB))
                            ->pluck('id_mapel')
                    )
                    ->merge(
                        Project::where('id_kelas', $id_kelas)
                            ->where('tahun_ajaran', $tahun_ajaran)
                            ->when($semesterDB, fn ($q) => $q->where('semester', $semesterDB))
                            ->pluck('id_mapel')
                    )
                    ->unique()
                    ->values();

                if ($histMapelIds->isNotEmpty()) {
                    $existingMapelIds = $mapelCollection->pluck('id_mapel')->toArray();
                    $missingMapelIds = $histMapelIds->diff($existingMapelIds);

                    if ($missingMapelIds->isNotEmpty()) {
                        $extraMapels = MataPelajaran::whereIn('id_mapel', $missingMapelIds)->get();
                        $mapelCollection = $mapelCollection->merge($extraMapels);
                    }
                }
            }

            $mapel = $mapelCollection
                ->unique('id_mapel')
                ->sortBy([
                    ['kategori', 'asc'], 
                    ['urutan', 'asc'],   
                ])
                ->values();
        }

        $siswa = collect();
        $rekap = [];
        $error = null;
        $bobotInfo = null;

        // 3. PROSES DATA UTAMA
        if ($request->filled(['id_kelas', 'id_mapel', 'tahun_ajaran', 'semester'])) {
            
            // Validasi Input
            if (is_null($semesterDB)) {
                $error = 'Nilai semester tidak valid.';
                goto render_view;
            }

            $selectedMapel = $isTahunAktif
                ? MataPelajaran::where('id_mapel', $id_mapel)->where('is_active', 1)->first()
                : MataPelajaran::where('id_mapel', $id_mapel)->first();

            if (!$selectedMapel) {
                $error = $isTahunAktif
                    ? 'Mata pelajaran sudah tidak aktif.'
                    : 'Data mata pelajaran tidak ditemukan.';
                goto render_view;
            }

            // --- A. FILTER AGAMA (MENGGUNAKAN HELPER TERPUSAT) ---
            $namaMapel   = $selectedMapel->nama_mapel;
            $syaratAgama = $selectedMapel->agama_khusus ?? null;
            $filterAgama = null;

            // Jika admin mengisi kolom agama_khusus, utamakan itu
            if (!empty($syaratAgama)) {
                $filterAgama = $this->getAgamaAliases($syaratAgama);
            } 
            // Jika tidak, kita deteksi otomatis dari nama mapelnya
            else {
                $agamas = ['Islam', 'Kristen', 'Katholik', 'Katolik', 'Hindu', 'Buddha', 'Budha', 'Khonghucu', 'Konghucu'];
                foreach ($agamas as $rel) {
                    if (stripos($namaMapel, $rel) !== false) {
                        $filterAgama = $this->getAgamaAliases($rel);
                        break;
                    }
                }
            }

            // --- B. AMBIL SISWA SESUAI TAHUN AJARAN (AKTIF VS ARSIP TAHUN LAMPAU) ---
            if ($isTahunAktif) {
                $querySiswa = Siswa::with('detail')
                    ->where('id_kelas', $id_kelas)
                    ->where('status', 'aktif');

                if ($filterAgama !== null && !empty($filterAgama)) {
                    $querySiswa->whereHas('detail', function ($q) use ($filterAgama) {
                        $q->whereIn(DB::raw('LOWER(agama)'), $filterAgama);
                    });
                }

                $siswa = $querySiswa->orderBy('nama_siswa')->get();
            } else {
                $riwayatIds = DB::table('riwayat_kenaikan_kelas')
                    ->where('id_kelas_lama', $id_kelas)
                    ->where('tahun_ajaran_lama', $tahun_ajaran)
                    ->pluck('id_siswa');

                $snapshotRaporMap = NilaiAkhirRapor::where('id_kelas', $id_kelas)
                    ->where('semester', $semesterDB)
                    ->where('tahun_ajaran', $tahun_ajaran)
                    ->get()
                    ->keyBy('id_siswa');

                $nilaiAkhirIds = NilaiAkhir::where('id_kelas', $id_kelas)
                    ->where('semester', $semesterDB)
                    ->where('tahun_ajaran', $tahun_ajaran)
                    ->pluck('id_siswa');

                $sumatifIds = Sumatif::where('id_kelas', $id_kelas)
                    ->where('semester', $semesterDB)
                    ->where('tahun_ajaran', $tahun_ajaran)
                    ->pluck('id_siswa');

                $projectIds = Project::where('id_kelas', $id_kelas)
                    ->where('semester', $semesterDB)
                    ->where('tahun_ajaran', $tahun_ajaran)
                    ->pluck('id_siswa');

                $catatanIds = DB::table('catatan')
                    ->where('id_kelas', $id_kelas)
                    ->where('semester', $semesterDB)
                    ->where('tahun_ajaran', $tahun_ajaran)
                    ->pluck('id_siswa');

                $allSiswaIds = collect()
                    ->merge($riwayatIds)
                    ->merge($snapshotRaporMap->keys())
                    ->merge($nilaiAkhirIds)
                    ->merge($sumatifIds)
                    ->merge($projectIds)
                    ->merge($catatanIds)
                    ->unique()
                    ->values();

                if ($allSiswaIds->isNotEmpty()) {
                    $querySiswa = Siswa::with('detail')
                        ->whereIn('id_siswa', $allSiswaIds);

                    if ($filterAgama !== null && !empty($filterAgama)) {
                        $querySiswa->whereHas('detail', function ($q) use ($filterAgama) {
                            $q->whereIn(DB::raw('LOWER(agama)'), $filterAgama);
                        });
                    }

                    $siswa = $querySiswa->get()->map(function ($s) use ($snapshotRaporMap) {
                        $snap = $snapshotRaporMap->get($s->id_siswa);
                        if ($snap) {
                            $s->nama_siswa = $snap->nama_siswa_snapshot ?? $s->nama_siswa;
                            $s->nisn       = $snap->nisn_snapshot ?? $s->nisn;
                            $s->nipd       = $snap->nipd_snapshot ?? $s->nipd;
                        }
                        return $s;
                    })->sortBy('nama_siswa', SORT_NATURAL | SORT_FLAG_CASE)->values();
                }
            }

            if ($siswa->isEmpty()) {
                $error = $isTahunAktif
                    ? 'Tidak ada siswa aktif ditemukan (Cek filter agama atau data siswa).'
                    : 'Tidak ada data arsip siswa ditemukan untuk kelas dan tahun ajaran tersebut.';
                goto render_view;
            }

            // --- C. AMBIL INFO BOBOT (Hanya untuk Info di View) ---
            $bobotInfo = BobotNilai::where('tahun_ajaran', $tahun_ajaran)
                ->where('semester', strtoupper($semesterRaw))
                ->first();

            // --- D. AMBIL NILAI AKHIR (DARI TABEL NILAI_AKHIR) ---
            $siswaIds = $siswa->pluck('id_siswa')->toArray();

            $nilaiAkhirData = NilaiAkhir::where('id_kelas', $id_kelas)
                ->where('id_mapel', $id_mapel)
                ->where('semester', $semesterDB)
                ->where('tahun_ajaran', $tahun_ajaran)
                ->whereIn('id_siswa', $siswaIds)
                ->get()
                ->keyBy('id_siswa');

            // --- E. MAPPING DATA KE VIEW ---
            foreach ($siswa as $s) {
                $data = $nilaiAkhirData->get($s->id_siswa);

                $formatInt = fn($val) => ($val !== null && $val !== '') ? (int) $val : '-';
                
                $rekap[$s->id_siswa] = [
                    's1' => $data->nilai_s1 ?? '-',
                    's2' => $data->nilai_s2 ?? '-',
                    's3' => $data->nilai_s3 ?? '-',
                    's4' => $data->nilai_s4 ?? '-',
                    's5' => $data->nilai_s5 ?? '-',
                    
                    'rata_sumatif'  => $data->rata_sumatif ?? '-',
                    'bobot_sumatif' => $formatInt($data->bobot_sumatif ?? '-'),
                    
                    'nilai_project' => $formatInt($data->nilai_project ?? '-'),
                    'rata_project'  => $data->rata_project ?? '-', 
                    'bobot_project' => $formatInt($data->bobot_project ?? '-'),
                    
                    'nilai_akhir'   => $formatInt($data->nilai_akhir ?? '-'),
                    'capaian_akhir' => $data->capaian_akhir ?? 'Belum dilakukan finalisasi nilai.',
                
                    'status_data'   => $data->status_data ?? 'draft',
                ];
            }
        }

        render_view:
        return view('nilai.nilaiakhir', compact(
            'kelas',
            'mapel',
            'siswa',
            'rekap',
            'error',
            'bobotInfo'
        ));
    }
}