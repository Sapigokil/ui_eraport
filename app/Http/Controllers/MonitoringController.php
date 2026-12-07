<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Kelas;
use App\Models\Pembelajaran;
use App\Models\Season;
use Illuminate\Support\Str;

class MonitoringController extends Controller
{
    /**
     * MENU 1: MONITORING GLOBAL (ADMIN)
     */
    public function index(Request $request)
    {
        $periode = $this->getPeriode($request);

        // Ambil Semua Kelas
        $listKelas = Kelas::orderBy('nama_kelas', 'asc')->get();

        // Hitung Data dengan Logika Tahun Aktif vs Arsip Tahun Lampau
        $result = $this->hitungMonitoringData($listKelas, $periode);

        return view('monitoring.kesiapan_rapor.index', array_merge($result, $periode));
    }

    // =========================================================================
    // PRIVATE HELPER (KHUSUS ADMIN)
    // =========================================================================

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

    private function getPeriode($request)
    {
        $bulanSekarang = date('n');
        $tahunSekarang = date('Y');
        $taAktif       = $this->resolveTahunAjaranAktif();

        $semDefault = ($bulanSekarang >= 7) ? 'Ganjil' : 'Genap';

        $tahun_ajaran = trim($request->tahun_ajaran ?? $taAktif);
        $semester     = $request->semester ?? $semDefault;

        $tahunAjaranList = [];
        for ($t = $tahunSekarang - 3; $t <= $tahunSekarang + 1; $t++) {
            $tahunAjaranList[] = $t . '/' . ($t + 1);
        }
        if (!in_array($taAktif, $tahunAjaranList, true)) {
            $tahunAjaranList[] = $taAktif;
        }
        rsort($tahunAjaranList);

        return compact('tahun_ajaran', 'semester', 'tahunAjaranList');
    }

    private function hitungMonitoringData($listKelas, $periode)
    {
        $tahun_ajaran = trim($periode['tahun_ajaran']);
        $semester     = $periode['semester'];
        $taAktif      = $this->resolveTahunAjaranAktif();
        $isTahunAktif = ($tahun_ajaran === $taAktif);
        $smtInt       = (strtoupper((string) $semester) == 'GANJIL' || $semester == '1') ? 1 : 2;

        $monitoringData = [];
        $stats = [
            'total_rombel'  => $listKelas->count(),
            'mapel_final'   => 0,
            'mapel_total'   => 0,
            'persen_global' => 0,
        ];

        foreach ($listKelas as $k) {
            // =================================================================
            // A. RESOLUSI DATA SISWA (TAHUN AKTIF VS ARSIP TAHUN LAMPAU)
            // =================================================================
            if ($isTahunAktif) {
                $siswaCollection = DB::table('siswa')
                    ->leftJoin('detail_siswa', 'siswa.id_siswa', '=', 'detail_siswa.id_siswa')
                    ->where('siswa.id_kelas', $k->id_kelas)
                    ->where('siswa.status', 'aktif')
                    ->select('siswa.id_siswa', 'siswa.nama_siswa', 'siswa.nisn', 'detail_siswa.agama', 'siswa.nipd')
                    ->orderBy('siswa.nama_siswa')
                    ->get();
            } else {
                $riwayatIds = DB::table('riwayat_kenaikan_kelas')
                    ->where('id_kelas_lama', $k->id_kelas)
                    ->where('tahun_ajaran_lama', $tahun_ajaran)
                    ->pluck('id_siswa');

                $snapshotRaporIds = DB::table('nilai_akhir_rapor')
                    ->where('id_kelas', $k->id_kelas)
                    ->where('semester', $smtInt)
                    ->where('tahun_ajaran', $tahun_ajaran)
                    ->pluck('id_siswa');

                $nilaiAkhirIds = DB::table('nilai_akhir')
                    ->where('id_kelas', $k->id_kelas)
                    ->where('semester', $smtInt)
                    ->where('tahun_ajaran', $tahun_ajaran)
                    ->pluck('id_siswa');

                $sumatifIds = DB::table('sumatif')
                    ->where('id_kelas', $k->id_kelas)
                    ->where('semester', $smtInt)
                    ->where('tahun_ajaran', $tahun_ajaran)
                    ->pluck('id_siswa');

                $projectIds = DB::table('project')
                    ->where('id_kelas', $k->id_kelas)
                    ->where('semester', $smtInt)
                    ->where('tahun_ajaran', $tahun_ajaran)
                    ->pluck('id_siswa');

                $catatanIds = DB::table('catatan')
                    ->where('id_kelas', $k->id_kelas)
                    ->where('semester', $smtInt)
                    ->where('tahun_ajaran', $tahun_ajaran)
                    ->pluck('id_siswa');

                $allSiswaIds = collect()
                    ->merge($riwayatIds)
                    ->merge($snapshotRaporIds)
                    ->merge($nilaiAkhirIds)
                    ->merge($sumatifIds)
                    ->merge($projectIds)
                    ->merge($catatanIds)
                    ->unique()
                    ->values();

                $masterSiswaMap = collect();
                if ($allSiswaIds->isNotEmpty()) {
                    $masterSiswaMap = DB::table('siswa')
                        ->leftJoin('detail_siswa', 'siswa.id_siswa', '=', 'detail_siswa.id_siswa')
                        ->whereIn('siswa.id_siswa', $allSiswaIds)
                        ->select('siswa.id_siswa', 'siswa.nama_siswa', 'siswa.nisn', 'detail_siswa.agama', 'siswa.nipd')
                        ->get()
                        ->keyBy('id_siswa');
                }

                $snapMapTmp = DB::table('nilai_akhir_rapor')
                    ->where('id_kelas', $k->id_kelas)
                    ->where('semester', $smtInt)
                    ->where('tahun_ajaran', $tahun_ajaran)
                    ->get()
                    ->keyBy('id_siswa');

                $siswaCollection = $allSiswaIds->map(function ($id_siswa) use ($masterSiswaMap, $snapMapTmp) {
                    $master = $masterSiswaMap->get($id_siswa);
                    $snap   = $snapMapTmp->get($id_siswa);

                    if (!$master && !$snap) {
                        return null;
                    }

                    return (object) [
                        'id_siswa'   => $id_siswa,
                        'nama_siswa' => $snap->nama_siswa_snapshot ?? $master->nama_siswa ?? 'Data Siswa Terhapus',
                        'nisn'       => $snap->nisn_snapshot ?? $master->nisn ?? '-',
                        'nipd'       => $snap->nipd_snapshot ?? $master->nipd ?? '-',
                        'agama'      => $master->agama ?? null,
                    ];
                })
                ->filter()
                ->sortBy('nama_siswa', SORT_NATURAL | SORT_FLAG_CASE)
                ->values();
            }

            $totalSiswaKelas = $siswaCollection->count();
            if ($totalSiswaKelas == 0) continue;

            // =================================================================
            // B. DATA SNAPSHOT RAPOR & CATATAN
            // =================================================================
            $snapshotRaporList = DB::table('nilai_akhir_rapor')
                ->where('id_kelas', $k->id_kelas)
                ->where('semester', $smtInt)
                ->where('tahun_ajaran', $tahun_ajaran)
                ->get()
                ->keyBy('id_siswa');

            $catatanFallbackList = collect();
            if (!$isTahunAktif) {
                $catatanFallbackList = DB::table('catatan')
                    ->whereIn('id_siswa', $siswaCollection->pluck('id_siswa'))
                    ->where('semester', $smtInt)
                    ->where('tahun_ajaran', $tahun_ajaran)
                    ->get()
                    ->keyBy('id_siswa');
            }

            // =================================================================
            // C. BAGIAN 1: NILAI MAPEL (Snapshot nilai_akhir)
            // =================================================================
            $pembelajaran = Pembelajaran::with(['mapel' => function ($q) {
                    $q->where('is_active', 1);
                }, 'guru'])
                ->where('id_kelas', $k->id_kelas)
                ->get();

            $mapelItems = $pembelajaran->map(function ($p) {
                if (!$p->mapel) return null;
                return (object) [
                    'id_mapel'   => $p->id_mapel,
                    'nama_mapel' => $p->mapel->nama_mapel,
                    'guru'       => $p->guru->nama_guru ?? 'Belum ditentukan',
                    'kategori'   => $p->mapel->kategori ?? 1,
                    'urutan'     => $p->mapel->urutan ?? 99,
                ];
            })->filter();

            // Jika tahun lampau, sertakan juga mapel dari snapshot nilai_akhir jika belum ada di pembelajaran aktif
            if (!$isTahunAktif) {
                $snapshotMapels = DB::table('nilai_akhir')
                    ->where('id_kelas', $k->id_kelas)
                    ->where('semester', $smtInt)
                    ->where('tahun_ajaran', $tahun_ajaran)
                    ->leftJoin('mata_pelajaran', 'nilai_akhir.id_mapel', '=', 'mata_pelajaran.id_mapel')
                    ->select(
                        'nilai_akhir.id_mapel',
                        'nilai_akhir.nama_mapel_snapshot',
                        'nilai_akhir.nama_guru_snapshot',
                        'mata_pelajaran.nama_mapel as master_nama_mapel',
                        'mata_pelajaran.kategori',
                        'mata_pelajaran.urutan'
                    )
                    ->get()
                    ->unique('id_mapel');

                $existingIds = $mapelItems->pluck('id_mapel')->toArray();
                foreach ($snapshotMapels as $sm) {
                    if (!in_array($sm->id_mapel, $existingIds)) {
                        $mapelItems->push((object) [
                            'id_mapel'   => $sm->id_mapel,
                            'nama_mapel' => $sm->nama_mapel_snapshot ?? $sm->master_nama_mapel ?? 'Mapel Terhapus',
                            'guru'       => $sm->nama_guru_snapshot ?? 'Belum ditentukan',
                            'kategori'   => $sm->kategori ?? 1,
                            'urutan'     => $sm->urutan ?? 99,
                        ]);
                    }
                }
            }

            $mapelItems = $mapelItems->sortBy([['kategori', 'asc'], ['urutan', 'asc']])->values();

            $detailMapel = [];
            $kelasMapelSelesai = 0;
            $kelasMapelTotalHitung = 0;

            foreach ($mapelItems as $mp) {
                $targetSiswaList = $siswaCollection;
                $namaMapel = $mp->nama_mapel;

                $agamas = ['Islam', 'Kristen', 'Katholik', 'Katolik', 'Hindu', 'Buddha', 'Budha', 'Khonghucu', 'Konghucu'];
                foreach ($agamas as $rel) {
                    if (stripos($namaMapel, $rel) !== false) {
                        $search = ($rel == 'Katolik' || $rel == 'Katholik') ? ['katholik', 'katolik'] :
                                  (($rel == 'Budha' || $rel == 'Buddha') ? ['buddha', 'budha'] :
                                  (($rel == 'Konghucu' || $rel == 'Khonghucu') ? ['konghucu', 'khonghucu'] : [strtolower($rel)]));

                        $targetSiswaList = $siswaCollection->filter(function ($s) use ($search) {
                            return in_array(strtolower(trim((string) ($s->agama ?? ''))), $search);
                        });
                        break;
                    }
                }

                $targetSiswaMapel = $targetSiswaList->count();
                if ($targetSiswaMapel == 0) continue;

                $validTargetIds = $targetSiswaList->pluck('id_siswa')->toArray();

                // Hitung record yang sudah "Final" atau "Cetak"
                $countSnapshotNilai = DB::table('nilai_akhir')
                    ->where('id_kelas', $k->id_kelas)
                    ->where('id_mapel', $mp->id_mapel)
                    ->where('semester', $smtInt)
                    ->where('tahun_ajaran', $tahun_ajaran)
                    ->whereIn('id_siswa', $validTargetIds)
                    ->whereIn('status_data', ['final', 'cetak'])
                    ->count();

                $statusMapel = 'kosong';
                if ($countSnapshotNilai >= $targetSiswaMapel) {
                    $statusMapel = 'lengkap';
                    $kelasMapelSelesai++;
                    $stats['mapel_final']++;
                } elseif ($countSnapshotNilai > 0) {
                    $statusMapel = 'proses';
                }

                $detailMapel[] = [
                    'id_mapel' => $mp->id_mapel,
                    'mapel'    => $mp->nama_mapel,
                    'guru'     => $mp->guru,
                    'progress' => $countSnapshotNilai,
                    'total'    => $targetSiswaMapel,
                    'status'   => $statusMapel,
                    'persen'   => round(($countSnapshotNilai / $targetSiswaMapel) * 100),
                    'kategori' => $mp->kategori,
                ];

                $kelasMapelTotalHitung++;
                $stats['mapel_total']++;
            }

            // =================================================================
            // D. BAGIAN 2: CATATAN WALI KELAS (Snapshot nilai_akhir_rapor)
            // =================================================================
            $detailCatatan = [];
            $siswaTersnapshot = 0;

            foreach ($siswaCollection as $s) {
                $snap = $snapshotRaporList->get($s->id_siswa);
                $cat  = $catatanFallbackList->get($s->id_siswa);
                $hasSnapshot = ($snap !== null);

                $kokurikuler = $snap->kokurikuler ?? $cat->kokurikuler ?? '-';
                $catatanWali = $snap->catatan_wali_kelas ?? $cat->catatan_wali_kelas ?? '-';

                $detailCatatan[] = [
                    'nama_siswa'        => $hasSnapshot ? ($snap->nama_siswa_snapshot ?? $s->nama_siswa) : $s->nama_siswa,
                    'nisn'              => $hasSnapshot ? ($snap->nisn_snapshot ?? $s->nisn) : $s->nisn,
                    'kokurikuler_short' => Str::limit($kokurikuler, 30),
                    'kokurikuler_full'  => $kokurikuler,
                    'ekskul_html'       => $hasSnapshot ? $this->formatEkskul($snap->data_ekskul) : '-',
                    'sakit'             => $snap->sakit ?? $cat->sakit ?? 0,
                    'ijin'              => $snap->ijin ?? $cat->ijin ?? 0,
                    'alpha'             => $snap->alpha ?? $cat->alpha ?? 0,
                    'catatan_short'     => Str::limit($catatanWali, 30),
                    'catatan_full'      => $catatanWali,
                    'status_kenaikan'   => $snap->status_kenaikan ?? $cat->status_kenaikan ?? null,
                    'status'            => ($hasSnapshot && in_array($snap->status_data, ['final', 'cetak'])) ? 'ada' : 'kosong',
                ];

                if ($hasSnapshot && in_array($snap->status_data, ['final', 'cetak'])) {
                    $siswaTersnapshot++;
                }
            }

            $persenKelas = ($kelasMapelTotalHitung > 0) ? round(($kelasMapelSelesai / $kelasMapelTotalHitung) * 100) : 0;
            $persenRapor = ($totalSiswaKelas > 0) ? round(($siswaTersnapshot / $totalSiswaKelas) * 100) : 0;

            $monitoringData[] = (object) [
                'kelas'          => $k,
                'wali_kelas'     => $k->wali_kelas ?? '-',
                'jml_mapel'      => $kelasMapelTotalHitung,
                'mapel_selesai'  => $kelasMapelSelesai,
                'persen'         => $persenKelas,
                'persen_catatan' => $persenRapor,
                'detail'         => $detailMapel,
                'detail_catatan' => $detailCatatan,
            ];
        }

        // Statistik Global
        if ($stats['mapel_total'] > 0) {
            $persenGlobal = round(($stats['mapel_final'] / $stats['mapel_total']) * 100);
            if ($persenGlobal >= 100 && $stats['mapel_final'] < $stats['mapel_total']) $persenGlobal = 99;
            $stats['persen_global'] = (int) $persenGlobal;
        }

        return compact('monitoringData', 'stats');
    }

    /**
     * Helper untuk format JSON data_ekskul snapshot
     */
    private function formatEkskul($jsonEkskul)
    {
        if (!$jsonEkskul) return '-';
        $data = json_decode($jsonEkskul, true);
        if (!is_array($data)) return '-';

        $res = [];
        foreach ($data as $e) {
            $res[] = "• <b>{$e['nama']}</b> ({$e['predikat']})<br><span class='text-muted text-xxs'>{$e['keterangan']}</span>";
        }
        return implode('<br>', $res);
    }
}