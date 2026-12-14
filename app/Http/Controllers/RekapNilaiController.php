<?php

namespace App\Http\Controllers;

use App\Exports\RekapNilaiExport;
use App\Models\Siswa;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\BobotNilai;
use App\Models\NilaiAkhir;
use App\Models\Season;
use App\Models\Pembelajaran;
use App\Models\Guru;
use App\Helpers\NilaiCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Carbon\Carbon;

class RekapNilaiController extends Controller
{
    // === METHOD HELPER: KAMUS ALIAS AGAMA ===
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
     * HELPER BERSAMA: Bangun Data Rekap Berdasarkan Filter & RBAC
     */
    private function buildRekapContext(Request $request): array
    {
        // 1. SETTING DEFAULT & DETEKSI TAHUN AJARAN AKTIF
        $bulanSekarang = date('n');
        $tahunSekarang = date('Y');

        $activeSeason = Season::where('is_active', 1)->first();
        if ($activeSeason) {
            $semDefault = ((int) $activeSeason->semester === 2) ? 'Genap' : 'Ganjil';
        } else {
            $semDefault = ($bulanSekarang >= 7) ? 'Ganjil' : 'Genap';
        }

        $taAktif      = $this->resolveTahunAjaranAktif();
        $id_kelas     = $request->id_kelas;
        $id_mapel     = $request->id_mapel;
        $semesterRaw  = $request->semester ?? $semDefault;
        $tahun_ajaran = trim($request->tahun_ajaran ?? $taAktif);
        $semesterInt  = (strtoupper($semesterRaw) == 'GENAP' || $semesterRaw == '2') ? 2 : 1;
        $isTahunAktif = ($tahun_ajaran === $taAktif);

        // 2. IDENTIFIKASI ROLE & GURU FILTER (RBAC)
        $user = Auth::user();
        $isGuru = !$user->hasAnyRole(['developer', 'admin_erapor', 'guru_erapor']);

        if ($isGuru) {
            $id_guru_filter = $user->id_guru;
        } else {
            $id_guru_filter = $request->id_guru;
        }

        $guruList = Guru::orderBy('nama_guru')->get();

        // 3. CEK SEASON
        $seasonStatus  = $this->checkSeason($tahun_ajaran, $semesterInt);
        $seasonOpen    = $seasonStatus['is_open'];
        $seasonMessage = $seasonStatus['message'];

        $seasonDetail = Season::where('tahun_ajaran', $tahun_ajaran)
            ->where('semester', $semesterInt)
            ->first();

        // 4. LOGIKA DROPDOWN BERDASARKAN ROLE
        $kelas = Kelas::orderBy('nama_kelas', 'asc')->get();
        $mapelList = collect();

        if ($isGuru) {
            $mapelList = Pembelajaran::where('id_guru', $id_guru_filter)
                ->whereHas('mapel', function ($q) { $q->where('is_active', 1); })
                ->with(['mapel' => function ($q) { $q->where('is_active', 1); }])
                ->get()
                ->map(fn($p) => $p->mapel)
                ->filter()
                ->unique('id_mapel')
                ->sortBy([['kategori', 'asc'], ['urutan', 'asc']])
                ->values();
        } else {
            if ($id_kelas) {
                $queryMapel = Pembelajaran::where('id_kelas', $id_kelas);

                if ($id_guru_filter) {
                    $queryMapel->where('id_guru', $id_guru_filter);
                }

                $mapelCollection = $queryMapel->whereHas('mapel', function ($q) { $q->where('is_active', 1); })
                    ->with(['mapel' => function ($q) { $q->where('is_active', 1); }])
                    ->get()
                    ->map(fn($p) => $p->mapel)
                    ->filter();

                if (!$isTahunAktif) {
                    $histMapelIds = DB::table('nilai_akhir')
                        ->where('id_kelas', $id_kelas)
                        ->where('tahun_ajaran', $tahun_ajaran)
                        ->pluck('id_mapel')
                        ->merge(
                            DB::table('sumatif')
                                ->where('id_kelas', $id_kelas)
                                ->where('tahun_ajaran', $tahun_ajaran)
                                ->pluck('id_mapel')
                        )
                        ->unique()
                        ->values();

                    $missingIds = $histMapelIds->diff($mapelCollection->pluck('id_mapel'));
                    if ($missingIds->isNotEmpty()) {
                        $extraMapels = MataPelajaran::whereIn('id_mapel', $missingIds)->get();
                        $mapelCollection = $mapelCollection->merge($extraMapels);
                    }
                }

                $mapelList = $mapelCollection
                    ->unique('id_mapel')
                    ->sortBy([['kategori', 'asc'], ['urutan', 'asc']])
                    ->values();
            }
        }

        // 5. PROSES DATA SISWA & KALKULASI NILAI
        $dataSiswa = [];
        $bobotInfo = null;
        $isLocked = false;
        $canSave  = false;
        $hasUpdate = false;
        $isAuthorizedFinalize = !$isGuru;
        $totalSiswaMemenuhiTarget = 0;
        $batasMinimalSumatif = 3;

        if ($id_kelas && $id_mapel) {
            if ($isGuru) {
                $hasMapelAccess = Pembelajaran::where('id_guru', $id_guru_filter)
                    ->where('id_mapel', $id_mapel)
                    ->exists();

                if (!$hasMapelAccess) {
                    abort(403, 'Anda tidak memiliki akses ke mata pelajaran tersebut.');
                }

                $isAuthorizedFinalize = Pembelajaran::where('id_guru', $id_guru_filter)
                    ->where('id_kelas', $id_kelas)
                    ->where('id_mapel', $id_mapel)
                    ->exists();
            }

            $bobot = BobotNilai::where('tahun_ajaran', $tahun_ajaran)
                ->where('semester', strtoupper($semesterRaw))
                ->first();

            $bobotInfo = $bobot;
            $batasMinimalSumatif = $bobotInfo ? (int) $bobotInfo->jumlah_sumatif : 3;

            $mapelActive = DB::table('mata_pelajaran')->where('id_mapel', $id_mapel)->first();
            $syaratAgama = $mapelActive ? $mapelActive->agama_khusus : null;
            if (empty($syaratAgama) && $mapelActive) {
                $agamas = ['Islam', 'Kristen', 'Katholik', 'Katolik', 'Hindu', 'Buddha', 'Budha', 'Khonghucu', 'Konghucu'];
                foreach ($agamas as $rel) {
                    if (stripos($mapelActive->nama_mapel, $rel) !== false) {
                        $syaratAgama = $rel;
                        break;
                    }
                }
            }
            $agamaList = !empty($syaratAgama) ? $this->getAgamaAliases($syaratAgama) : [];

            $isLocked = DB::table('nilai_akhir')
                ->where('id_kelas', $id_kelas)
                ->where('id_mapel', $id_mapel)
                ->where('semester', $semesterInt)
                ->where('tahun_ajaran', $tahun_ajaran)
                ->where('status_data', '!=', 'draft')
                ->exists();

            // =========================================================================
            // RESOLUSI DAFTAR SISWA BERDASARKAN TAHUN AJARAN (AKTIF VS RIWAYAT LAMPAU)
            // =========================================================================
            if ($isTahunAktif) {
                $siswaQuery = DB::table('siswa')
                    ->leftJoin('detail_siswa', 'siswa.id_siswa', '=', 'detail_siswa.id_siswa')
                    ->where('siswa.id_kelas', $id_kelas)
                    ->where('siswa.status', 'aktif')
                    ->select('siswa.id_siswa', 'siswa.nama_siswa', 'siswa.nisn', 'detail_siswa.agama');

                if (!empty($agamaList)) {
                    $siswaQuery->whereIn(DB::raw('LOWER(TRIM(detail_siswa.agama))'), $agamaList);
                }

                $siswa = $siswaQuery
                    ->orderBy('siswa.nama_siswa', 'asc')
                    ->get();
            } else {
                $riwayatIds = DB::table('riwayat_kenaikan_kelas')
                    ->where('id_kelas_lama', $id_kelas)
                    ->where('tahun_ajaran_lama', $tahun_ajaran)
                    ->pluck('id_siswa');

                $snapshotRapor = DB::table('nilai_akhir_rapor')
                    ->where('id_kelas', $id_kelas)
                    ->where('tahun_ajaran', $tahun_ajaran)
                    ->where('semester', $semesterInt)
                    ->select('id_siswa', 'nama_siswa_snapshot', 'nisn_snapshot')
                    ->get()
                    ->keyBy('id_siswa');

                $nilaiAkhirIds = DB::table('nilai_akhir')
                    ->where('id_kelas', $id_kelas)
                    ->where('tahun_ajaran', $tahun_ajaran)
                    ->where('semester', $semesterInt)
                    ->pluck('id_siswa');

                $sumatifIds = DB::table('sumatif')
                    ->where('id_kelas', $id_kelas)
                    ->where('tahun_ajaran', $tahun_ajaran)
                    ->where('semester', $semesterInt)
                    ->pluck('id_siswa');

                $projectIds = DB::table('project')
                    ->where('id_kelas', $id_kelas)
                    ->where('tahun_ajaran', $tahun_ajaran)
                    ->where('semester', $semesterInt)
                    ->pluck('id_siswa');

                $allSiswaIds = collect()
                    ->merge($riwayatIds)
                    ->merge($snapshotRapor->keys())
                    ->merge($nilaiAkhirIds)
                    ->merge($sumatifIds)
                    ->merge($projectIds)
                    ->unique()
                    ->values();

                $masterSiswaMap = collect();
                if ($allSiswaIds->isNotEmpty()) {
                    $masterSiswaMap = DB::table('siswa')
                        ->leftJoin('detail_siswa', 'siswa.id_siswa', '=', 'detail_siswa.id_siswa')
                        ->whereIn('siswa.id_siswa', $allSiswaIds)
                        ->select('siswa.id_siswa', 'siswa.nama_siswa', 'siswa.nisn', 'detail_siswa.agama')
                        ->get()
                        ->keyBy('id_siswa');
                }

                $siswa = $allSiswaIds->map(function ($id_siswa) use ($masterSiswaMap, $snapshotRapor) {
                    $master = $masterSiswaMap->get($id_siswa);
                    $snap   = $snapshotRapor->get($id_siswa);

                    if (!$master && !$snap) {
                        return null;
                    }

                    return (object) [
                        'id_siswa'   => $id_siswa,
                        'nama_siswa' => $snap->nama_siswa_snapshot ?? $master->nama_siswa ?? 'Data Siswa Terhapus',
                        'nisn'       => $snap->nisn_snapshot ?? $master->nisn ?? '-',
                        'agama'      => $master->agama ?? null,
                    ];
                })
                ->filter()
                ->filter(function ($s) use ($agamaList) {
                    if (empty($agamaList)) {
                        return true;
                    }
                    return in_array(strtolower(trim((string) $s->agama)), $agamaList, true);
                })
                ->sortBy('nama_siswa', SORT_NATURAL | SORT_FLAG_CASE)
                ->values();
            }
            // =========================================================================

            foreach ($siswa as $s) {
                $sumatifCollection = DB::table('sumatif')->where([
                    'id_siswa'     => $s->id_siswa,
                    'id_kelas'     => $id_kelas,
                    'id_mapel'     => $id_mapel,
                    'semester'     => $semesterInt,
                    'tahun_ajaran' => $tahun_ajaran,
                ])->get();

                $projectRow = DB::table('project')->where([
                    'id_siswa'     => $s->id_siswa,
                    'id_kelas'     => $id_kelas,
                    'id_mapel'     => $id_mapel,
                    'semester'     => $semesterInt,
                    'tahun_ajaran' => $tahun_ajaran,
                ])->first();
                $nilaiP = $projectRow ? $projectRow->nilai : 0;

                $hasil = NilaiCalculator::process($sumatifCollection, $nilaiP, $bobot);

                $saved = DB::table('nilai_akhir')->where([
                    'id_siswa'     => $s->id_siswa,
                    'id_kelas'     => $id_kelas,
                    'id_mapel'     => $id_mapel,
                    'semester'     => $semesterInt,
                    'tahun_ajaran' => $tahun_ajaran,
                ])->first();

                $deskripsiRumus = $this->generateDeskripsi($s->id_siswa, $id_kelas, $id_mapel, $semesterInt, $tahun_ajaran);

                $nilaiFinal = ($isLocked && $saved) ? $saved->nilai_akhir : $hasil['nilai_akhir'];
                $deskripsi  = ($isLocked && $saved) ? $saved->capaian_akhir : $deskripsiRumus;

                // Deteksi apakah ada pembaharuan nilai/TP setelah guru terakhir kali menyimpan finalisasi
                $isUpdated = false;
                if (!$isLocked && $saved) {
                    $lastSumatifAt = $sumatifCollection->max('updated_at');
                    $lastProjectAt = $projectRow->updated_at ?? null;
                    $lastRawAt     = max($lastSumatifAt, $lastProjectAt);

                    $timestampNewer = ($lastRawAt && $saved->updated_at && strtotime($lastRawAt) > strtotime($saved->updated_at));
                    $valueChanged   = ((float) $saved->nilai_akhir !== (float) $hasil['nilai_akhir'])
                                   || (trim((string) $saved->capaian_akhir) !== trim((string) $deskripsiRumus));

                    if ($timestampNewer || $valueChanged) {
                        $isUpdated = true;
                        $hasUpdate = true;
                    }
                }

                $jumlahSumatifSiswa = $sumatifCollection->filter(function ($item) {
                    return !is_null($item->nilai);
                })->count();

                if ($jumlahSumatifSiswa >= $batasMinimalSumatif) {
                    $totalSiswaMemenuhiTarget++;
                }

                $dataSiswa[] = (object)[
                    'id_siswa'    => $s->id_siswa,
                    'nama_siswa'  => $s->nama_siswa,
                    'nisn'        => $s->nisn,
                    'agama'       => $s->agama,
                    's1'          => $hasil['s_vals']['nilai_s1'] ?? '-',
                    's2'          => $hasil['s_vals']['nilai_s2'] ?? '-',
                    's3'          => $hasil['s_vals']['nilai_s3'] ?? '-',
                    's4'          => $hasil['s_vals']['nilai_s4'] ?? '-',
                    's5'          => $hasil['s_vals']['nilai_s5'] ?? '-',
                    'rata_s'      => $hasil['rata_sumatif'],
                    'bobot_s_v'   => $hasil['bobot_sumatif'],
                    'nilai_p'     => $hasil['nilai_project'],
                    'bobot_p_v'   => $hasil['bobot_project'],
                    'nilai_akhir' => $nilaiFinal,
                    'deskripsi'   => $deskripsi,
                    'is_saved'    => $saved ? true : false,
                    'is_updated'  => $isUpdated,
                    'na_rumus'    => $hasil['nilai_akhir'],
                ];
            }

            if ($isAuthorizedFinalize && !$isLocked && count($dataSiswa) > 0 && $totalSiswaMemenuhiTarget === count($dataSiswa)) {
                $canSave = true;
            }
        }

        $tahunAjaranList = [];
        for ($t = $tahunSekarang - 3; $t <= $tahunSekarang + 1; $t++) {
            $tahunAjaranList[] = $t . '/' . ($t + 1);
        }
        if (!in_array($taAktif, $tahunAjaranList, true)) {
            $tahunAjaranList[] = $taAktif;
            sort($tahunAjaranList);
        }
        $semesterList = ['Ganjil', 'Genap'];

        return compact(
            'kelas', 'mapelList', 'dataSiswa', 'bobotInfo',
            'id_kelas', 'id_mapel', 'semesterRaw', 'semesterInt', 'tahun_ajaran',
            'semesterList', 'tahunAjaranList', 'seasonOpen', 'seasonMessage', 'seasonDetail',
            'isLocked', 'canSave', 'hasUpdate', 'isAuthorizedFinalize', 'totalSiswaMemenuhiTarget', 'batasMinimalSumatif',
            'isGuru', 'id_guru_filter', 'guruList'
        );
    }

    /**
     * HALAMAN UTAMA: Tampilkan Tabel Rekap
     */
    public function index(Request $request)
    {
        $context = $this->buildRekapContext($request);

        return view('nilai.rekap_nilai.index', $context);
    }

    /**
     * AKSI: EXPORT EXCEL SESUAI FILTER AKTIF
     */
    public function exportExcel(Request $request)
    {
        $context = $this->buildRekapContext($request);

        if (empty($context['id_kelas']) || empty($context['id_mapel']) || empty($context['dataSiswa'])) {
            return redirect()->route('nilai.rekap.index', $request->only([
                'id_kelas', 'id_mapel', 'semester', 'tahun_ajaran', 'id_guru',
            ]))->with('error', 'Silakan pilih Kelas dan Mata Pelajaran yang memiliki data siswa terlebih dahulu sebelum export Excel.');
        }

        $kelasObj = Kelas::find($context['id_kelas']);
        $mapelObj = MataPelajaran::find($context['id_mapel']);

        $pembelajaran = DB::table('pembelajaran')
            ->leftJoin('guru', 'pembelajaran.id_guru', '=', 'guru.id_guru')
            ->where('pembelajaran.id_kelas', $context['id_kelas'])
            ->where('pembelajaran.id_mapel', $context['id_mapel'])
            ->first();

        $namaKelas = $kelasObj->nama_kelas ?? 'Kelas';
        $namaMapel = $mapelObj->nama_mapel ?? 'Mapel';
        $namaGuru  = $pembelajaran->nama_guru ?? Auth::user()->name ?? '-';

        $meta = [
            'nama_kelas'   => $namaKelas,
            'nama_mapel'   => $namaMapel,
            'nama_guru'    => $namaGuru,
            'semester'     => $context['semesterRaw'],
            'tahun_ajaran' => $context['tahun_ajaran'],
        ];

        $safeKelas = Str::slug($namaKelas, '_');
        $safeMapel = Str::slug($namaMapel, '_');
        $safeTa    = str_replace('/', '-', $context['tahun_ajaran']);
        $filename  = "Rekap_Nilai_{$safeKelas}_{$safeMapel}_Smt_{$context['semesterRaw']}_{$safeTa}.xlsx";

        return Excel::download(new RekapNilaiExport($context['dataSiswa'], $meta), $filename);
    }

    /**
     * AKSI: SIMPAN FINALISASI (SNAPSHOT)
     */
    public function store(Request $request)
    {
        $request->validate([
            'id_kelas'     => 'required',
            'id_mapel'     => 'required',
            'semester'     => 'required',
            'tahun_ajaran' => 'required',
        ]);

        $id_kelas     = $request->id_kelas;
        $id_mapel     = $request->id_mapel;
        $semesterRaw  = $request->semester;
        $semesterInt  = (strtoupper($semesterRaw) == 'GENAP' || $semesterRaw == '2') ? 2 : 1;
        $tahun_ajaran = trim($request->tahun_ajaran);

        // Gatekeeper Kepemilikan Mapel & Kelas untuk Guru
        $user = Auth::user();
        $isGuru = !$user->hasAnyRole(['developer', 'admin_erapor', 'guru_erapor']);
        if ($isGuru) {
            $isAuthorized = Pembelajaran::where('id_guru', $user->id_guru)
                ->where('id_kelas', $id_kelas)
                ->where('id_mapel', $id_mapel)
                ->exists();

            if (!$isAuthorized) {
                return redirect()->back()->with('error', 'Gagal Simpan: Anda hanya dapat memfinalisasi nilai pada kelas dan mata pelajaran yang Anda ampu.');
            }
        }

        // Gatekeeper Season
        $seasonCheck = $this->checkSeason($tahun_ajaran, $semesterInt);
        if (!$seasonCheck['is_open']) {
            return redirect()->back()->with('error', 'Gagal Simpan: ' . $seasonCheck['message']);
        }

        // Gatekeeper Status
        $isLocked = DB::table('nilai_akhir')
            ->where('id_kelas', $id_kelas)
            ->where('id_mapel', $id_mapel)
            ->where('semester', $semesterInt)
            ->where('tahun_ajaran', $tahun_ajaran)
            ->where('status_data', '!=', 'draft')
            ->exists();

        if ($isLocked) {
            return redirect()->back()->with('error', 'Gagal Simpan: Data nilai sudah dikunci (Status Final/Cetak). Silakan hubungi Wali Kelas/Admin jika ingin melakukan perubahan data.');
        }

        // Data Snapshot Identitas
        $kelas = Kelas::find($id_kelas);
        $namaKelasSnapshot = $kelas->nama_kelas;
        $tingkatSnapshot   = (int) preg_replace('/[^0-9]/', '', $kelas->tingkat ?? '10');
        $faseSnapshot      = ($tingkatSnapshot >= 11) ? 'F' : 'E';

        $mapel = MataPelajaran::find($id_mapel);
        $namaMapelSnapshot = $mapel->nama_mapel;
        $kodeMapelSnapshot = $mapel->nama_singkat ?? '-';

        $kategoriLabel = 'Mata Pelajaran Umum';
        if (is_numeric($mapel->kategori)) {
            $mapKategori = [1 => 'Mata Pelajaran Umum', 2 => 'Mata Pelajaran Kejuruan', 3 => 'Mata Pelajaran Pilihan', 4 => 'Muatan Lokal'];
            $kategoriLabel = $mapKategori[$mapel->kategori] ?? 'Mata Pelajaran Umum';
        }

        $pembelajaran = DB::table('pembelajaran')
            ->leftJoin('guru', 'pembelajaran.id_guru', '=', 'guru.id_guru')
            ->where('id_kelas', $id_kelas)->where('id_mapel', $id_mapel)->first();
        $namaGuruSnapshot = $pembelajaran->nama_guru ?? Auth::user()->name ?? 'Guru Mapel';

        $bobot = BobotNilai::where('tahun_ajaran', $tahun_ajaran)
            ->where('semester', strtoupper($semesterRaw))
            ->first();

        if (!$bobot) return back()->with('error', "Gagal: Bobot Nilai belum disetting Admin.");

        // Pastikan hanya memproses siswa aktif di kelas tersebut pada tahun ajaran berjalan
        $taAktif = $this->resolveTahunAjaranAktif();
        $validActiveSiswaIds = ($tahun_ajaran === $taAktif)
            ? DB::table('siswa')
                ->where('id_kelas', $id_kelas)
                ->where('status', 'aktif')
                ->pluck('id_siswa')
                ->flip()
                ->all()
            : null;

        DB::beginTransaction();
        try {
            $dataInput = $request->input('data', []);

            foreach ($dataInput as $id_siswa => $val) {
                if ($validActiveSiswaIds !== null && !isset($validActiveSiswaIds[$id_siswa])) {
                    continue;
                }

                $sumatifCollection = DB::table('sumatif')->where([
                    'id_siswa'     => $id_siswa,
                    'id_kelas'     => $id_kelas,
                    'id_mapel'     => $id_mapel,
                    'semester'     => $semesterInt,
                    'tahun_ajaran' => $tahun_ajaran
                ])->get();

                $projectRow = DB::table('project')->where([
                    'id_siswa'     => $id_siswa,
                    'id_kelas'     => $id_kelas,
                    'id_mapel'     => $id_mapel,
                    'semester'     => $semesterInt,
                    'tahun_ajaran' => $tahun_ajaran
                ])->first();
                $nilaiP = $projectRow ? $projectRow->nilai : 0;

                $hasil = NilaiCalculator::process($sumatifCollection, $nilaiP, $bobot);

                // Selalu gunakan hasil kalkulasi rumus terbaru saat menyimpan finalisasi
                $nilaiFinal = $hasil['nilai_akhir'];
                $deskripsiFix = $this->generateDeskripsi($id_siswa, $id_kelas, $id_mapel, $semesterInt, $tahun_ajaran);

                DB::table('nilai_akhir')->updateOrInsert(
                    [
                        'id_siswa'     => $id_siswa,
                        'id_kelas'     => $id_kelas,
                        'id_mapel'     => $id_mapel,
                        'semester'     => $semesterInt,
                        'tahun_ajaran' => $tahun_ajaran
                    ],
                    array_merge($hasil['s_vals'], [
                        'rata_sumatif'  => $hasil['rata_sumatif'],
                        'bobot_sumatif' => $hasil['bobot_sumatif'],
                        'nilai_project' => $hasil['nilai_project'],
                        'rata_project'  => $hasil['rata_project'],
                        'bobot_project' => $hasil['bobot_project'],
                        'nilai_akhir'   => $nilaiFinal,
                        'capaian_akhir' => $deskripsiFix,
                        'nama_mapel_snapshot'     => $namaMapelSnapshot,
                        'kode_mapel_snapshot'     => $kodeMapelSnapshot,
                        'kategori_mapel_snapshot' => $kategoriLabel,
                        'nama_guru_snapshot'      => $namaGuruSnapshot,
                        'nama_kelas_snapshot'     => $namaKelasSnapshot,
                        'tingkat'                 => $tingkatSnapshot,
                        'fase'                    => $faseSnapshot,
                        'status_data' => 'draft',
                        'updated_at'  => now(),
                        'created_at'  => DB::raw('IFNULL(created_at, NOW())')
                    ])
                );
            }

            DB::commit();
            return redirect()->back()->with('success', 'Data Nilai Akhir berhasil difinalisasi dan disimpan.');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
        }
    }

    private function checkSeason($tahun_ajaran, $semesterInt)
    {
        $today = Carbon::today();
        $season = Season::where('tahun_ajaran', $tahun_ajaran)->where('semester', $semesterInt)->first();

        if (!$season) return ['is_open' => false, 'message' => 'Jadwal Season belum diatur.'];
        if (!$season->is_open) return ['is_open' => false, 'message' => 'Akses ditutup admin.'];
        if ($today->lt($season->start_date)) return ['is_open' => false, 'message' => 'Masa input belum mulai.'];
        if ($today->gt($season->end_date)) return ['is_open' => false, 'message' => 'Masa input berakhir.'];

        return ['is_open' => true, 'message' => 'Aman'];
    }

    private function generateDeskripsi($id_siswa, $id_kelas, $id_mapel, $semester, $tahun_ajaran)
    {
        $sumatif = DB::table('sumatif')
            ->where(['id_siswa' => $id_siswa, 'id_kelas' => $id_kelas, 'id_mapel' => $id_mapel, 'semester' => $semester, 'tahun_ajaran' => $tahun_ajaran])
            ->whereNotNull('nilai')
            ->get()->map(function($item) { return ['nilai' => (float) $item->nilai, 'tp' => $item->tujuan_pembelajaran]; });

        $project = DB::table('project')
            ->where(['id_siswa' => $id_siswa, 'id_kelas' => $id_kelas, 'id_mapel' => $id_mapel, 'semester' => $semester, 'tahun_ajaran' => $tahun_ajaran])
            ->get()->map(function($item) { return ['nilai' => (float) $item->nilai, 'tp' => $item->tujuan_pembelajaran]; });

        $semuaNilai = $sumatif->merge($project)->filter(function($item) { return !empty(trim((string)$item['tp'])); });

        if ($semuaNilai->isEmpty()) return "-";

        $terendah = $semuaNilai->sortBy('nilai')->first();
        $tertinggi = $semuaNilai->sortByDesc('nilai')->first();

        if ($tertinggi['nilai'] <= 0) return "-";

        if ($semuaNilai->count() === 1 || $terendah['nilai'] === $tertinggi['nilai']) {
            $narasi = ($terendah['nilai'] > 84) ? "Menunjukkan penguasaan yang baik dalam hal" : "Perlu penguatan dalam hal";
            return $narasi . " " . $terendah['tp'] . ".";
        }

        $kunciRendah = ($terendah['nilai'] < 81) ? "Perlu peningkatan dalam hal" : "Perlu penguatan dalam hal";
        $kunciTinggi = ($tertinggi['nilai'] > 89) ? "Mahir dalam hal" : "Baik dalam hal";

        return "{$kunciRendah} " . trim($terendah['tp']) . ", namun menunjukkan capaian {$kunciTinggi} " . trim($tertinggi['tp']) . ".";
    }
}