<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Kelas;
use App\Models\Siswa;
use App\Models\MataPelajaran;
use App\Models\Project;
use App\Models\Pembelajaran;
use App\Models\Season;
use App\Models\Guru;
use App\Exports\ProjectTemplateExport;
use App\Imports\ProjectImport;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class ProjectController extends Controller
{
    /**
     * Kamus Alias Agama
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

    private function nilaiBobotProject(int $nilai): float
    {
        return round($nilai * 0.6, 2);
    }

    private function mapSemesterToInt(string $semester): ?int
    {
        $map = [
            'GANJIL' => 1,
            'GENAP'  => 2,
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
     * Resolusi Daftar Siswa per Kelas & Periode (Tahun Aktif vs Arsip Tahun Lampau)
     */
    private function resolveSiswaForProject($id_kelas, ?int $semesterDB, string $tahun_ajaran, bool $isTahunAktif, ?MataPelajaran $selectedMapel = null)
    {
        $filterAgama = null;
        if ($selectedMapel) {
            if (!empty($selectedMapel->agama_khusus)) {
                $filterAgama = $this->getAgamaAliases($selectedMapel->agama_khusus);
            } else {
                $agamas = ['Islam', 'Kristen', 'Katholik', 'Katolik', 'Hindu', 'Buddha', 'Budha', 'Khonghucu', 'Konghucu'];
                foreach ($agamas as $rel) {
                    if (stripos($selectedMapel->nama_mapel, $rel) !== false) {
                        $filterAgama = $this->getAgamaAliases($rel);
                        break;
                    }
                }
            }
        }

        if ($isTahunAktif) {
            $siswaQuery = Siswa::with('detail')
                ->where('id_kelas', $id_kelas)
                ->where('status', 'aktif');

            if (!empty($filterAgama)) {
                $siswaQuery->whereHas('detail', function ($q) use ($filterAgama) {
                    $q->whereIn(DB::raw('LOWER(TRIM(agama))'), $filterAgama);
                });
            }

            return $siswaQuery->orderBy('nama_siswa')->get();
        }

        // Tahun ajaran lampau: tarik dari riwayat kenaikan & snapshot transaksi kelas tersebut
        $riwayatIds = DB::table('riwayat_kenaikan_kelas')
            ->where('id_kelas_lama', $id_kelas)
            ->where('tahun_ajaran_lama', $tahun_ajaran)
            ->pluck('id_siswa');

        $snapshotRaporMap = DB::table('nilai_akhir_rapor')
            ->where('id_kelas', $id_kelas)
            ->where('tahun_ajaran', $tahun_ajaran)
            ->when($semesterDB, fn ($q) => $q->where('semester', $semesterDB))
            ->orderBy('semester', 'desc')
            ->get()
            ->unique('id_siswa')
            ->keyBy('id_siswa');

        $projectIds = DB::table('project')
            ->where('id_kelas', $id_kelas)
            ->where('tahun_ajaran', $tahun_ajaran)
            ->when($semesterDB, fn ($q) => $q->where('semester', $semesterDB))
            ->pluck('id_siswa');

        $sumatifIds = DB::table('sumatif')
            ->where('id_kelas', $id_kelas)
            ->where('tahun_ajaran', $tahun_ajaran)
            ->when($semesterDB, fn ($q) => $q->where('semester', $semesterDB))
            ->pluck('id_siswa');

        $nilaiAkhirIds = DB::table('nilai_akhir')
            ->where('id_kelas', $id_kelas)
            ->where('tahun_ajaran', $tahun_ajaran)
            ->when($semesterDB, fn ($q) => $q->where('semester', $semesterDB))
            ->pluck('id_siswa');

        $catatanIds = DB::table('catatan')
            ->where('id_kelas', $id_kelas)
            ->where('tahun_ajaran', $tahun_ajaran)
            ->when($semesterDB, fn ($q) => $q->where('semester', $semesterDB))
            ->pluck('id_siswa');

        $allSiswaIds = collect()
            ->merge($riwayatIds)
            ->merge($snapshotRaporMap->keys())
            ->merge($projectIds)
            ->merge($sumatifIds)
            ->merge($nilaiAkhirIds)
            ->merge($catatanIds)
            ->unique()
            ->values();

        if ($allSiswaIds->isEmpty()) {
            return collect();
        }

        $siswaQuery = Siswa::with('detail')->whereIn('id_siswa', $allSiswaIds);

        if (!empty($filterAgama)) {
            $siswaQuery->whereHas('detail', function ($q) use ($filterAgama) {
                $q->whereIn(DB::raw('LOWER(TRIM(agama))'), $filterAgama);
            });
        }

        return $siswaQuery->get()
            ->map(function ($s) use ($snapshotRaporMap) {
                $snap = $snapshotRaporMap->get($s->id_siswa);
                if ($snap) {
                    $s->nama_siswa = $snap->nama_siswa_snapshot ?? $s->nama_siswa;
                    $s->nisn       = $snap->nisn_snapshot ?? $s->nisn;
                    $s->nipd       = $snap->nipd_snapshot ?? $s->nipd;
                }
                return $s;
            })
            ->sortBy('nama_siswa', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    public function index(Request $request)
    {
        // ==================================================
        // 1. IDENTIFIKASI ROLE & GURU FILTER (RBAC)
        // ==================================================
        $user = Auth::user();
        $isGuru = !$user->hasAnyRole(['developer', 'admin_erapor', 'guru_erapor']);

        if ($isGuru) {
            $id_guru_filter = $user->id_guru;
        } else {
            $id_guru_filter = $request->id_guru;
        }

        $guruList     = Guru::orderBy('nama_guru')->get();
        $seasonOpen   = Season::currentOpen();
        $taAktif      = $this->resolveTahunAjaranAktif();
        $tahun_ajaran = trim($request->tahun_ajaran ?? $taAktif);
        $isTahunAktif = ($tahun_ajaran === $taAktif);

        $kelas = collect();
        $mapel = collect();

        // ==================================================
        // 2. LOGIKA CASCADING DROPDOWN BERDASARKAN ROLE
        // ==================================================
        if ($isGuru) {
            // ---> ALUR GURU: MAPEL DULU BARU KELAS <---
            $mapel = Pembelajaran::where('id_guru', $id_guru_filter)
                ->whereHas('mapel', function ($q) { $q->where('is_active', 1); })
                ->with(['mapel' => function ($q) { $q->where('is_active', 1); }])
                ->get()
                ->map(fn ($p) => $p->mapel)
                ->filter()
                ->unique('id_mapel')
                ->sortBy([['kategori', 'asc'], ['urutan', 'asc']])
                ->values();

            if ($request->id_mapel) {
                $kelas = Pembelajaran::where('id_guru', $id_guru_filter)
                    ->where('id_mapel', $request->id_mapel)
                    ->with('kelas')
                    ->get()
                    ->map(fn ($p) => $p->kelas)
                    ->filter()
                    ->unique('id_kelas')
                    ->sortBy('nama_kelas')
                    ->values();
            }
        } else {
            // ---> ALUR ADMIN: KELAS DULU BARU MAPEL <---
            $kelas = Kelas::orderBy('nama_kelas')->get();

            if ($request->id_kelas) {
                $queryMapel = Pembelajaran::where('id_kelas', $request->id_kelas);

                if ($id_guru_filter) {
                    $queryMapel->where('id_guru', $id_guru_filter);
                }

                $mapelCollection = $queryMapel->whereHas('mapel', function ($q) { $q->where('is_active', 1); })
                    ->with(['mapel' => function ($q) { $q->where('is_active', 1); }])
                    ->get()
                    ->map(fn ($p) => $p->mapel)
                    ->filter();

                // Sertakan juga mapel historis jika membuka tahun ajaran lampau
                if (!$isTahunAktif) {
                    $histMapelIds = Project::where('id_kelas', $request->id_kelas)
                        ->where('tahun_ajaran', $tahun_ajaran)
                        ->pluck('id_mapel')
                        ->merge(
                            DB::table('nilai_akhir')
                                ->where('id_kelas', $request->id_kelas)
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

                $mapel = $mapelCollection
                    ->unique('id_mapel')
                    ->sortBy([['kategori', 'asc'], ['urutan', 'asc']])
                    ->values();
            }
        }

        // ==================================================
        // 3. TARIK DATA SISWA & RAPOR
        // ==================================================
        $siswa = collect();
        $rapor = collect();

        if ($request->id_kelas && $request->id_mapel && $request->semester && $request->tahun_ajaran) {
            $semesterDB = $this->mapSemesterToInt($request->semester);

            if (is_null($semesterDB)) {
                return view('nilai.project_index', compact('kelas', 'mapel', 'siswa', 'rapor', 'seasonOpen', 'isGuru', 'id_guru_filter', 'guruList'))->with('error', 'Semester tidak valid.');
            }

            $selectedMapel = MataPelajaran::find($request->id_mapel);
            $siswa = $this->resolveSiswaForProject($request->id_kelas, $semesterDB, $tahun_ajaran, $isTahunAktif, $selectedMapel);

            $rapor = Project::where([
                'id_kelas'     => $request->id_kelas,
                'id_mapel'     => $request->id_mapel,
                'semester'     => $semesterDB,
                'tahun_ajaran' => $tahun_ajaran,
            ])
            ->get()
            ->keyBy('id_siswa');
        }

        return view('nilai.project_index', compact('kelas', 'mapel', 'siswa', 'rapor', 'seasonOpen', 'isGuru', 'id_guru_filter', 'guruList'));
    }

    public function checkPrerequisite(Request $request)
    {
        $season = Season::where('is_active', 1)->first();

        if (!$season || $season->is_open == 0) {
            return response()->json([
                'status'  => 'locked_season',
                'message' => 'Input nilai <b>Project</b> dikunci. Tidak ada Season yang aktif atau sedang ditutup oleh Admin.',
                'season'  => null
            ]);
        }

        $seasonData = [
            'semester' => $season->semester == 1 ? 'Ganjil' : 'Genap',
            'tahun'    => $season->tahun_ajaran,
            'status'   => 'Terbuka',
            'start'    => date('d/m/Y', strtotime($season->start_date)),
            'end'      => date('d/m/Y', strtotime($season->end_date))
        ];

        $inputSemesterInt = $this->mapSemesterToInt($request->semester);

        if ($inputSemesterInt != $season->semester || $request->tahun_ajaran != $season->tahun_ajaran) {
            return response()->json([
                'status'  => 'locked_season',
                'message' => 'Anda sedang melihat data di luar Season aktif. Input/Import hanya diperbolehkan pada <b>Semester ' . $seasonData['semester'] . ' Tahun Ajaran ' . $seasonData['tahun'] . '</b>.',
                'season'  => $seasonData
            ]);
        }

        $today = date('Y-m-d');
        if ($today < $season->start_date || $today > $season->end_date) {
            return response()->json([
                'status'  => 'locked_season',
                'message' => 'Akses ditutup karena di luar jadwal input nilai yang telah ditentukan.',
                'season'  => $seasonData
            ]);
        }

        return response()->json([
            'status' => 'safe',
            'season' => $seasonData
        ]);
    }

    public function simpan(Request $request)
    {
        if (!Season::currentOpen()) {
            return back()->withInput()->withErrors('Aksi ditolak: Season input sudah ditutup.');
        }

        $request->validate([
            'id_kelas'            => 'required|exists:kelas,id_kelas',
            'id_mapel'            => 'required|exists:mata_pelajaran,id_mapel',
            'semester'            => 'required',
            'tahun_ajaran'        => 'required',
            'id_siswa'            => 'required|array',
            'nilai'               => 'required|array',
            'tujuan_pembelajaran' => 'nullable|array',
        ]);

        $semesterDB = $this->mapSemesterToInt($request->semester);

        if (is_null($semesterDB)) {
            return back()->withInput()->with('error', 'Gagal menyimpan: Semester tidak valid.');
        }

        foreach ($request->id_siswa as $i => $idSiswa) {
            $nilai = (int) $request->nilai[$i];
            $tp = $request->tujuan_pembelajaran[$i] ?? null;

            Project::updateOrCreate(
                [
                    'id_siswa'     => $idSiswa,
                    'id_mapel'     => $request->id_mapel,
                    'id_kelas'     => $request->id_kelas,
                    'semester'     => $semesterDB,
                    'tahun_ajaran' => $request->tahun_ajaran,
                ],
                [
                    'nilai'               => $nilai,
                    'nilai_bobot'         => $this->nilaiBobotProject($nilai),
                    'tujuan_pembelajaran' => $tp,
                ]
            );
        }

        return back()->with('success', 'Nilai project berhasil disimpan!');
    }

    public function downloadTemplate(Request $request)
    {
        $request->validate([
            'id_kelas'     => 'required|exists:kelas,id_kelas',
            'id_mapel'     => 'required|exists:mata_pelajaran,id_mapel',
            'semester'     => 'required',
            'tahun_ajaran' => 'required',
        ]);

        $taAktif      = $this->resolveTahunAjaranAktif();
        $tahun_ajaran = trim($request->tahun_ajaran);
        $isTahunAktif = ($tahun_ajaran === $taAktif);
        $semesterDB   = $this->mapSemesterToInt($request->semester);

        $kelas = Kelas::find($request->id_kelas);
        $mapel = $isTahunAktif
            ? MataPelajaran::where('id_mapel', $request->id_mapel)->where('is_active', 1)->first()
            : MataPelajaran::find($request->id_mapel);

        if (!$mapel) {
            return back()->with('error', 'Mapel sudah tidak aktif atau tidak tersedia.');
        }

        $siswa = $this->resolveSiswaForProject($request->id_kelas, $semesterDB, $tahun_ajaran, $isTahunAktif, $mapel);

        if ($siswa->isEmpty()) {
            return back()->with('error', 'Tidak ada siswa ditemukan.');
        }

        $fileName = 'Template_Project_' . $kelas->nama_kelas . '_' . $mapel->nama_mapel . '.xlsx';

        return Excel::download(new ProjectTemplateExport($request->all(), $siswa, $kelas, $mapel), $fileName);
    }

    public function import(Request $request)
    {
        if (!Season::currentOpen()) {
            return back()->withInput()->with('error', 'Aksi ditolak: Season input sudah ditutup.');
        }

        $request->validate([
            'file_excel'   => 'required|file|mimes:xlsx,xls',
            'id_kelas'     => 'required|exists:kelas,id_kelas',
            'id_mapel'     => 'required|exists:mata_pelajaran,id_mapel',
            'semester'     => 'required',
            'tahun_ajaran' => 'required',
        ]);

        $filters = $request->only(['id_kelas', 'id_mapel', 'semester', 'tahun_ajaran']);

        try {
            $import = new ProjectImport($filters);
            Excel::import($import, $request->file('file_excel'));

            $totalStored = $import->getStoredCount();
            $totalSkipped = $import->getSkippedCount();

            $message = "Import selesai. Berhasil: {$totalStored}. Dilewati: {$totalSkipped}.";
            return redirect()->route('nilai.project.index', $request->query())->with('success', $message);

        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Import Gagal: ' . $e->getMessage());
        }
    }

    public function getMapelByKelas($id_kelas)
    {
        $mapel = DB::table('pembelajaran')
            ->join('mata_pelajaran', 'pembelajaran.id_mapel', '=', 'mata_pelajaran.id_mapel')
            ->where('pembelajaran.id_kelas', $id_kelas)
            ->where('mata_pelajaran.is_active', 1)
            ->select('mata_pelajaran.id_mapel', 'mata_pelajaran.nama_mapel')
            ->orderBy('mata_pelajaran.kategori', 'asc')
            ->orderBy('mata_pelajaran.urutan', 'asc')
            ->get();

        return response()->json($mapel);
    }

    public function getKelasByMapelGuru($id_mapel, $id_guru)
    {
        $kelas = DB::table('pembelajaran')
            ->join('kelas', 'pembelajaran.id_kelas', '=', 'kelas.id_kelas')
            ->where('pembelajaran.id_mapel', $id_mapel)
            ->where('pembelajaran.id_guru', $id_guru)
            ->select('kelas.id_kelas', 'kelas.nama_kelas')
            ->orderBy('kelas.nama_kelas', 'asc')
            ->get();

        return response()->json($kelas);
    }
}