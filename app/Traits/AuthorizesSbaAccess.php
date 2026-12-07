<?php

namespace App\Traits;

use App\Models\Uji;
use App\Models\UjiHasil;
use App\Models\UjiSoal;
use Illuminate\Support\Facades\DB;

trait AuthorizesSbaAccess
{
    /**
     * Validasi hak akses terhadap suatu asesmen berdasarkan permission sba.view_all
     */
    protected function authorizeUjiAccess(Uji $uji): void
    {
        if (!auth()->user()->can('sba.view_all') && (int) $uji->user_id !== (int) auth()->id()) {
            abort(403, 'Anda tidak memiliki izin untuk mengakses asesmen milik pengguna lain.');
        }
    }

    /**
     * Tutup otomatis sesi 'berlangsung' yang telah melewati batas waktu + toleransi 10 menit,
     * sekaligus menghitung skor otomatisnya.
     *
     * @param  int|null  $specificUjiId  Opsional: batasi hanya untuk 1 ujian tertentu (misal di hasilIndex)
     * @param  int       $graceMinutes   Toleransi waktu dalam menit (default: 10 menit)
     * @return int       Jumlah sesi yang berhasil ditutup otomatis
     */
    protected function closeExpiredSbaSessions(?int $specificUjiId = null, int $graceMinutes = 10): int
    {
        $user = auth()->user();
        if (!$user) {
            return 0;
        }

        $now = now();
        $canViewAll = $user->can('sba.view_all');
        $currentUserId = $user->id;

        // 1. Ambil kandidat sesi 'berlangsung' yang berpotensi kedaluwarsa (ringan, hanya ID)
        $kandidatIds = UjiHasil::query()
            ->join('ujis', 'uji_hasils.uji_id', '=', 'ujis.id')
            ->where('uji_hasils.status_pengerjaan', 'berlangsung')
            ->when($specificUjiId !== null, fn($q) => $q->where('ujis.id', $specificUjiId))
            ->when(!$canViewAll, fn($q) => $q->where('ujis.user_id', $currentUserId))
            ->where(function ($q) use ($now, $graceMinutes) {
                // Kondisi A: Ujian sudah berstatus closed
                $q->where('ujis.status', 'closed')
                  // Kondisi B: Jadwal waktu_selesai ujian + toleransi 10 menit sudah lewat
                  ->orWhere(function ($sub) use ($now, $graceMinutes) {
                      $sub->whereNotNull('ujis.waktu_selesai')
                          ->whereRaw("DATE_ADD(ujis.waktu_selesai, INTERVAL ? MINUTE) <= ?", [$graceMinutes, $now]);
                  })
                  // Kondisi C: Waktu mulai peserta + durasi_menit + toleransi 10 menit sudah lewat
                  ->orWhere(function ($sub) use ($now, $graceMinutes) {
                      $sub->where('ujis.durasi_menit', '>', 0)
                          ->whereNotNull('uji_hasils.waktu_mulai')
                          ->whereRaw("DATE_ADD(uji_hasils.waktu_mulai, INTERVAL (ujis.durasi_menit + ?) MINUTE) <= ?", [$graceMinutes, $now]);
                  });
            })
            ->pluck('uji_hasils.id');

        if ($kandidatIds->isEmpty()) {
            return 0;
        }

        $closedCount = 0;

        foreach ($kandidatIds as $hasilId) {
            DB::transaction(function () use ($hasilId, $now, $graceMinutes, &$closedCount) {
                $hasil = UjiHasil::with(['uji.soals', 'jawabans'])
                    ->where('id', $hasilId)
                    ->lockForUpdate()
                    ->first();

                // Pastikan belum ditutup oleh proses lain / peserta
                if (!$hasil || $hasil->status_pengerjaan !== 'berlangsung' || !$hasil->uji) {
                    return;
                }

                $uji = $hasil->uji;

                // Hitung batas akhir efektif (termasuk toleransi 10 menit)
                $batasDurasi = ($uji->durasi_menit > 0 && $hasil->waktu_mulai)
                    ? $hasil->waktu_mulai->copy()->addMinutes((int) $uji->durasi_menit + $graceMinutes)
                    : null;

                $batasJadwal = $uji->waktu_selesai
                    ? $uji->waktu_selesai->copy()->addMinutes($graceMinutes)
                    : null;

                $batasEfektif = null;
                if ($batasDurasi && $batasJadwal) {
                    $batasEfektif = $batasDurasi->lt($batasJadwal) ? $batasDurasi : $batasJadwal;
                } else {
                    $batasEfektif = $batasDurasi ?? $batasJadwal;
                }

                $isExpiredByStatus = ($uji->status === 'closed');
                $isExpiredByTime   = ($batasEfektif !== null && $now->gte($batasEfektif));

                if (!$isExpiredByStatus && !$isExpiredByTime) {
                    return;
                }

                // Hitung skor otomatis
                $totalSkorOtomatis = $this->hitungSkorOtomatisLazy($uji->soals, $hasil->jawabans);

                // Catat waktu_selesai sesuai batas efektif (atau $now jika lebih awal)
                $waktuSelesaiTercatat = ($batasEfektif && $batasEfektif->lt($now))
                    ? $batasEfektif
                    : $now;

                $catatanLama = trim((string) ($hasil->catatan_pelanggaran ?? ''));
                $catatanBaru = ($catatanLama !== '' ? $catatanLama . ' | ' : '')
                    . 'Sesi ditutup otomatis oleh sistem (batas waktu + toleransi ' . $graceMinutes . ' menit terlewati) pada ' . $now->format('d/m/Y H:i:s');

                $hasil->update([
                    'waktu_selesai'       => $waktuSelesaiTercatat,
                    'skor_otomatis'       => $totalSkorOtomatis,
                    'total_skor'          => $totalSkorOtomatis,
                    'status_pengerjaan'   => 'selesai',
                    'catatan_pelanggaran' => $catatanBaru,
                ]);

                $closedCount++;
            });
        }

        return $closedCount;
    }

    /**
     * Kalkulasi skor otomatis untuk PG, PG Kompleks, Benar/Salah, dan Isian Singkat/Esai Berkunci
     */
    private function hitungSkorOtomatisLazy($soals, $jawabans): float
    {
        $mapSoal = $soals->keyBy('id');
        $totalSkor = 0.0;

        foreach ($jawabans as $jawaban) {
            /** @var UjiSoal|null $soal */
            $soal = $mapSoal->get($jawaban->uji_soal_id);
            if (!$soal) {
                continue;
            }

            $kunciArray = is_array($soal->kunci_jawaban) ? $soal->kunci_jawaban : [];
            $bobotTarget = (float) $soal->bobot_nilai;

            // 1. Benar / Salah
            if ($soal->tipe === 'benar_salah') {
                if ($jawaban->jawaban === null || $jawaban->jawaban === '') {
                    continue;
                }

                $pernyataanList = is_array($soal->opsi_jawaban) ? $soal->opsi_jawaban : [];
                $jawabanArr = is_array($jawaban->jawaban)
                    ? $jawaban->jawaban
                    : (json_decode((string) $jawaban->jawaban, true) ?? []);

                $totalBobotJson = 0.0;
                foreach ($pernyataanList as $item) {
                    $totalBobotJson += (float) ($item['bobot'] ?? 0);
                }

                $faktorSkala = ($totalBobotJson > 0 && $bobotTarget > 0)
                    ? ($bobotTarget / $totalBobotJson)
                    : 1.0;

                $skorItem = 0.0;
                $jmlPernyataan = count($pernyataanList);

                foreach ($pernyataanList as $idx => $item) {
                    $kunciItem = strtolower(trim((string) ($kunciArray[$idx] ?? ($item['kunci'] ?? ''))));
                    $jawabItem = strtolower(trim((string) ($jawabanArr[$idx] ?? '')));

                    $bobotItem = $totalBobotJson > 0
                        ? ((float) ($item['bobot'] ?? 0) * $faktorSkala)
                        : ($jmlPernyataan > 0 ? ($bobotTarget / $jmlPernyataan) : 0.0);

                    if ($kunciItem !== '' && $jawabItem === $kunciItem) {
                        $skorItem += $bobotItem;
                    }
                }

                $skorItem = round($skorItem, 2);
                $jawaban->update(['skor_didapat' => $skorItem]);
                $totalSkor += $skorItem;
                continue;
            }

            // Cek apakah soal manual (tanpa kunci)
            $kunciFiltered = array_values(array_filter($kunciArray, fn($v) => trim((string) $v) !== ''));
            if (empty($kunciFiltered)) {
                continue;
            }

            if ($jawaban->jawaban === null || $jawaban->jawaban === '') {
                $jawaban->update(['skor_didapat' => 0]);
                continue;
            }

            $skorItem = 0.0;

            // 2. Isian Singkat / Esai Berkunci
            if ($soal->tipe === 'esai') {
                $jawabanText = is_array($jawaban->jawaban)
                    ? (string) (reset($jawaban->jawaban) ?: '')
                    : (string) $jawaban->jawaban;

                if ($this->isIsianMatchLazy($jawabanText, $kunciFiltered)) {
                    $skorItem = $bobotTarget;
                }
            }
            // 3. PG Kompleks
            elseif ($soal->tipe === 'pg_kompleks') {
                $rawJawaban = is_array($jawaban->jawaban)
                    ? $jawaban->jawaban
                    : (json_decode((string) $jawaban->jawaban, true) ?? []);

                $siswaArr = array_values(array_unique(array_map('strval', $rawJawaban)));
                $kunciArr = array_values(array_unique(array_map('strval', $kunciFiltered)));
                sort($siswaArr);
                sort($kunciArr);

                if ($siswaArr === $kunciArr) {
                    $skorItem = $bobotTarget;
                }
            }
            // 4. PG Tunggal
            else {
                $jawabanTunggal = is_array($jawaban->jawaban)
                    ? (string) (reset($jawaban->jawaban) ?: '')
                    : trim((string) $jawaban->jawaban, "\" \t\n\r\0\x0B");

                if (in_array($jawabanTunggal, array_map('strval', $kunciFiltered), true)) {
                    $skorItem = $bobotTarget;
                }
            }

            $skorItem = round($skorItem, 2);
            $jawaban->update(['skor_didapat' => $skorItem]);
            $totalSkor += $skorItem;
        }

        return round($totalSkor, 2);
    }

    private function isIsianMatchLazy(string $jawabanSiswa, array $daftarKunci): bool
    {
        $siswaTrim = trim($jawabanSiswa);
        if ($siswaTrim === '') {
            return false;
        }

        $variants = [];
        foreach ($daftarKunci as $kItem) {
            foreach (explode('|', (string) $kItem) as $sub) {
                $clean = trim($sub);
                if ($clean !== '') {
                    $variants[] = $clean;
                }
            }
        }

        $normalizeNum = static function (string $val): ?float {
            $cleaned = preg_replace('/\s+/u', '', trim($val));
            if ($cleaned === '') return null;
            if (substr_count($cleaned, ',') === 1 && substr_count($cleaned, '.') === 0) {
                $cleaned = str_replace(',', '.', $cleaned);
            }
            return is_numeric($cleaned) ? (float) $cleaned : null;
        };

        $normalizeTxt = static function (string $val): string {
            $lower = mb_strtolower(trim($val), 'UTF-8');
            $stripped = preg_replace('/^[\p{P}\p{S}\s]+|[\p{P}\p{S}\s]+$/u', '', $lower);
            return trim((string) preg_replace('/\s+/u', ' ', (string) $stripped));
        };

        $siswaNum = $normalizeNum($siswaTrim);
        $siswaTxt = $normalizeTxt($siswaTrim);

        foreach ($variants as $kunci) {
            $kunciNum = $normalizeNum($kunci);
            if ($kunciNum !== null) {
                if ($siswaNum !== null && abs($siswaNum - $kunciNum) < 1e-9) {
                    return true;
                }
                continue;
            }
            if ($siswaTxt !== '' && $siswaTxt === $normalizeTxt($kunci)) {
                return true;
            }
        }

        return false;
    }
}