<?php

// File: app/Imports/SumatifImport.php

namespace App\Imports;

use App\Models\Siswa;
use App\Models\Sumatif;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;
use Maatwebsite\Excel\Concerns\Importable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SumatifImport implements ToCollection, WithHeadingRow, SkipsUnknownSheets
{
    use Importable;

    protected $filters;
    protected $storedCount = 0;
    protected $skippedCount = 0;
    protected $skippedReasons = [];
    protected $siswaCache;
    protected $siswaNormalizedCache;

    // 🛑 DATA MAPPING SEMESTER 🛑
    protected $semesterMap = [
        'GANJIL' => 1,
        'GENAP'  => 2,
    ];

    public function __construct(array $filters)
    {
        $this->filters = $filters;

        $students = Siswa::where('id_kelas', $filters['id_kelas'])->get();

        // Cache pencocokan persis (mempertahankan semua tanda baca seperti ', `, ., -, dll.)
        $this->siswaCache = $students->keyBy(function ($siswa) {
            return mb_strtoupper(trim((string) $siswa->nama_siswa), 'UTF-8');
        });

        // Cache cadangan jika Excel memotong tanda petik/backtick di awal sel
        $this->siswaNormalizedCache = $students->keyBy(function ($siswa) {
            return $this->normalizeNamaSiswa((string) $siswa->nama_siswa);
        });
    }

    private function normalizeNamaSiswa(string $nama): string
    {
        $clean = trim($nama);
        $clean = ltrim($clean, "'`’‘\" ");
        $clean = rtrim($clean, "'`’‘\" ");
        $clean = preg_replace('/\s+/u', ' ', $clean);

        return mb_strtoupper($clean, 'UTF-8');
    }

    public function onUnknownSheet($sheetName)
    {
        // Abaikan sheet yang tidak terduga
    }

    public function collection(Collection $rows)
    {
        $dataToStore = [];
        $filterData  = $this->filters;

        Log::info('Sumatif Import Started', [
            'filters'    => $filterData,
            'rows_count' => $rows->count(),
        ]);

        // 🛑 MAPPING SEMESTER 🛑
        $semesterString = strtoupper(trim((string) $filterData['semester']));
        $semesterInt    = $this->semesterMap[$semesterString] ?? null;

        if (is_null($semesterInt)) {
            throw new \Exception("Nilai semester ('" . $filterData['semester'] . "') tidak valid untuk database (harus Ganjil/Genap).");
        }

        foreach ($rows as $index => $row) {
            // Heading berada di baris 6, sehingga data mulai dari baris 7
            $excelRowNumber            = $index + 7;
            $excelNamaSiswa            = trim((string) ($row['nama_siswa'] ?? ''));
            $excelNilai                = trim((string) ($row['nilai_sumatif'] ?? ''));
            $excelTujuanPembelajaran   = trim((string) ($row['tujuan_pembelajaran'] ?? ''));

            // 1️⃣ ABAIKAN BARIS KOSONG SEPENUHNYA (PADDING TEMPLATE)
            if ($excelNamaSiswa === '' && $excelNilai === '' && $excelTujuanPembelajaran === '') {
                continue;
            }

            // 2️⃣ VALIDASI DASAR NAMA & NILAI DENGAN PENCATATAN ALASAN
            if ($excelNamaSiswa === '') {
                $this->skippedCount++;
                $this->skippedReasons[] = "Baris {$excelRowNumber}: Kolom Nama Siswa kosong.";
                continue;
            }

            if ($excelNilai === '') {
                $this->skippedCount++;
                $this->skippedReasons[] = "Baris {$excelRowNumber} ({$excelNamaSiswa}): Nilai sumatif belum diisi.";
                continue;
            }

            if (!is_numeric($excelNilai)) {
                $this->skippedCount++;
                $this->skippedReasons[] = "Baris {$excelRowNumber} ({$excelNamaSiswa}): Nilai '{$excelNilai}' bukan angka yang valid.";
                continue;
            }

            $nilaiInt = (int) round((float) $excelNilai);

            if ($nilaiInt < 0 || $nilaiInt > 100) {
                $this->skippedCount++;
                $this->skippedReasons[] = "Baris {$excelRowNumber} ({$excelNamaSiswa}): Nilai ({$nilaiInt}) di luar rentang 0–100.";
                continue;
            }

            // 3️⃣ VALIDASI TUJUAN PEMBELAJARAN (TANDA BACA DIJINKAN)
            if ($excelTujuanPembelajaran === '') {
                $this->skippedCount++;
                $this->skippedReasons[] = "Baris {$excelRowNumber} ({$excelNamaSiswa}): Kolom Tujuan Pembelajaran kosong.";
                continue;
            }

            // 4️⃣ COCOKKAN SISWA (EXACT + FALLBACK NORMALISASI TANDA PETIK EXCEL)
            $upperNamaSiswa = mb_strtoupper($excelNamaSiswa, 'UTF-8');
            $siswaMatch     = $this->siswaCache->get($upperNamaSiswa);

            if (!$siswaMatch) {
                $normalizedInput = $this->normalizeNamaSiswa($excelNamaSiswa);
                $siswaMatch      = $this->siswaNormalizedCache->get($normalizedInput);
            }

            if (!$siswaMatch) {
                $this->skippedCount++;
                $this->skippedReasons[] = "Baris {$excelRowNumber} ({$excelNamaSiswa}): Nama siswa tidak ditemukan pada kelas terpilih.";
                continue;
            }

            // 5️⃣ SIAPKAN DATA SIMPAN
            $dataToStore[] = [
                'id_siswa'            => $siswaMatch->id_siswa,
                'id_kelas'            => $filterData['id_kelas'],
                'id_mapel'            => $filterData['id_mapel'],
                'sumatif'             => $filterData['sumatif'],
                'tahun_ajaran'        => $filterData['tahun_ajaran'],
                'semester'            => $semesterInt,
                'nilai'               => $nilaiInt,
                'tujuan_pembelajaran' => $excelTujuanPembelajaran,
                'created_at'          => now(),
                'updated_at'          => now(),
            ];
        }

        // 6️⃣ PROSES PENYIMPANAN (UpdateOrCreate)
        DB::beginTransaction();
        try {
            $currentStoredCount = 0;
            foreach ($dataToStore as $data) {
                Sumatif::updateOrCreate(
                    [
                        'id_kelas'     => $data['id_kelas'],
                        'id_siswa'     => $data['id_siswa'],
                        'id_mapel'     => $data['id_mapel'],
                        'sumatif'      => $data['sumatif'],
                        'semester'     => $data['semester'],
                        'tahun_ajaran' => $data['tahun_ajaran'],
                    ],
                    [
                        'nilai'               => $data['nilai'],
                        'tujuan_pembelajaran' => $data['tujuan_pembelajaran'],
                    ]
                );
                $currentStoredCount++;
            }

            $this->storedCount = $currentStoredCount;
            DB::commit();

            Log::info('Import Success (Transaction Committed)', [
                'stored'  => $this->storedCount,
                'skipped' => $this->skippedCount,
                'reasons' => $this->skippedReasons,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Database Storage Failed', ['error' => $e->getMessage()]);
            throw new \Exception("Penyimpanan data ke database gagal: " . $e->getMessage());
        }
    }

    public function headingRow(): int
    {
        return 6;
    }

    public function getStoredCount(): int
    {
        return $this->storedCount;
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    public function getSkippedReasons(): array
    {
        return $this->skippedReasons;
    }
}