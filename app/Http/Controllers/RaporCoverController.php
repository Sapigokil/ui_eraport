<?php

namespace App\Http\Controllers;

use App\Models\Kelas;
use App\Models\Siswa;
use App\Models\Season;
use App\Models\InfoSekolah;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;

class RaporCoverController extends Controller
{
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
     * Helper resolusi daftar siswa berdasarkan Tahun Ajaran Aktif vs Arsip Tahun Lampau
     */
    private function resolveSiswaByTahunAjaran(int $id_kelas, string $tahun_ajaran, bool $isTahunAktif, bool $withDetail = false)
    {
        if ($isTahunAktif) {
            $query = Siswa::where('id_kelas', $id_kelas)
                ->where('status', 'aktif')
                ->orderBy('nama_siswa', 'asc');

            if ($withDetail) {
                $query->with(['kelas', 'detail']);
            }

            return $query->get();
        }

        // Tahun ajaran lampau: tarik dari riwayat kenaikan & arsip transaksi/rapor pada tahun ajaran tersebut
        $riwayatIds = DB::table('riwayat_kenaikan_kelas')
            ->where('id_kelas_lama', $id_kelas)
            ->where('tahun_ajaran_lama', $tahun_ajaran)
            ->pluck('id_siswa');

        $snapshotRaporMap = DB::table('nilai_akhir_rapor')
            ->where('id_kelas', $id_kelas)
            ->where('tahun_ajaran', $tahun_ajaran)
            ->orderBy('semester', 'desc')
            ->get()
            ->unique('id_siswa')
            ->keyBy('id_siswa');

        $nilaiAkhirIds = DB::table('nilai_akhir')
            ->where('id_kelas', $id_kelas)
            ->where('tahun_ajaran', $tahun_ajaran)
            ->pluck('id_siswa');

        $sumatifIds = DB::table('sumatif')
            ->where('id_kelas', $id_kelas)
            ->where('tahun_ajaran', $tahun_ajaran)
            ->pluck('id_siswa');

        $projectIds = DB::table('project')
            ->where('id_kelas', $id_kelas)
            ->where('tahun_ajaran', $tahun_ajaran)
            ->pluck('id_siswa');

        $catatanIds = DB::table('catatan')
            ->where('id_kelas', $id_kelas)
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

        if ($allSiswaIds->isEmpty()) {
            return collect();
        }

        $kelasTarget = Kelas::find($id_kelas);
        $query = Siswa::whereIn('id_siswa', $allSiswaIds);

        if ($withDetail) {
            $query->with(['kelas', 'detail']);
        }

        return $query->get()
            ->map(function ($s) use ($snapshotRaporMap, $kelasTarget) {
                $snap = $snapshotRaporMap->get($s->id_siswa);
                if ($snap) {
                    $s->nama_siswa = $snap->nama_siswa_snapshot ?? $s->nama_siswa;
                    $s->nisn       = $snap->nisn_snapshot ?? $s->nisn;
                    $s->nipd       = $snap->nipd_snapshot ?? $s->nipd;
                }
                if ($kelasTarget) {
                    $s->setRelation('kelas', $kelasTarget);
                }
                return $s;
            })
            ->sortBy('nama_siswa', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * Menampilkan Halaman Index Cetak Cover
     */
    public function index(Request $request)
    {
        $tahunSekarang = date('Y');
        $taAktif       = $this->resolveTahunAjaranAktif();
        $tahun_ajaran  = trim($request->tahun_ajaran ?? $taAktif);
        $isTahunAktif  = ($tahun_ajaran === $taAktif);

        $tahunAjaranList = [];
        for ($t = $tahunSekarang - 3; $t <= $tahunSekarang + 1; $t++) {
            $tahunAjaranList[] = $t . '/' . ($t + 1);
        }
        if (!in_array($taAktif, $tahunAjaranList, true)) {
            $tahunAjaranList[] = $taAktif;
        }
        rsort($tahunAjaranList);

        $kelas = Kelas::orderBy('nama_kelas', 'asc')->get();
        $id_kelas = $request->id_kelas;

        $siswaList = collect();
        $kelasAktif = null;

        if ($id_kelas) {
            $kelasAktif = Kelas::find($id_kelas);
            $siswaList  = $this->resolveSiswaByTahunAjaran((int) $id_kelas, $tahun_ajaran, $isTahunAktif, false);
        }

        return view('rapor.index_cover', compact(
            'kelas',
            'id_kelas',
            'siswaList',
            'kelasAktif',
            'tahun_ajaran',
            'tahunAjaranList',
            'isTahunAktif'
        ));
    }

    /**
     * Cetak Cover Satuan (1 Siswa)
     */
    public function cetak_satuan(Request $request, $id_siswa)
    {
        $taAktif      = $this->resolveTahunAjaranAktif();
        $tahun_ajaran = trim($request->tahun_ajaran ?? $taAktif);
        $isTahunAktif = ($tahun_ajaran === $taAktif);
        $id_kelas     = $request->id_kelas;

        $siswaList = Siswa::with(['kelas', 'detail'])->where('id_siswa', $id_siswa)->get();

        if ($siswaList->isEmpty()) {
            return redirect()->back()->with('error', 'Data siswa tidak ditemukan.');
        }

        if (!$isTahunAktif && $id_kelas) {
            $kelasTarget = Kelas::find($id_kelas);
            $snap = DB::table('nilai_akhir_rapor')
                ->where('id_siswa', $id_siswa)
                ->where('id_kelas', $id_kelas)
                ->where('tahun_ajaran', $tahun_ajaran)
                ->orderBy('semester', 'desc')
                ->first();

            $siswaList->transform(function ($s) use ($snap, $kelasTarget) {
                if ($snap) {
                    $s->nama_siswa = $snap->nama_siswa_snapshot ?? $s->nama_siswa;
                    $s->nisn       = $snap->nisn_snapshot ?? $s->nisn;
                    $s->nipd       = $snap->nipd_snapshot ?? $s->nipd;
                }
                if ($kelasTarget) {
                    $s->setRelation('kelas', $kelasTarget);
                }
                return $s;
            });
        }

        $tanggal_cetak = $request->tanggal_cetak;

        return $this->generatePdfCover($siswaList, 'Cover_Rapor_' . $siswaList->first()->nama_siswa . '.pdf', $tanggal_cetak);
    }

    /**
     * Cetak Cover Massal (1 Kelas)
     */
    public function cetak_massal(Request $request)
    {
        $id_kelas = $request->id_kelas;

        if (!$id_kelas) {
            return redirect()->back()->with('error', 'Silakan pilih kelas terlebih dahulu.');
        }

        $taAktif      = $this->resolveTahunAjaranAktif();
        $tahun_ajaran = trim($request->tahun_ajaran ?? $taAktif);
        $isTahunAktif = ($tahun_ajaran === $taAktif);

        $siswaList = $this->resolveSiswaByTahunAjaran((int) $id_kelas, $tahun_ajaran, $isTahunAktif, true);

        if ($siswaList->isEmpty()) {
            return redirect()->back()->with('error', 'Tidak ada siswa ditemukan pada kelas dan tahun ajaran ini.');
        }

        $tanggal_cetak = $request->tanggal_cetak;
        $kelasTarget   = Kelas::find($id_kelas);
        $namaKelas     = $kelasTarget->nama_kelas ?? ($siswaList->first()->kelas->nama_kelas ?? 'Kelas');
        $taSlug        = str_replace('/', '_', $tahun_ajaran);

        return $this->generatePdfCover($siswaList, "Cover_Rapor_Massal_{$namaKelas}_{$taSlug}.pdf", $tanggal_cetak);
    }

    /**
     * PRIVATE HELPER: Render & Stream PDF
     */
    private function generatePdfCover($siswaList, $filename, $tanggal_cetak = null)
    {
        $infoSekolah = InfoSekolah::first();
        if (!$infoSekolah) {
            $infoSekolah = (object) [
                'nama_sekolah' => 'SMKN 1 SALATIGA',
                'npsn' => '-', 'nss' => '-', 'jalan' => '-', 'kelurahan' => '-',
                'kecamatan' => '-', 'kota_kab' => 'Salatiga', 'provinsi' => 'Jawa Tengah',
                'website' => '-', 'email' => '-', 'nama_kepsek' => 'Nama Kepsek', 'nip_kepsek' => '-'
            ];
        }

        $pdf = Pdf::loadView('rapor.pdf_cover_template', compact('siswaList', 'infoSekolah', 'tanggal_cetak'))
                ->setPaper('a4', 'portrait')
                ->setOption(['isPhpEnabled' => true, 'isRemoteEnabled' => true]);

        return $pdf->stream($filename);
    }
}