<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Ekskul;
use App\Models\EkskulSiswa;
use App\Models\Siswa;
use App\Models\Kelas;
use App\Models\Season;
use App\Models\NilaiEkskul;
use App\Models\Guru;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class EkskulNilaiController extends Controller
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
     * Hapus nilai ekskul periode berjalan bagi siswa yang dikeluarkan dari daftar peserta
     */
    private function hapusNilaiPesertaDikeluarkan(int $id_ekskul, array $removedSiswaIds): void
    {
        if (empty($removedSiswaIds)) {
            return;
        }

        $activeSeason = Season::where('is_active', 1)->first();
        $taAktif      = $activeSeason ? trim($activeSeason->tahun_ajaran) : $this->resolveTahunAjaranAktif();

        $query = NilaiEkskul::where('id_ekskul', $id_ekskul)
            ->where('tahun_ajaran', $taAktif)
            ->whereIn('id_siswa', $removedSiswaIds);

        if ($activeSeason && !empty($activeSeason->semester)) {
            $query->where('semester', (int) $activeSeason->semester);
        }

        $query->delete();
    }

    // ========================================================================
    // FITUR 1: KELOLA PESERTA EKSKUL (Menautkan Siswa ke Ekskul)
    // ========================================================================

    public function indexPeserta(Request $request)
    {
        $user = Auth::user();
        $isGuru = !$user->hasAnyRole(['developer', 'admin_erapor', 'guru_erapor']);

        if ($isGuru) {
            $id_guru_filter = $user->id_guru;
        } else {
            $id_guru_filter = $request->id_guru;
        }

        $guruList = Guru::orderBy('nama_guru')->get();

        $query = Ekskul::with('guru')->withCount([
            'peserta' => function ($q) {
                $q->where('siswa.status', 'aktif');
            }
        ]);

        if ($id_guru_filter) {
            $query->where('id_guru', $id_guru_filter);
        }

        $ekskuls = $query->orderBy('nama_ekskul', 'asc')->paginate(10)->withQueryString();

        return view('ekskul.peserta_index', compact('ekskuls', 'isGuru', 'id_guru_filter', 'guruList'));
    }

    public function editPeserta(Request $request, $id_ekskul)
    {
        $user = Auth::user();
        $isGuru = !$user->hasAnyRole(['developer', 'admin_erapor', 'guru_erapor']);

        $ekskul = Ekskul::with('guru')->findOrFail($id_ekskul);

        if ($isGuru && $ekskul->id_guru != $user->id_guru) {
            return redirect()->route('ekskul.peserta.index')->with('error', 'Akses Ditolak! Anda bukan pembimbing ekstrakurikuler ini.');
        }

        $kelas = Kelas::orderBy('nama_kelas')->get();

        $peserta_per_kelas = EkskulSiswa::where('ekskul_siswa.id_ekskul', $id_ekskul)
            ->join('siswa', 'ekskul_siswa.id_siswa', '=', 'siswa.id_siswa')
            ->where('siswa.status', 'aktif')
            ->select('siswa.id_kelas', DB::raw('count(*) as total'))
            ->groupBy('siswa.id_kelas')
            ->pluck('total', 'id_kelas')
            ->toArray();

        $filter_id_kelas = $request->input('id_kelas');
        $siswa_list = [];
        $registered_ids = [];

        if ($filter_id_kelas) {
            $siswa_list = Siswa::where('id_kelas', $filter_id_kelas)
                ->where('status', 'aktif')
                ->orderBy('nama_siswa')
                ->get();

            $registered_ids = EkskulSiswa::where('id_ekskul', $id_ekskul)
                ->whereIn('id_siswa', $siswa_list->pluck('id_siswa'))
                ->pluck('id_siswa')
                ->toArray();
        }

        $total_peserta = EkskulSiswa::where('ekskul_siswa.id_ekskul', $id_ekskul)
            ->join('siswa', 'ekskul_siswa.id_siswa', '=', 'siswa.id_siswa')
            ->where('siswa.status', 'aktif')
            ->count();

        return view('ekskul.peserta_edit', compact(
            'ekskul',
            'kelas',
            'filter_id_kelas',
            'siswa_list',
            'registered_ids',
            'total_peserta',
            'peserta_per_kelas'
        ));
    }

    public function updatePeserta(Request $request, $id_ekskul)
    {
        $user = Auth::user();
        $isGuru = !$user->hasAnyRole(['developer', 'admin_erapor', 'guru_erapor']);

        $ekskul = Ekskul::findOrFail($id_ekskul);

        if ($isGuru && $ekskul->id_guru != $user->id_guru) {
            return redirect()->route('ekskul.peserta.index')->with('error', 'Akses Ditolak! Anda tidak memiliki izin memperbarui ekskul ini.');
        }

        $request->validate([
            'id_kelas_filter' => 'required',
        ]);

        $id_kelas = $request->id_kelas_filter;
        $submitted_ids = array_map('intval', $request->input('siswa_ids', []));

        DB::beginTransaction();
        try {
            $all_siswa_in_class = Siswa::where('id_kelas', $id_kelas)
                ->where('status', 'aktif')
                ->pluck('id_siswa')
                ->map(fn($id) => (int) $id)
                ->toArray();

            $removed_ids = array_values(array_diff($all_siswa_in_class, $submitted_ids));

            EkskulSiswa::where('id_ekskul', $id_ekskul)
                ->whereIn('id_siswa', $all_siswa_in_class)
                ->delete();

            // Bersihkan nilai ekskul periode berjalan bagi siswa yang dikeluarkan dari daftar peserta
            $this->hapusNilaiPesertaDikeluarkan((int) $id_ekskul, $removed_ids);

            $data_insert = [];
            foreach ($submitted_ids as $id_siswa) {
                $data_insert[] = [
                    'id_ekskul' => $id_ekskul,
                    'id_siswa'  => $id_siswa
                ];
            }

            if (!empty($data_insert)) {
                EkskulSiswa::insert($data_insert);
            }

            DB::commit();
            return redirect()->route('ekskul.peserta.edit', ['id' => $id_ekskul, 'id_kelas' => $id_kelas])
                ->with('success', 'Data peserta kelas ini berhasil diperbarui.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal update peserta: ' . $e->getMessage());
        }
    }

    // ========================================================================
    // FITUR 2: INPUT NILAI EKSKUL
    // ========================================================================

    private function mapSemesterToInt(string $semester): ?int
    {
        $map = ['GANJIL' => 1, 'GENAP' => 2];
        return $map[strtoupper(trim($semester))] ?? null;
    }

    public function indexNilai(Request $request)
    {
        // 1. IDENTIFIKASI ROLE & GURU FILTER
        $user = Auth::user();
        $isGuru = !$user->hasAnyRole(['developer', 'admin_erapor', 'guru_erapor']);

        if ($isGuru) {
            $id_guru_filter = $user->id_guru;
        } else {
            $id_guru_filter = $request->id_guru;
        }

        $guruList = Guru::orderBy('nama_guru')->get();

        // 2. SEASON LOGIC
        $activeSeason = Season::where('is_active', 1)->first();
        $taAktif      = $this->resolveTahunAjaranAktif();

        $defaultSemester = ($activeSeason && $activeSeason->semester == 1) ? 'Ganjil' : 'Genap';
        $defaultTahun    = $activeSeason ? trim($activeSeason->tahun_ajaran) : $taAktif;

        $semesterRaw  = $request->input('semester', $defaultSemester);
        $tahunAjaran  = trim($request->input('tahun_ajaran', $defaultTahun));
        $isTahunAktif = ($tahunAjaran === $taAktif);
        $semesterInt  = $this->mapSemesterToInt($semesterRaw);

        $isLocked     = true;
        $accessStatus = 'denied';
        $lockMessage  = "";

        if ($activeSeason) {
            $isSamePeriod = ($activeSeason->semester == $semesterInt && trim($activeSeason->tahun_ajaran) == $tahunAjaran);

            if (!$isSamePeriod) {
                $accessStatus = 'denied';
                $lockMessage = "SEMESTER TIDAK SESUAI: Sistem aktif untuk <b>" . ($activeSeason->semester == 1 ? 'Ganjil' : 'Genap') . " " . $activeSeason->tahun_ajaran . "</b>.";
            } else {
                $today = date('Y-m-d');
                $isInDateRange = ($today >= $activeSeason->start_date && $today <= $activeSeason->end_date);

                if ($isInDateRange && $activeSeason->is_open) {
                    $accessStatus = 'open';
                    $isLocked = false;
                } else {
                    $accessStatus = 'read_only';
                    $lockMessage = "Mode Terkunci / Lihat Saja. Diluar jadwal input nilai.";
                }
            }
        } else {
            $lockMessage = "Tidak ada Season aktif saat ini.";
        }

        // 3. QUERY EKSKUL BERSERTA FILTER GURU
        $query = Ekskul::with('guru')
            ->withCount([
                'peserta' => function ($q) use ($isTahunAktif) {
                    if ($isTahunAktif) {
                        $q->where('siswa.status', 'aktif');
                    }
                },
                'nilai as sudah_dinilai' => function ($q) use ($semesterInt, $tahunAjaran, $isTahunAktif) {
                    $q->where('semester', $semesterInt)
                      ->where('tahun_ajaran', $tahunAjaran);

                    if ($isTahunAktif) {
                        $q->whereIn('id_siswa', function ($sub) {
                            $sub->select('ekskul_siswa.id_siswa')
                                ->from('ekskul_siswa')
                                ->join('siswa', 'ekskul_siswa.id_siswa', '=', 'siswa.id_siswa')
                                ->whereColumn('ekskul_siswa.id_ekskul', 'nilai_ekskul.id_ekskul')
                                ->where('siswa.status', 'aktif');
                        });
                    }
                }
            ]);

        if ($id_guru_filter) {
            $query->where('id_guru', $id_guru_filter);
        }

        $ekskuls = $query->orderBy('nama_ekskul')->get();

        // Pada tahun ajaran lampau, pastikan total peserta mencerminkan arsip nilai_ekskul jika lebih akurat
        if (!$isTahunAktif) {
            $ekskuls->transform(function ($ek) {
                if ($ek->sudah_dinilai > $ek->peserta_count) {
                    $ek->peserta_count = $ek->sudah_dinilai;
                }
                return $ek;
            });
        }

        return view('ekskul.nilai_index', compact(
            'ekskuls', 'semesterRaw', 'tahunAjaran', 'isLocked', 'accessStatus', 'lockMessage', 'activeSeason',
            'isGuru', 'id_guru_filter', 'guruList'
        ));
    }

    public function inputNilai(Request $request, $id_ekskul)
    {
        $user = Auth::user();
        $isGuru = !$user->hasAnyRole(['developer', 'admin_erapor', 'guru_erapor']);

        $ekskul = Ekskul::with('guru')->findOrFail($id_ekskul);

        // SECURITY LOCK: Mencegah guru akses URL manual untuk input nilai ekskul lain
        if ($isGuru && $ekskul->id_guru != $user->id_guru) {
            return redirect()->route('ekskul.nilai.index')->with('error', 'Akses Ditolak! Anda bukan pembimbing ekstrakurikuler ini.');
        }

        $taAktif      = $this->resolveTahunAjaranAktif();
        $semesterRaw  = $request->input('semester');
        $tahunAjaran  = trim($request->input('tahun_ajaran', $taAktif));
        $isTahunAktif = ($tahunAjaran === $taAktif);
        $semesterInt  = $this->mapSemesterToInt($semesterRaw);

        $existing_nilai = DB::table('nilai_ekskul')
            ->where('id_ekskul', $id_ekskul)
            ->where('semester', $semesterInt)
            ->where('tahun_ajaran', $tahunAjaran)
            ->get()
            ->keyBy('id_siswa');

        if ($isTahunAktif) {
            $siswa = EkskulSiswa::with(['siswa.kelas'])
                ->where('ekskul_siswa.id_ekskul', $id_ekskul)
                ->join('siswa', 'ekskul_siswa.id_siswa', '=', 'siswa.id_siswa')
                ->where('siswa.status', 'aktif')
                ->leftJoin('kelas', 'siswa.id_kelas', '=', 'kelas.id_kelas')
                ->select('ekskul_siswa.*')
                ->orderBy('kelas.nama_kelas', 'asc')
                ->orderBy('siswa.nama_siswa', 'asc')
                ->get();

            // Hanya hitung dan tampilkan nilai milik siswa yang masih terdaftar aktif di ekskul
            $validPesertaIds = $siswa->pluck('id_siswa')->all();
            $existing_nilai  = $existing_nilai->only($validPesertaIds);
        } else {
            // Tahun ajaran lampau: gabungkan peserta dari arsip nilai_ekskul & ekskul_siswa (termasuk alumni/naik kelas)
            $pesertaAktifIds = EkskulSiswa::where('id_ekskul', $id_ekskul)->pluck('id_siswa');
            $allPesertaIds   = $existing_nilai->keys()->merge($pesertaAktifIds)->unique()->values();

            $kelasMap = Kelas::all()->keyBy('id_kelas');

            $riwayatKelasMap = DB::table('riwayat_kenaikan_kelas')
                ->whereIn('id_siswa', $allPesertaIds)
                ->where('tahun_ajaran_lama', $tahunAjaran)
                ->pluck('id_kelas_lama', 'id_siswa');

            $snapshotRaporMap = DB::table('nilai_akhir_rapor')
                ->whereIn('id_siswa', $allPesertaIds)
                ->where('tahun_ajaran', $tahunAjaran)
                ->where('semester', $semesterInt)
                ->get()
                ->keyBy('id_siswa');

            $masterSiswaMap = Siswa::with('kelas')
                ->whereIn('id_siswa', $allPesertaIds)
                ->get()
                ->keyBy('id_siswa');

            $siswa = $allPesertaIds->map(function ($id_siswa) use ($id_ekskul, $existing_nilai, $riwayatKelasMap, $snapshotRaporMap, $masterSiswaMap, $kelasMap) {
                $master = $masterSiswaMap->get($id_siswa);
                $snap   = $snapshotRaporMap->get($id_siswa);
                $nilai  = $existing_nilai->get($id_siswa);

                if (!$master && !$snap) {
                    return null;
                }

                $histIdKelas = $nilai->id_kelas
                    ?? $snap->id_kelas
                    ?? ($riwayatKelasMap[$id_siswa] ?? null)
                    ?? ($master->id_kelas ?? null);

                $kelasObj = $histIdKelas ? ($kelasMap->get($histIdKelas) ?? (object) [
                    'id_kelas'   => $histIdKelas,
                    'nama_kelas' => $snap->nama_kelas_snapshot ?? '-',
                ]) : (object) [
                    'id_kelas'   => 0,
                    'nama_kelas' => $snap->nama_kelas_snapshot ?? '-',
                ];

                $siswaObj = $master ? clone $master : new Siswa();
                $siswaObj->id_siswa   = $id_siswa;
                $siswaObj->id_kelas   = $kelasObj->id_kelas;
                $siswaObj->nama_siswa = $snap->nama_siswa_snapshot ?? ($master->nama_siswa ?? 'Data Siswa Terhapus');
                $siswaObj->nisn       = $snap->nisn_snapshot ?? ($master->nisn ?? '-');
                $siswaObj->nipd       = $snap->nipd_snapshot ?? ($master->nipd ?? '-');
                $siswaObj->setRelation('kelas', $kelasObj);

                $row = new EkskulSiswa();
                $row->id_ekskul = $id_ekskul;
                $row->id_siswa  = $id_siswa;
                $row->setRelation('siswa', $siswaObj);

                return $row;
            })
            ->filter()
            ->sortBy(function ($item) {
                $namaKelas = $item->siswa->kelas->nama_kelas ?? 'ZZZ';
                $namaSiswa = $item->siswa->nama_siswa ?? '';
                return $namaKelas . '|' . $namaSiswa;
            }, SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
        }

        $listKelas = $siswa->map(function ($item) {
            return $item->siswa->kelas;
        })->filter()->unique('id_kelas')->values();

        $totalPeserta  = $siswa->count();
        $sudahDinilai  = $existing_nilai->count();
        $persenSelesai = $totalPeserta > 0 ? round(($sudahDinilai / $totalPeserta) * 100) : 0;

        $headerData = (object) [
            'nama_ekskul'  => $ekskul->nama_ekskul,
            'pembimbing'   => $ekskul->guru->nama_guru ?? 'Belum Ditentukan',
            'semester'     => $semesterRaw,
            'tahun_ajaran' => $tahunAjaran,
            'total'        => $totalPeserta,
            'dinilai'      => $sudahDinilai,
            'persen'       => $persenSelesai
        ];

        return view('ekskul.nilai_input', compact(
            'ekskul', 'siswa', 'existing_nilai', 'headerData', 'listKelas', 'semesterRaw', 'tahunAjaran'
        ));
    }

    public function storeNilai(Request $request)
    {
        $user = Auth::user();
        $isGuru = !$user->hasAnyRole(['developer', 'admin_erapor', 'guru_erapor']);

        $ekskul = Ekskul::findOrFail($request->id_ekskul);

        // SECURITY LOCK
        if ($isGuru && $ekskul->id_guru != $user->id_guru) {
            return back()->with('error', 'Akses Ditolak! Anda tidak memiliki izin menyimpan nilai di ekskul ini.');
        }

        $request->validate([
            'id_ekskul'      => 'required',
            'semester'       => 'required',
            'tahun_ajaran'   => 'required',
            'bulk_json_data' => 'required',
        ]);

        $taAktif      = $this->resolveTahunAjaranAktif();
        $tahunAjaran  = trim($request->tahun_ajaran);
        $isTahunAktif = ($tahunAjaran === $taAktif);
        $semesterInt  = $this->mapSemesterToInt($request->semester);

        $dataPeserta = json_decode($request->bulk_json_data, true);

        if (!is_array($dataPeserta)) {
            return back()->with('error', 'Format data peserta tidak valid.');
        }

        DB::beginTransaction();
        try {
            $validPesertaIds = null;

            if ($isTahunAktif) {
                $validPesertaIds = EkskulSiswa::where('ekskul_siswa.id_ekskul', $request->id_ekskul)
                    ->join('siswa', 'ekskul_siswa.id_siswa', '=', 'siswa.id_siswa')
                    ->where('siswa.status', 'aktif')
                    ->pluck('ekskul_siswa.id_siswa')
                    ->map(fn($id) => (int) $id)
                    ->toArray();

                // Hapus nilai ekskul milik siswa yang sudah tidak terdaftar di list peserta ekskul ini
                $cleanupQuery = NilaiEkskul::where('id_ekskul', $request->id_ekskul)
                    ->where('semester', $semesterInt)
                    ->where('tahun_ajaran', $tahunAjaran);

                if (!empty($validPesertaIds)) {
                    $cleanupQuery->whereNotIn('id_siswa', $validPesertaIds);
                }

                $cleanupQuery->delete();
            }

            if (empty($dataPeserta)) {
                DB::commit();
                return back()->with('success', 'Data nilai ekskul berhasil disinkronkan.');
            }

            $savedCount = 0;
            foreach ($dataPeserta as $item) {
                $idSiswa = (int) ($item['id_siswa'] ?? 0);
                if ($idSiswa <= 0) {
                    continue;
                }

                // Pastikan pada tahun berjalan hanya menyimpan siswa yang ada di daftar peserta ekskul
                if ($validPesertaIds !== null && !in_array($idSiswa, $validPesertaIds, true)) {
                    continue;
                }

                $predikat        = $item['predikat'] ?? null;
                $keterangan      = $item['keterangan'] ?? null;
                $idKelasSnapshot = $item['id_kelas'] ?? null;

                NilaiEkskul::updateOrCreate(
                    [
                        'id_ekskul'    => $request->id_ekskul,
                        'id_siswa'     => $idSiswa,
                        'semester'     => $semesterInt,
                        'tahun_ajaran' => $tahunAjaran,
                    ],
                    [
                        'id_kelas'   => $idKelasSnapshot,
                        'predikat'   => $predikat,
                        'keterangan' => $keterangan,
                        'updated_at' => now(),
                    ]
                );
                $savedCount++;
            }

            DB::commit();
            return back()->with('success', 'Data nilai (' . $savedCount . ' siswa) berhasil disimpan dan disinkronkan!');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal menyimpan: ' . $e->getMessage());
        }
    }

    public function checkPrerequisite(Request $request)
    {
        $season = Season::where('is_active', 1)->first();

        if (!$season || $season->is_open == 0) {
            return response()->json([
                'status'  => 'locked_season',
                'message' => 'Input nilai dikunci. Tidak ada Season yang aktif atau sedang ditutup oleh Admin.',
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
                'message' => 'Anda sedang melihat data di luar Season aktif. Input hanya diperbolehkan pada <b>Semester ' . $seasonData['semester'] . ' Tahun Ajaran ' . $seasonData['tahun'] . '</b>.',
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
}