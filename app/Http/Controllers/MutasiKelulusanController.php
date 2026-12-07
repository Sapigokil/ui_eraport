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
use Illuminate\Support\Facades\Storage;

class MutasiKelulusanController extends Controller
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
    private function resolveSiswaKelulusan(int $id_kelas_asal, string $taLama, bool $isTahunAktif)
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

        $kelasAsalTerpilih = Kelas::find($id_kelas_asal);
        if (!$kelasAsalTerpilih) {
            return redirect()->route('mutasi.kelulusan_dashboard.index')->with('error', 'Pilih kelas terlebih dahulu.');
        }

        // 1. Ambil Siswa (Tahun Aktif vs Arsip Tahun Lampau)
        $dataSiswa = $this->resolveSiswaKelulusan((int) $id_kelas_asal, $taLama, $isTahunAktif);

        // 2. Tarik data riwayat (mengambil object utuh untuk file_skl)
        $riwayatExisting = DB::table('riwayat_kenaikan_kelas')
            ->where('id_kelas_lama', $id_kelas_asal)
            ->where('tahun_ajaran_lama', $taLama)
            ->get()
            ->keyBy('id_siswa');

        // 3. Gabungkan status & file_skl ke data siswa & Hitung Statistik untuk Banner
        $stat = ['lulus' => 0, 'tidak_lulus' => 0, 'belum' => 0];
        foreach ($dataSiswa as $siswa) {
            $riwayat  = $riwayatExisting[$siswa->id_siswa] ?? null;
            $status   = $riwayat ? $riwayat->status : '';
            $file_skl = $riwayat ? $riwayat->file_skl : null;

            $siswa->status_kelulusan = $status;
            $siswa->file_skl         = $file_skl;

            if ($status == 'lulus') $stat['lulus']++;
            elseif ($status == 'tidak_lulus') $stat['tidak_lulus']++;
            else $stat['belum']++;
        }

        // 4. Replikasi Logika Warna Dashboard agar Sinkron
        $words       = explode(' ', trim($kelasAsalTerpilih->nama_kelas));
        $jurusan     = $words[1] ?? 'UMUM';
        $hue         = crc32($jurusan) % 360;
        $bg_gradient = "linear-gradient(135deg, hsl({$hue}, 75%, 55%), hsl(" . ($hue + 25) . ", 75%, 40%))";

        return view('mutasi.kelulusan_index', compact(
            'kelasAsalTerpilih', 'dataSiswa', 'id_kelas_asal', 'taLama', 'bg_gradient', 'stat'
        ));
    }

    public function store(Request $request)
    {
        $id_kelas_lama = $request->id_kelas_lama;
        $taLama        = $request->tahun_ajaran_lama;
        $dataTujuan    = $request->tujuan ?? [];
        $adminName     = Auth::user()->name ?? 'Admin Sistem';

        DB::beginTransaction();
        try {
            foreach ($dataTujuan as $id_siswa => $keputusan) {

                // Cek Riwayat Lama
                $riwayatOld = DB::table('riwayat_kenaikan_kelas')
                    ->where('id_siswa', $id_siswa)
                    ->where('tahun_ajaran_lama', $taLama)
                    ->first();

                // Jika dropdown dikosongkan (Batal Diproses)
                if (empty($keputusan)) {
                    if ($riwayatOld && $riwayatOld->file_skl) {
                        DB::table('riwayat_kenaikan_kelas')
                            ->where('id_siswa', $id_siswa)
                            ->where('tahun_ajaran_lama', $taLama)
                            ->update(['status' => '', 'updated_at' => now()]);

                        DB::table('pengumuman_siswa')
                            ->where('id_siswa', $id_siswa)
                            ->where('tahun_ajaran', $taLama)
                            ->where('jenis', 'kelulusan')
                            ->delete();
                    } else {
                        DB::table('riwayat_kenaikan_kelas')->where('id_siswa', $id_siswa)->where('tahun_ajaran_lama', $taLama)->delete();
                        DB::table('pengumuman_siswa')->where('id_siswa', $id_siswa)->where('tahun_ajaran', $taLama)->where('jenis', 'kelulusan')->delete();
                    }
                    continue;
                }

                $isLulus = ($keputusan == 'lulus');

                if ($riwayatOld) {
                    DB::table('riwayat_kenaikan_kelas')
                        ->where('id_siswa', $id_siswa)
                        ->where('tahun_ajaran_lama', $taLama)
                        ->update([
                            'id_kelas_baru'   => $isLulus ? 0 : $id_kelas_lama,
                            'status'          => $keputusan,
                            'user_admin'      => $adminName,
                            'status_eksekusi' => 'draft',
                            'updated_at'      => now()
                        ]);
                } else {
                    DB::table('riwayat_kenaikan_kelas')->insert([
                        'id_siswa'          => $id_siswa,
                        'tahun_ajaran_lama' => $taLama,
                        'id_kelas_lama'     => $id_kelas_lama,
                        'id_kelas_baru'     => $isLulus ? 0 : $id_kelas_lama,
                        'tahun_ajaran_baru' => 'LULUS',
                        'status'            => $keputusan,
                        'user_admin'        => $adminName,
                        'status_eksekusi'   => 'draft',
                        'created_at'        => now(),
                        'updated_at'        => now()
                    ]);
                }

                $pengumumanAda = DB::table('pengumuman_siswa')
                    ->where('id_siswa', $id_siswa)
                    ->where('tahun_ajaran', $taLama)
                    ->where('jenis', 'kelulusan')
                    ->exists();

                if ($pengumumanAda) {
                    DB::table('pengumuman_siswa')
                        ->where('id_siswa', $id_siswa)
                        ->where('tahun_ajaran', $taLama)
                        ->where('jenis', 'kelulusan')
                        ->update([
                            'status_hasil' => $keputusan,
                            'user_input'   => $adminName,
                            'updated_at'   => now()
                        ]);
                } else {
                    DB::table('pengumuman_siswa')->insert([
                        'id_siswa'     => $id_siswa,
                        'tahun_ajaran' => $taLama,
                        'jenis'        => 'kelulusan',
                        'status_hasil' => $keputusan,
                        'status'       => 'hold',
                        'has_seen'     => 0,
                        'user_input'   => $adminName,
                        'created_at'   => now(),
                        'updated_at'   => now()
                    ]);
                }
            }

            DB::commit();
            return redirect()->route('mutasi.kelulusan_dashboard.index')
                ->with('success', "Data revisi kelulusan berhasil disimpan.");

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal update database: ' . $e->getMessage());
        }
    }

    /**
     * FUNGSI Upload SKL via AJAX per baris
     */
    public function uploadSklAjax(Request $request, $id_siswa)
    {
        $request->validate([
            'file_skl'          => 'required|mimes:pdf|max:5120',
            'tahun_ajaran_lama' => 'required'
        ], [
            'file_skl.max'   => 'Ukuran file SKL maksimal adalah 5MB.',
            'file_skl.mimes' => 'File harus berformat PDF.'
        ]);

        $taLama = $request->tahun_ajaran_lama;
        $siswa  = DB::table('siswa')->where('id_siswa', $id_siswa)->first();

        if (!$siswa) {
            return response()->json(['success' => false, 'message' => 'Siswa tidak ditemukan.']);
        }

        $file        = $request->file('file_skl');
        $nisn        = $siswa->nisn ?? 'NONISN';
        $newFilename = 'SKL_' . $id_siswa . '_' . $nisn . '.' . $file->getClientOriginalExtension();

        $file->storeAs('skl', $newFilename, 'local');

        $riwayatAda = DB::table('riwayat_kenaikan_kelas')
            ->where('id_siswa', $id_siswa)
            ->where('tahun_ajaran_lama', $taLama)
            ->exists();

        if ($riwayatAda) {
            DB::table('riwayat_kenaikan_kelas')
                ->where('id_siswa', $id_siswa)
                ->where('tahun_ajaran_lama', $taLama)
                ->update([
                    'file_skl'   => $newFilename,
                    'updated_at' => now()
                ]);
        } else {
            DB::table('riwayat_kenaikan_kelas')->insert([
                'id_siswa'          => $id_siswa,
                'tahun_ajaran_lama' => $taLama,
                'id_kelas_lama'     => $request->id_kelas_asal ?? $siswa->id_kelas,
                'id_kelas_baru'     => null,
                'tahun_ajaran_baru' => 'LULUS',
                'status'            => '',
                'user_admin'        => Auth::user()->name ?? 'Admin Sistem',
                'status_eksekusi'   => 'draft',
                'file_skl'          => $newFilename,
                'created_at'        => now(),
                'updated_at'        => now()
            ]);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Melihat SKL di Tab Baru (Khusus Admin/User yg berhak)
     */
    public function viewSkl($id_siswa)
    {
        $riwayat = DB::table('riwayat_kenaikan_kelas')
            ->where('id_siswa', $id_siswa)
            ->whereNotNull('file_skl')
            ->orderBy('created_at', 'desc')
            ->first();

        if (!$riwayat || !$riwayat->file_skl) {
            return abort(404, 'Data SKL tidak ditemukan di database.');
        }

        $path = storage_path('app/skl/' . $riwayat->file_skl);

        if (!file_exists($path)) {
            return abort(404, 'File PDF fisik tidak ditemukan di server.');
        }

        return response()->file($path);
    }

    /**
     * FUNGSI: Hapus SKL via AJAX per baris
     */
    public function deleteSklAjax(Request $request, $id_siswa)
    {
        $taLama = $request->tahun_ajaran_lama;

        $riwayat = DB::table('riwayat_kenaikan_kelas')
            ->where('id_siswa', $id_siswa)
            ->where('tahun_ajaran_lama', $taLama)
            ->whereNotNull('file_skl')
            ->first();

        if ($riwayat) {
            if (Storage::disk('local')->exists('skl/' . $riwayat->file_skl)) {
                Storage::disk('local')->delete('skl/' . $riwayat->file_skl);
            }

            DB::table('riwayat_kenaikan_kelas')
                ->where('id_siswa', $id_siswa)
                ->where('tahun_ajaran_lama', $taLama)
                ->update([
                    'file_skl'   => null,
                    'updated_at' => now()
                ]);

            return response()->json(['success' => true]);
        }

        return response()->json(['success' => false, 'message' => 'Data SKL tidak ditemukan untuk dihapus.']);
    }
}