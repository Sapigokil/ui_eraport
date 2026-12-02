<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Siswa;
use App\Models\Uji;
use App\Models\UjiHasil;
use App\Models\UjiJawaban;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SbaUjiController extends Controller
{
    /**
     * Helper Private: Ambil data Uji beserta relasi soals dari Cache (TTL 6 jam)
     */
    private function getCachedUjiWithSoals(int $ujiId): ?Uji
    {
        return Cache::remember("sba_uji_full_{$ujiId}", 21600, function () use ($ujiId) {
            return Uji::with('soals')->find($ujiId);
        });
    }

    /**
     * Helper Private: Ambil metadata ringan Uji & daftar valid soal_ids dari Cache untuk endpoint simpanJawaban
     */
    private function getCachedUjiMeta(int $ujiId): ?array
    {
        return Cache::remember("sba_uji_meta_{$ujiId}", 21600, function () use ($ujiId) {
            $uji = Uji::with(['soals:id,uji_id'])->find($ujiId, [
                'id',
                'kode_uji',
                'status',
                'waktu_mulai',
                'waktu_selesai',
                'durasi_menit',
                'open_book',
                'toleransi_pelanggaran',
            ]);

            if (!$uji) {
                return null;
            }

            return [
                'id'            => (int) $uji->id,
                'kode_uji'      => (string) $uji->kode_uji,
                'status'        => (string) $uji->status,
                'waktu_selesai' => $uji->waktu_selesai ? $uji->waktu_selesai->toIso8601String() : null,
                'soal_ids'      => $uji->soals->pluck('id')->map(fn($id) => (int) $id)->all(),
            ];
        });
    }

    /**
     * Helper Private: Validasi string identitas (menolak kosong atau karakter placeholder seperti '-')
     */
    private function isValidIdentitas(?string $value): bool
    {
        $clean = trim((string) $value);
        if ($clean === '') {
            return false;
        }

        // Tolak karakter strip/placeholder atau angka nol berulang
        if (preg_match('/^[-_.\s]+$/', $clean) || preg_match('/^0+$/', $clean)) {
            return false;
        }

        return true;
    }

    // ======================================================================
    // 1. PORTAL & VALIDASI MASUK (Validasi kode_uji & daftar asesi)
    // ======================================================================
    
    public function portal(Request $request)
    {
        $bgConfig = \App\Models\SbaSetting::getPortalBackground();
        $ujiPreview = null;

        if ($request->filled('kode')) {
            $kodeParam = strtoupper(trim((string) $request->query('kode')));
            $ujiPreview = Uji::where('kode_uji', $kodeParam)
                ->whereIn('status', ['published', 'closed'])
                ->first(['id', 'kode_uji', 'judul', 'buka_untuk_umum', 'kelas_ids', 'status']);
        }

        return view('sba-uji.portal', compact('bgConfig', 'ujiPreview'));
    }

    public function processPortal(Request $request)
    {
        $request->validate([
            'kode_uji' => 'required|string',
        ]);

        $kodeUji = strtoupper(trim($request->kode_uji));
        $uji = Uji::where('kode_uji', $kodeUji)->whereIn('status', ['published', 'closed'])->first();

        if (!$uji) {
            return back()->withInput()->with('error', 'Kode Asesmen tidak ditemukan atau belum diterbitkan!');
        }

        if ($uji->status === 'closed') {
            return back()->withInput()->with('error', 'Asesmen ini sudah ditutup oleh admin.');
        }

        // Cek Validasi Waktu Mulai & Selesai (Patokan Utama)
        $now = now();
        if ($uji->waktu_mulai && $now->lt($uji->waktu_mulai)) {
            return back()->withInput()->with('error', 'Ujian belum dimulai. Jadwal: ' . $uji->waktu_mulai->format('d/m/Y H:i'));
        }
        if ($uji->waktu_selesai && $now->gt($uji->waktu_selesai)) {
            return back()->withInput()->with('error', 'Ujian telah berakhir pada: ' . $uji->waktu_selesai->format('d/m/Y H:i'));
        }

        $isBukaUmum = (bool) $uji->buka_untuk_umum;
        $allowedKelasIds = is_array($uji->kelas_ids)
            ? array_map('intval', $uji->kelas_ids)
            : [];

        // Inisialisasi variabel peserta
        $asesiId = null;
        $namaPublik = null;

        // --- JALUR PUBLIK ---
        if ($request->has('is_public') && $request->is_public == '1') {
            $request->validate(['nama_lengkap' => 'required|string|max:100']);
            if (!$isBukaUmum) {
                return back()->withInput()->with('error', 'Asesmen ini hanya diperuntukkan bagi siswa pada kelas yang telah ditentukan (bukan untuk umum). Silakan masuk menggunakan NIS atau NISN.');
            }
            $namaPublik = trim($request->nama_lengkap);
            $mode = 'publik';
        } 
        // --- JALUR SISWA / ASESI (PRIORITAS NISN, KEMUDIAN NIS / NIPD) ---
        else {
            $request->validate(['nisn' => 'required|string']);
            $identitasInput = trim((string) $request->nisn);

            if (!$this->isValidIdentitas($identitasInput)) {
                return back()->withInput()->with('error', 'Format NIS atau NISN tidak valid!');
            }

            // 1. Prioritas utama: cari data siswa berdasarkan kolom NISN terlebih dahulu
            $siswa = Siswa::with('kelas')
                ->where('nisn', $identitasInput)
                ->first();

            // 2. Fallback: jika tidak ditemukan di NISN, baru cari berdasarkan kolom NIPD (NIS)
            if (!$siswa) {
                $siswa = Siswa::with('kelas')
                    ->where('nipd', $identitasInput)
                    ->first();
            }

            if (!$siswa) {
                return back()->withInput()->with('error', 'NIS atau NISN tidak terdaftar dalam sistem!');
            }

            // 3. Validasi Daftar Asesi (Kelas Terpilih) jika asesmen tidak dibuka untuk umum
            if (!$isBukaUmum) {
                $siswaKelasId = (int) ($siswa->id_kelas ?? 0);
                if ($siswaKelasId <= 0 || !in_array($siswaKelasId, $allowedKelasIds, true)) {
                    $namaKelasSiswa = $siswa->kelas->nama_kelas ?? 'Belum Terdaftar Kelas';
                    return back()->withInput()->with('error', 'Akses ditolak. Kelas Anda (' . $namaKelasSiswa . ') tidak termasuk dalam daftar peserta asesmen ini.');
                }
            }

            // 4. Ambil data pendukung akun di tabel users secara bertahap sesuai kecocokan login & id_siswa
            $asesi = User::where('id_siswa', $siswa->id_siswa)->first();

            if (!$asesi) {
                $asesi = User::where('username', $identitasInput)->first();
            }

            if (!$asesi && $this->isValidIdentitas($siswa->nisn)) {
                $asesi = User::where('username', trim((string) $siswa->nisn))->first();
            }

            if (!$asesi && $this->isValidIdentitas($siswa->nipd)) {
                $asesi = User::where('username', trim((string) $siswa->nipd))->first();
            }

            if ($asesi) {
                $asesiId = $asesi->id;
                // Gunakan nama resmi dari master tabel siswa agar tidak tertukar jika tabel users tidak sinkron
                $namaPublik = $siswa->nama_siswa ?: $asesi->name;
            } else {
                // Fallback jika siswa belum memiliki akun di tabel users
                $asesiId = null;
                $nomorIdentitas = $this->isValidIdentitas($siswa->nisn)
                    ? trim((string) $siswa->nisn)
                    : ($this->isValidIdentitas($siswa->nipd) ? trim((string) $siswa->nipd) : $identitasInput);
                $namaPublik = $siswa->nama_siswa . ' (' . $nomorIdentitas . ')';
            }

            $mode = 'siswa';
        }

        // Cek Riwayat Percobaan & Pelanggaran berdasarkan uji_id
        $riwayat = UjiHasil::where('uji_id', $uji->id)
            ->where(function($q) use ($asesiId, $namaPublik) {
                if ($asesiId) {
                    $q->where('asesi_id', $asesiId);
                } else {
                    $q->where('nama_peserta_publik', $namaPublik);
                }
            })->get();

        // Apakah ada sesi yang masih 'berlangsung'? (Termasuk sesi yang baru di-unlock admin)
        $sesiAktif = $riwayat->where('status_pengerjaan', 'berlangsung')->first();
        
        if (!$sesiAktif) {
            $jumlahPercobaan = $riwayat->count();
            
            if ($jumlahPercobaan >= $uji->maksimal_percobaan) {
                return back()->withInput()->with('error', 'Anda telah mencapai batas maksimal percobaan ujian ini ('. $uji->maksimal_percobaan .' kali).');
            }

            $pernahGagal = $riwayat->where('status_pengerjaan', 'gagal_pelanggaran')->first();
            if ($pernahGagal && !$uji->ulangi_jika_gagal) {
                return back()->withInput()->with('error', 'Anda pernah didiskualifikasi karena pelanggaran dan silahkan menghubungi pengawas uji.');
            }
        }

        // Set Sesi Terisolasi berbasis uji_id
        session()->forget('sba_kode_uji');
        session([
            'sba_mode'         => $mode,
            'sba_peserta_id'   => $asesiId,
            'sba_peserta_nama' => $namaPublik,
            'sba_uji_id'       => $uji->id,
        ]);

        // Dialihkan ke URL /sba/asesmen/{kode_uji}
        return redirect()->route('sba.uji.halaman', ['kode_uji' => $uji->kode_uji]);
    }

    // ======================================================================
    // 2. PELAKSANAAN UJIAN & QUICKLINK (/sba/asesmen/{kode_uji})
    // ======================================================================

    public function halamanUji($kode_uji)
    {
        $kodeUji = strtoupper(trim($kode_uji));
        $sessionUjiId = session('sba_uji_id');
        $hasPesertaSession = session()->has('sba_peserta_id') || session()->has('sba_peserta_nama');

        // Ambil Uji + Soals dari Cache agar tidak membebani DB saat ratusan siswa masuk serentak
        if ($hasPesertaSession && $sessionUjiId) {
            $uji = $this->getCachedUjiWithSoals((int) $sessionUjiId);

            if (!$uji) {
                session()->forget(['sba_hasil_id', 'sba_uji_id', 'sba_kode_uji', 'sba_mode', 'sba_peserta_id', 'sba_peserta_nama']);
                return redirect()->route('sba.portal')
                    ->with('error', 'Data asesmen tidak ditemukan.');
            }

            // Jika kode URL berbeda dengan kode ujian pada sesi aktif
            if (strtoupper((string) $uji->kode_uji) !== $kodeUji) {
                $ujiDariUrl = Uji::where('kode_uji', $kodeUji)->first(['id', 'kode_uji']);
                if ($ujiDariUrl && (int) $ujiDariUrl->id !== (int) $sessionUjiId) {
                    return redirect()->route('sba.portal', ['kode' => $ujiDariUrl->kode_uji])
                        ->with('warning', 'Silakan masukkan data diri untuk memulai ujian ini.');
                }
            }
        } else {
            // Akses langsung via Quicklink tanpa sesi portal
            $uji = Uji::where('kode_uji', $kodeUji)->first(['id', 'kode_uji']);

            if (!$uji) {
                return redirect()->route('sba.portal')
                    ->with('error', 'Kode Asesmen tidak ditemukan atau sudah tidak berlaku.');
            }

            return redirect()->route('sba.portal', ['kode' => $uji->kode_uji])
                ->with('warning', 'Silakan masukkan data diri untuk memulai ujian.');
        }

        $now = now();
        if ($uji->waktu_mulai && $now->lt($uji->waktu_mulai)) {
            return redirect()->route('sba.portal', ['kode' => $uji->kode_uji])
                ->with('error', 'Ujian belum dimulai. Jadwal: ' . $uji->waktu_mulai->format('d/m/Y H:i'));
        }

        $asesiId = session('sba_peserta_id');
        $namaPeserta = session('sba_peserta_nama');

        // Cari Sesi Pengerjaan Database (UjiHasil) berdasarkan uji_id
        $hasil = UjiHasil::where('uji_id', $uji->id)
            ->where('status_pengerjaan', 'berlangsung')
            ->where(function($q) use ($asesiId, $namaPeserta) {
                if ($asesiId) $q->where('asesi_id', $asesiId);
                else $q->where('nama_peserta_publik', $namaPeserta);
            })->first();

        // Jika jadwal selesai sudah terlewati atau status closed
        if ($uji->status === 'closed' || ($uji->waktu_selesai && $now->gte($uji->waktu_selesai))) {
            if ($hasil) {
                $totalSkorOtomatis = $this->hitungSkorOtomatis($uji, $hasil);
                $hasil->update([
                    'waktu_selesai'     => $now,
                    'skor_otomatis'     => $totalSkorOtomatis,
                    'total_skor'        => $totalSkorOtomatis,
                    'status_pengerjaan' => 'selesai',
                ]);
                session()->forget(['sba_hasil_id', 'sba_uji_id', 'sba_kode_uji', 'sba_mode', 'sba_peserta_id', 'sba_peserta_nama']);
                return redirect()->route('sba.uji.selesai.tampil', ['uji_id' => $uji->id, 'hasil_id' => $hasil->id]);
            }

            session()->forget(['sba_hasil_id', 'sba_uji_id', 'sba_kode_uji', 'sba_mode', 'sba_peserta_id', 'sba_peserta_nama']);
            return redirect()->route('sba.portal')->with('error', 'Jadwal ujian telah berakhir.');
        }

        if (!$hasil) {
            $percobaanSebelumnya = UjiHasil::where('uji_id', $uji->id)
                ->where(function($q) use ($asesiId, $namaPeserta) {
                    if ($asesiId) $q->where('asesi_id', $asesiId);
                    else $q->where('nama_peserta_publik', $namaPeserta);
                })->count();

            $hasil = UjiHasil::create([
                'uji_id'              => $uji->id,
                'asesi_id'            => $asesiId,
                'nama_peserta_publik' => $asesiId ? null : $namaPeserta,
                'percobaan_ke'        => $percobaanSebelumnya + 1,
                'waktu_mulai'         => $now,
                'status_pengerjaan'   => 'berlangsung',
                'jumlah_pelanggaran'  => 0,
            ]);
        }

        // Hitung batas waktu efektif (yang paling cepat tercapai antara durasi ujian vs jadwal waktu_selesai)
        $batasDurasi = $uji->durasi_menit > 0
            ? $hasil->waktu_mulai->copy()->addMinutes($uji->durasi_menit)
            : null;
        $batasJadwal = $uji->waktu_selesai
            ? $uji->waktu_selesai->copy()
            : null;

        $batasAkhir = null;
        if ($batasDurasi && $batasJadwal) {
            $batasAkhir = $batasDurasi->lt($batasJadwal) ? $batasDurasi : $batasJadwal;
        } else {
            $batasAkhir = $batasDurasi ?? $batasJadwal;
        }

        $sisaDetikAwal = null;
        if ($batasAkhir) {
            $sisaDetikAwal = (int) $now->diffInSeconds($batasAkhir, false);
            if ($sisaDetikAwal <= 0) {
                $totalSkorOtomatis = $this->hitungSkorOtomatis($uji, $hasil);
                $hasil->update([
                    'waktu_selesai'     => $now,
                    'skor_otomatis'     => $totalSkorOtomatis,
                    'total_skor'        => $totalSkorOtomatis,
                    'status_pengerjaan' => 'selesai',
                ]);
                session()->forget(['sba_hasil_id', 'sba_uji_id', 'sba_kode_uji', 'sba_mode', 'sba_peserta_id', 'sba_peserta_nama']);
                return redirect()->route('sba.uji.selesai.tampil', ['uji_id' => $uji->id, 'hasil_id' => $hasil->id]);
            }
        }

        // Simpan ID Hasil ke sesi
        session(['sba_hasil_id' => $hasil->id]);

        // Ambil jawaban yang sudah tersimpan sebelumnya (hanya kolom yang diperlukan)
        $jawabanTersimpan = UjiJawaban::where('uji_hasil_id', $hasil->id)
            ->get(['id', 'uji_hasil_id', 'uji_soal_id', 'jawaban', 'ragu_ragu'])
            ->keyBy('uji_soal_id');

        // Acak Soal tanpa memutasi koleksi cache asli
        $soals = $uji->acak_soal ? $uji->soals->values()->shuffle() : $uji->soals;

        return view('sba-uji.uji', compact('uji', 'namaPeserta', 'hasil', 'soals', 'jawabanTersimpan', 'sisaDetikAwal', 'batasAkhir'));
    }

    // ======================================================================
    // 3. AJAX: SIMPAN JAWABAN (MENDUKUNG BATCH & TUNGGAL TANPA QUERY BERLEBIH)
    // ======================================================================
    public function simpanJawaban(Request $request, $uji_id)
    {
        $hasilId = (int) (session('sba_hasil_id') ?? $request->input('hasil_id'));
        if ($hasilId <= 0) {
            return response()->json(['status' => 'error', 'message' => 'Sesi tidak ditemukan.'], 401);
        }

        $ujiMeta = $this->getCachedUjiMeta((int) $uji_id);
        if (!$ujiMeta) {
            return response()->json(['status' => 'error', 'message' => 'Data ujian tidak ditemukan.'], 404);
        }

        // Validasi status sesi hasil ujian secara ramping
        $hasil = UjiHasil::where('id', $hasilId)
            ->where('uji_id', $ujiMeta['id'])
            ->first(['id', 'uji_id', 'status_pengerjaan']);

        if (!$hasil || $hasil->status_pengerjaan !== 'berlangsung') {
            return response()->json(['status' => 'error', 'message' => 'Sesi ujian sudah berakhir.'], 403);
        }

        // Cek jadwal selesai dari cache metadata
        if (!empty($ujiMeta['waktu_selesai']) && now()->gt(\Carbon\Carbon::parse($ujiMeta['waktu_selesai']))) {
            return response()->json(['status' => 'expired', 'message' => 'Jadwal ujian telah berakhir.'], 403);
        }

        $validSoalMap = array_flip($ujiMeta['soal_ids']);
        $itemsToSave = [];

        // Mode 1: Batch payload (changes: [{uji_soal_id, jawaban, ragu_ragu}, ...])
        if (is_array($request->input('changes'))) {
            foreach ($request->input('changes') as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $soalId = isset($item['uji_soal_id']) ? (int) $item['uji_soal_id'] : 0;
                if ($soalId > 0 && isset($validSoalMap[$soalId])) {
                    $rawJawab = $item['jawaban'] ?? null;
                    $itemsToSave[$soalId] = [
                        'jawaban'   => is_array($rawJawab) ? json_encode($rawJawab) : $rawJawab,
                        'ragu_ragu' => !empty($item['ragu_ragu']) ? 1 : 0,
                    ];
                }
            }
        }
        // Mode 2: Single item fallback (kompatibilitas lama)
        elseif ($request->filled('uji_soal_id')) {
            $soalId = (int) $request->input('uji_soal_id');
            if ($soalId > 0 && isset($validSoalMap[$soalId])) {
                $rawJawab = $request->input('jawaban');
                $itemsToSave[$soalId] = [
                    'jawaban'   => is_array($rawJawab) ? json_encode($rawJawab) : $rawJawab,
                    'ragu_ragu' => $request->boolean('ragu_ragu') ? 1 : 0,
                ];
            }
        }

        if (empty($itemsToSave)) {
            return response()->json(['status' => 'success', 'saved_count' => 0]);
        }

        $targetSoalIds = array_keys($itemsToSave);

        DB::transaction(function () use ($hasilId, $targetSoalIds, $itemsToSave) {
            // Ambil seluruh record existing untuk soal-soal yang berubah dalam 1 kali query
            $existingRows = UjiJawaban::where('uji_hasil_id', $hasilId)
                ->whereIn('uji_soal_id', $targetSoalIds)
                ->get(['id', 'uji_hasil_id', 'uji_soal_id', 'jawaban', 'ragu_ragu'])
                ->keyBy('uji_soal_id');

            $nowTimestamp = now();
            $rowsToInsert = [];

            foreach ($itemsToSave as $soalId => $payload) {
                $existing = $existingRows->get($soalId);
                if ($existing) {
                    // Hanya jalankan UPDATE jika isi jawaban atau status ragu-ragu benar-benar berubah
                    if ((string) ($existing->jawaban ?? '') !== (string) ($payload['jawaban'] ?? '') ||
                        (int) $existing->ragu_ragu !== (int) $payload['ragu_ragu']) {
                        $existing->jawaban = $payload['jawaban'];
                        $existing->ragu_ragu = $payload['ragu_ragu'];
                        $existing->save();
                    }
                } else {
                    $rowsToInsert[] = [
                        'uji_hasil_id' => $hasilId,
                        'uji_soal_id'  => $soalId,
                        'jawaban'      => $payload['jawaban'],
                        'ragu_ragu'    => $payload['ragu_ragu'],
                        'created_at'   => $nowTimestamp,
                        'updated_at'   => $nowTimestamp,
                    ];
                }
            }

            if (!empty($rowsToInsert)) {
                UjiJawaban::insert($rowsToInsert);
            }
        });

        return response()->json([
            'status'      => 'success',
            'saved_count' => count($itemsToSave),
            'message'     => 'Jawaban tersimpan',
        ]);
    }

    /**
     * Helper Private: Smart Normalized Exact Match untuk Jawaban Isian Singkat / Esai Berkunci
     */
    private function isJawabanIsianCocok(string $jawabanSiswa, array $daftarKunci): bool
    {
        $siswaTrim = trim($jawabanSiswa);
        if ($siswaTrim === '') {
            return false;
        }

        $kunciVariants = [];
        foreach ($daftarKunci as $kItem) {
            foreach (explode('|', (string) $kItem) as $sub) {
                $clean = trim($sub);
                if ($clean !== '') {
                    $kunciVariants[] = $clean;
                }
            }
        }

        if (empty($kunciVariants)) {
            return false;
        }

        $normalizeNumber = static function (string $val): ?float {
            $cleaned = preg_replace('/\s+/u', '', trim($val));
            if ($cleaned === '') {
                return null;
            }
            if (substr_count($cleaned, ',') === 1 && substr_count($cleaned, '.') === 0) {
                $cleaned = str_replace(',', '.', $cleaned);
            }
            if (is_numeric($cleaned)) {
                return (float) $cleaned;
            }
            return null;
        };

        $normalizeText = static function (string $val): string {
            $lower = mb_strtolower(trim($val), 'UTF-8');
            $stripped = preg_replace('/^[\p{P}\p{S}\s]+|[\p{P}\p{S}\s]+$/u', '', $lower);
            return trim((string) preg_replace('/\s+/u', ' ', (string) $stripped));
        };

        $siswaNum = $normalizeNumber($siswaTrim);
        $siswaTextNorm = $normalizeText($siswaTrim);

        foreach ($kunciVariants as $kunci) {
            $kunciNum = $normalizeNumber($kunci);

            if ($kunciNum !== null) {
                if ($siswaNum !== null && abs($siswaNum - $kunciNum) < 1e-9) {
                    return true;
                }
                continue;
            }

            $kunciTextNorm = $normalizeText($kunci);
            if ($kunciTextNorm !== '' && $siswaTextNorm === $kunciTextNorm) {
                return true;
            }
        }

        return false;
    }

    /**
     * Helper Private: Hitung Skor Otomatis PG, PG Kompleks, Benar Salah, & Esai Berkunci (Isian Singkat)
     */
    private function hitungSkorOtomatis(Uji $uji, UjiHasil $hasil)
    {
        $hasil->loadMissing('jawabans');
        $totalSkorOtomatis = 0;
        $mapSoal = $uji->soals->keyBy('id');

        foreach ($hasil->jawabans as $jawabanSiswa) {
            $soal = $mapSoal->get($jawabanSiswa->uji_soal_id);
            if (!$soal) continue;

            if ($soal->tipe === 'benar_salah') {
                $pernyataanList = is_array($soal->opsi_jawaban) ? $soal->opsi_jawaban : [];
                $kunciArray = is_array($soal->kunci_jawaban) ? $soal->kunci_jawaban : [];
                $jawabanSiswaArray = is_array($jawabanSiswa->jawaban)
                    ? $jawabanSiswa->jawaban
                    : (json_decode((string) $jawabanSiswa->jawaban, true) ?? []);

                $skorItem = 0;
                foreach ($pernyataanList as $idx => $item) {
                    $kunciItem = strtolower(trim((string) ($kunciArray[$idx] ?? '')));
                    $jawabItem = strtolower(trim((string) ($jawabanSiswaArray[$idx] ?? '')));
                    $bobotItem = (float) ($item['bobot'] ?? 0);

                    if ($kunciItem !== '' && $jawabItem === $kunciItem) {
                        $skorItem += $bobotItem;
                    }
                }

                $totalSkorOtomatis += $skorItem;
                $jawabanSiswa->update(['skor_didapat' => $skorItem]);
            } elseif (in_array($soal->tipe, ['pg', 'pg_kompleks'])) {
                $kunciArray = $soal->kunci_jawaban ?? [];
                $jawabanSiswaRaw = $jawabanSiswa->jawaban;
                $skorItem = 0;

                if ($soal->tipe === 'pg_kompleks') {
                    $jawabanSiswaArray = json_decode($jawabanSiswaRaw, true) ?? [];
                    sort($kunciArray);
                    sort($jawabanSiswaArray);

                    if ($kunciArray == $jawabanSiswaArray && !empty($kunciArray)) {
                        $skorItem = $soal->bobot_nilai;
                    }
                } else {
                    if (in_array($jawabanSiswaRaw, $kunciArray)) {
                        $skorItem = $soal->bobot_nilai;
                    }
                }

                $totalSkorOtomatis += $skorItem;
                $jawabanSiswa->update(['skor_didapat' => $skorItem]);
            } elseif ($soal->tipe === 'esai') {
                $kunciArray = is_array($soal->kunci_jawaban) ? $soal->kunci_jawaban : [];
                $kunciFiltered = array_values(array_filter($kunciArray, fn($v) => trim((string) $v) !== ''));

                if (!empty($kunciFiltered)) {
                    $jawabanText = is_array($jawabanSiswa->jawaban)
                        ? (string) (reset($jawabanSiswa->jawaban) ?: '')
                        : (string) $jawabanSiswa->jawaban;

                    $skorItem = $this->isJawabanIsianCocok($jawabanText, $kunciFiltered)
                        ? (float) $soal->bobot_nilai
                        : 0;

                    $totalSkorOtomatis += $skorItem;
                    $jawabanSiswa->update(['skor_didapat' => $skorItem]);
                }
            }
        }

        return $totalSkorOtomatis;
    }

    // ======================================================================
    // 4. AJAX: CATAT PELANGGARAN (Tetap Hitung Skor yang Sudah Dikerjakan)
    // ======================================================================
    public function catatPelanggaran(Request $request, $uji_id)
    {
        $hasilId = session('sba_hasil_id') ?? $request->input('hasil_id');
        $uji = $this->getCachedUjiWithSoals((int) $uji_id) ?? Uji::with('soals')->findOrFail($uji_id);

        if ($uji->open_book) {
            return response()->json([
                'status'  => 'ignored',
                'message' => 'Mode Open Book aktif, perpindahan tab diizinkan.'
            ]);
        }

        $hasil = UjiHasil::where('id', $hasilId)->where('uji_id', $uji->id)->first();

        if (!$hasil || $hasil->status_pengerjaan !== 'berlangsung') {
            return response()->json(['status' => 'error']);
        }

        $hasil->increment('jumlah_pelanggaran');
        $pelanggaranSekarang = $hasil->jumlah_pelanggaran;

        $tipeMap = [
            'pindah_tab'                => 'Pindah tab / membuka aplikasi lain',
            'loss_focus'                => 'Kehilangan fokus jendela ujian',
            'keluar_fullscreen'         => 'Keluar dari mode layar penuh',
            'ganti_soal_non_fullscreen' => 'Berpindah soal di luar mode layar penuh',
        ];
        $tipeInput = $request->input('tipe', '');
        $keteranganTipe = $tipeMap[$tipeInput] ?? 'Pindah tab/keluar area ujian';

        $catatan = $hasil->catatan_pelanggaran . " | " . $keteranganTipe . " ke-" . $pelanggaranSekarang . " pada " . now();
        $hasil->update(['catatan_pelanggaran' => $catatan]);

        if ($pelanggaranSekarang >= $uji->toleransi_pelanggaran) {
            $skorTerkumpul = $this->hitungSkorOtomatis($uji, $hasil);

            $hasil->update([
                'status_pengerjaan' => 'gagal_pelanggaran',
                'waktu_selesai'     => now(),
                'skor_otomatis'     => $skorTerkumpul,
                'total_skor'        => $skorTerkumpul,
            ]);
            
            session()->forget(['sba_hasil_id', 'sba_uji_id', 'sba_kode_uji', 'sba_mode', 'sba_peserta_id', 'sba_peserta_nama']);

            return response()->json([
                'status'  => 'gagal',
                'message' => 'Anda telah melewati batas toleransi pelanggaran. Ujian dihentikan otomatis.'
            ]);
        }

        return response()->json([
            'status'         => 'warning',
            'sisa_toleransi' => $uji->toleransi_pelanggaran - $pelanggaranSekarang,
            'message'        => 'Peringatan! Anda terdeteksi keluar dari area ujian.'
        ]);
    }

    // ======================================================================
    // 5. FINALISASI & PENILAIAN OTOMATIS
    // ======================================================================
    public function selesaiUjian(Request $request, $uji_id)
    {
        $uji = $this->getCachedUjiWithSoals((int) $uji_id) ?? Uji::with('soals')->findOrFail($uji_id);
        $hasilId = session('sba_hasil_id') ?? $request->input('hasil_id');

        $hasil = UjiHasil::with('jawabans')
            ->where('id', $hasilId)
            ->where('uji_id', $uji->id)
            ->first();

        if (!$hasil) {
            return redirect()->route('sba.portal', ['kode' => $uji->kode_uji])
                ->with('error', 'Data sesi ujian tidak ditemukan.');
        }

        if (in_array($hasil->status_pengerjaan, ['selesai', 'final'])) {
            session()->forget(['sba_hasil_id', 'sba_uji_id', 'sba_kode_uji', 'sba_mode', 'sba_peserta_id', 'sba_peserta_nama']);
            return redirect()->route('sba.uji.selesai.tampil', ['uji_id' => $uji->id, 'hasil_id' => $hasil->id]);
        }

        if ($hasil->status_pengerjaan !== 'berlangsung') {
            return redirect()->route('sba.portal', ['kode' => $uji->kode_uji])
                ->with('error', 'Sesi ujian tidak valid atau dihentikan.');
        }

        $validSoalMap = array_flip($uji->soals->pluck('id')->map(fn($id) => (int) $id)->all());
        $finalSyncItems = [];

        // 1. Sinkronisasi snapshot/antrean jawaban terakhir dari frontend (PG, PGK, BS, Esai)
        $rawSnapshot = $request->input('jawaban_snapshot');
        if (is_string($rawSnapshot) && $rawSnapshot !== '') {
            $decodedSnapshot = json_decode($rawSnapshot, true);
            if (is_array($decodedSnapshot)) {
                foreach ($decodedSnapshot as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $sId = isset($item['uji_soal_id']) ? (int) $item['uji_soal_id'] : 0;
                    if ($sId > 0 && isset($validSoalMap[$sId])) {
                        $rawJawab = $item['jawaban'] ?? null;
                        $finalSyncItems[$sId] = [
                            'jawaban'   => is_array($rawJawab) ? json_encode($rawJawab) : $rawJawab,
                            'ragu_ragu' => !empty($item['ragu_ragu']) ? 1 : 0,
                        ];
                    }
                }
            }
        }

        // 2. Kompatibilitas fallback jawaban_esai
        $jawabanEsaiMap = $request->input('jawaban_esai', []);
        if (is_array($jawabanEsaiMap)) {
            foreach ($jawabanEsaiMap as $soalIdKey => $teksEsai) {
                $soalIdInt = (int) $soalIdKey;
                if (isset($validSoalMap[$soalIdInt]) && !isset($finalSyncItems[$soalIdInt])) {
                    $finalSyncItems[$soalIdInt] = [
                        'jawaban'   => $teksEsai,
                        'ragu_ragu' => null,
                    ];
                }
            }
        }

        if (!empty($finalSyncItems)) {
            $existingMap = $hasil->jawabans->keyBy('uji_soal_id');
            foreach ($finalSyncItems as $soalIdInt => $syncData) {
                $existing = $existingMap->get($soalIdInt);
                if ($existing) {
                    $updateFields = ['jawaban' => $syncData['jawaban']];
                    if ($syncData['ragu_ragu'] !== null) {
                        $updateFields['ragu_ragu'] = $syncData['ragu_ragu'];
                    }
                    $existing->update($updateFields);
                } else {
                    UjiJawaban::create([
                        'uji_hasil_id' => $hasil->id,
                        'uji_soal_id'  => $soalIdInt,
                        'jawaban'      => $syncData['jawaban'],
                        'ragu_ragu'    => $syncData['ragu_ragu'] ?? 0,
                    ]);
                }
            }
            $hasil->load('jawabans');
        }

        $totalSkorOtomatis = $this->hitungSkorOtomatis($uji, $hasil);

        $hasil->update([
            'waktu_selesai'     => now(),
            'skor_otomatis'     => $totalSkorOtomatis,
            'total_skor'        => $totalSkorOtomatis,
            'status_pengerjaan' => 'selesai'
        ]);

        session()->forget(['sba_hasil_id', 'sba_uji_id', 'sba_kode_uji', 'sba_mode', 'sba_peserta_id', 'sba_peserta_nama']);

        return redirect()->route('sba.uji.selesai.tampil', ['uji_id' => $uji->id, 'hasil_id' => $hasil->id]);
    }

    public function tampilkanHasil($uji_id, $hasil_id)
    {
        $uji = $this->getCachedUjiWithSoals((int) $uji_id) ?? Uji::with('soals')->findOrFail($uji_id);
        $hasil = UjiHasil::where('id', $hasil_id)->where('uji_id', $uji->id)->firstOrFail();
        $butuhPenilaianManual = $uji->butuhPenilaianManual();

        return view('sba-uji.selesai', compact('uji', 'hasil', 'butuhPenilaianManual'));
    }
}