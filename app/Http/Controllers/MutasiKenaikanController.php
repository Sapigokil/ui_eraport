<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Kelas;
use App\Models\Siswa;
use App\Models\Season;
use App\Models\RiwayatKenaikanKelas;
use App\Models\PengumumanSiswa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class MutasiKenaikanController extends Controller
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
     * Resolusi daftar siswa per kelas asal untuk Tahun Ajaran Aktif vs Arsip Tahun Lampau
     */
    private function resolveSiswaKenaikan(int $id_kelas_asal, string $taLama, bool $isTahunAktif)
    {
        if ($isTahunAktif) {
            return Siswa::where('id_kelas', $id_kelas_asal)
                ->where('status', 'aktif')
                ->orderBy('nama_siswa', 'asc')
                ->get();
        }

        $riwayatIds = DB::table('riwayat_kenaikan_kelas')
            ->where('id_kelas_lama', $id_kelas_asal)
            ->where('tahun_ajaran_lama', $taLama)
            ->pluck('id_siswa');

        $snapshotRaporMap = DB::table('nilai_akhir_rapor')
            ->where('id_kelas', $id_kelas_asal)
            ->where('tahun_ajaran', $taLama)
            ->orderBy('semester', 'desc')
            ->get()
            ->unique('id_siswa')
            ->keyBy('id_siswa');

        $nilaiAkhirIds = DB::table('nilai_akhir')
            ->where('id_kelas', $id_kelas_asal)
            ->where('tahun_ajaran', $taLama)
            ->pluck('id_siswa');

        $sumatifIds = DB::table('sumatif')
            ->where('id_kelas', $id_kelas_asal)
            ->where('tahun_ajaran', $taLama)
            ->pluck('id_siswa');

        $projectIds = DB::table('project')
            ->where('id_kelas', $id_kelas_asal)
            ->where('tahun_ajaran', $taLama)
            ->pluck('id_siswa');

        $catatanIds = DB::table('catatan')
            ->where('id_kelas', $id_kelas_asal)
            ->where('tahun_ajaran', $taLama)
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

        return Siswa::whereIn('id_siswa', $allSiswaIds)
            ->get()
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
        $id_kelas_asal = $request->id_kelas_asal;
        $taAktif       = $this->resolveTahunAjaranAktif();
        $taLama        = trim($request->tahun_ajaran_lama ?? $taAktif);
        $isTahunAktif  = ($taLama === $taAktif);
        $taBaru        = ((int) substr($taLama, 0, 4) + 1) . '/' . ((int) substr($taLama, 5, 4) + 1);

        $semuaKelas = Kelas::all()->map(function ($k) {
            preg_match('/^\d+/', $k->nama_kelas, $matches);
            $k->tingkat = !empty($matches) ? (int) $matches[0] : 0;
            return $k;
        });

        $kelasAsalTerpilih = $semuaKelas->firstWhere('id_kelas', $id_kelas_asal);

        if (!$kelasAsalTerpilih) {
            return redirect()->route('mutasi.kenaikan_dashboard.index')->with('error', 'Pilih kelas terlebih dahulu.');
        }

        // 1. Data Siswa (Tahun Aktif vs Arsip Tahun Lampau)
        $dataSiswa = $this->resolveSiswaKenaikan((int) $id_kelas_asal, $taLama, $isTahunAktif);

        // 2. Prediksi Kelas Tujuan
        $tingkatAsal   = $kelasAsalTerpilih->tingkat;
        $tingkatTujuan = $tingkatAsal + 1;

        $pilihanKelasTujuan = $semuaKelas->filter(function ($k) use ($id_kelas_asal, $tingkatTujuan) {
            return $k->id_kelas == $id_kelas_asal || $k->tingkat === $tingkatTujuan;
        })->sortBy([
            ['tingkat', 'asc'],
            ['nama_kelas', 'asc']
        ]);

        $namaKelasAsal         = $kelasAsalTerpilih->nama_kelas;
        $tebakanNamaTujuan     = preg_replace('/^' . $tingkatAsal . '/', $tingkatTujuan, $namaKelasAsal, 1);
        $kelasTebakan          = $pilihanKelasTujuan->firstWhere('nama_kelas', $tebakanNamaTujuan);
        $idKelasDefaultTujuan  = $kelasTebakan ? $kelasTebakan->id_kelas : null;

        // 3. Tarik Riwayat Kenaikan (Untuk Revisi) menggunakan DB Query Builder
        $riwayatExisting = DB::table('riwayat_kenaikan_kelas')
            ->where('id_kelas_lama', $id_kelas_asal)
            ->where('tahun_ajaran_lama', $taLama)
            ->get()
            ->keyBy('id_siswa');

        $stat = ['naik' => 0, 'tinggal' => 0, 'belum' => 0];

        foreach ($dataSiswa as $siswa) {
            $riwayat = $riwayatExisting->get($siswa->id_siswa);
            if ($riwayat) {
                $siswa->status_kenaikan = $riwayat->status;
                $siswa->id_kelas_tujuan = $riwayat->id_kelas_baru;

                if ($riwayat->status == 'naik_kelas') $stat['naik']++;
                else $stat['tinggal']++;
            } else {
                $siswa->status_kenaikan = 'belum';
                $siswa->id_kelas_tujuan = '';
                $stat['belum']++;
            }
        }

        // 4. Replikasi Logika Warna Dashboard
        $maxTingkat = $semuaKelas->max('tingkat');
        $words      = explode(' ', trim($kelasAsalTerpilih->nama_kelas));
        $jurusan    = $words[1] ?? 'UMUM';
        $hue        = crc32($jurusan) % 360;

        if ($kelasAsalTerpilih->tingkat == $maxTingkat - 1) {
            $l1 = 65; $l2 = 50;
        } else {
            $l1 = 75; $l2 = 60;
        }
        $bg_gradient = "linear-gradient(135deg, hsl({$hue}, 75%, {$l1}%), hsl(" . ($hue + 25) . ", 75%, {$l2}%))";

        return view('mutasi.kenaikan_index', compact(
            'id_kelas_asal', 'dataSiswa', 'pilihanKelasTujuan', 'kelasAsalTerpilih',
            'idKelasDefaultTujuan', 'taLama', 'taBaru', 'bg_gradient', 'stat'
        ));
    }

    public function store(Request $request)
    {
        $request->validate([
            'id_kelas_lama'     => 'required|exists:kelas,id_kelas',
            'tahun_ajaran_lama' => 'required',
            'tahun_ajaran_baru' => 'required',
            'tujuan'            => 'required|array',
        ]);

        $id_kelas_lama = $request->id_kelas_lama;
        $taLama        = $request->tahun_ajaran_lama;
        $taBaru        = $request->tahun_ajaran_baru;
        $dataTujuan    = $request->tujuan;

        $adminName = Auth::user()->name ?? 'Admin Sistem';

        DB::beginTransaction();
        try {
            $countProses = 0;

            foreach ($dataTujuan as $id_siswa => $keputusan) {
                // Jika kosong (Belum diproses), hapus draf sebelumnya
                if (empty($keputusan)) {
                    DB::table('riwayat_kenaikan_kelas')->where('id_siswa', $id_siswa)->where('tahun_ajaran_lama', $taLama)->delete();
                    DB::table('pengumuman_siswa')->where('id_siswa', $id_siswa)->where('tahun_ajaran', $taLama)->where('jenis', 'kenaikan')->delete();
                    continue;
                }

                $isNaik          = ($keputusan !== 'tinggal');
                $id_kelas_baru   = $isNaik ? $keputusan : $id_kelas_lama;
                $status_kenaikan = $isNaik ? 'naik_kelas' : 'tinggal_kelas';

                // 1. CEK & SIMPAN RIWAYAT KENAIKAN
                $riwayatAda = DB::table('riwayat_kenaikan_kelas')
                    ->where('id_siswa', $id_siswa)
                    ->where('tahun_ajaran_lama', $taLama)
                    ->exists();

                if ($riwayatAda) {
                    DB::table('riwayat_kenaikan_kelas')
                        ->where('id_siswa', $id_siswa)
                        ->where('tahun_ajaran_lama', $taLama)
                        ->update([
                            'id_kelas_baru'     => $id_kelas_baru,
                            'tahun_ajaran_baru' => $taBaru,
                            'status'            => $status_kenaikan,
                            'user_admin'        => $adminName,
                            'status_eksekusi'   => 'draft',
                            'updated_at'        => now()
                        ]);
                } else {
                    DB::table('riwayat_kenaikan_kelas')->insert([
                        'id_siswa'          => $id_siswa,
                        'tahun_ajaran_lama' => $taLama,
                        'id_kelas_lama'     => $id_kelas_lama,
                        'id_kelas_baru'     => $id_kelas_baru,
                        'tahun_ajaran_baru' => $taBaru,
                        'status'            => $status_kenaikan,
                        'user_admin'        => $adminName,
                        'status_eksekusi'   => 'draft',
                        'created_at'        => now(),
                        'updated_at'        => now()
                    ]);
                }

                // 2. CEK & SIMPAN PENGUMUMAN SISWA
                $pengumumanAda = DB::table('pengumuman_siswa')
                    ->where('id_siswa', $id_siswa)
                    ->where('tahun_ajaran', $taLama)
                    ->where('jenis', 'kenaikan')
                    ->exists();

                if ($pengumumanAda) {
                    DB::table('pengumuman_siswa')
                        ->where('id_siswa', $id_siswa)
                        ->where('tahun_ajaran', $taLama)
                        ->where('jenis', 'kenaikan')
                        ->update([
                            'status_hasil' => $isNaik ? 'naik' : 'tinggal',
                            'user_input'   => $adminName,
                            'updated_at'   => now()
                        ]);
                } else {
                    DB::table('pengumuman_siswa')->insert([
                        'id_siswa'     => $id_siswa,
                        'tahun_ajaran' => $taLama,
                        'jenis'        => 'kenaikan',
                        'status_hasil' => $isNaik ? 'naik' : 'tinggal',
                        'status'       => 'hold',
                        'has_seen'     => 0,
                        'user_input'   => $adminName,
                        'created_at'   => now(),
                        'updated_at'   => now()
                    ]);
                }

                $countProses++;
            }

            DB::commit();
            return redirect()->route('mutasi.kenaikan_dashboard.index')
                ->with('success', "Berhasil memproses draf kenaikan kelas untuk $countProses siswa.");

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Terjadi kesalahan saat menyimpan data: ' . $e->getMessage());
        }
    }
}