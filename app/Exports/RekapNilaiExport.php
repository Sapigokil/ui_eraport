<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class RekapNilaiExport implements FromArray, WithStyles, WithColumnWidths, WithEvents
{
    protected array $dataSiswa;
    protected array $meta;

    public function __construct(array $dataSiswa, array $meta)
    {
        $this->dataSiswa = array_values($dataSiswa);
        $this->meta = $meta;
    }

    public function array(): array
    {
        $rows = [];

        // Baris 1 - 5: Informasi Identitas Filter
        $rows[] = ['REKAP FINALISASI NILAI GURU'];
        $rows[] = ['Kelas', ': ' . ($this->meta['nama_kelas'] ?? '-'), '', '', 'Semester', ': ' . ($this->meta['semester'] ?? '-')];
        $rows[] = ['Mata Pelajaran', ': ' . ($this->meta['nama_mapel'] ?? '-'), '', '', 'Tahun Ajaran', ': ' . ($this->meta['tahun_ajaran'] ?? '-')];
        $rows[] = ['Guru Pengampu', ': ' . ($this->meta['nama_guru'] ?? '-')];
        $rows[] = ['']; // Wajib berisi [''] agar Maatwebsite\Excel tidak melewati baris ke-5

        // Baris 6: Header Utama (Merged Group)
        $rows[] = [
            'No',
            'Nama Siswa',
            'NISN',
            'NILAI SUMATIF',
            '',
            '',
            '',
            '',
            '',
            '',
            'NILAI PROJECT',
            '',
            'Nilai Akhir',
            'Capaian Kompetensi',
            'Status',
        ];

        // Baris 7: Sub-Header
        $rows[] = [
            '',
            '',
            '',
            'S1',
            'S2',
            'S3',
            'S4',
            'S5',
            'Rata',
            'Bobot',
            'Proj',
            'Bobot',
            '',
            '',
            '',
        ];

        // Baris 8 dst: Data Siswa
        foreach ($this->dataSiswa as $index => $s) {
            $rows[] = [
                $index + 1,
                $s->nama_siswa,
                (string) $s->nisn,
                $s->s1,
                $s->s2,
                $s->s3,
                $s->s4,
                $s->s5,
                $s->rata_s,
                $s->bobot_s_v,
                $s->nilai_p,
                $s->bobot_p_v,
                $s->nilai_akhir,
                $s->deskripsi,
                $s->is_saved ? 'TERSIMPAN' : 'DRAFT',
            ];
        }

        return $rows;
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,
            'B' => 30,
            'C' => 16,
            'D' => 8,
            'E' => 8,
            'F' => 8,
            'G' => 8,
            'H' => 8,
            'I' => 10,
            'J' => 10,
            'K' => 10,
            'L' => 10,
            'M' => 13,
            'N' => 52,
            'O' => 14,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'size' => 13],
            ],
            'A2:A4' => [
                'font' => ['bold' => true],
            ],
            'E2:E3' => [
                'font' => ['bold' => true],
            ],
            'A6:O7' => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical'   => Alignment::VERTICAL_CENTER,
                    'wrapText'   => true,
                ],
            ],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $totalRows = count($this->dataSiswa) + 7;

                // Merge Judul & Header
                $sheet->mergeCells('A1:O1');
                $sheet->mergeCells('B2:D2');
                $sheet->mergeCells('F2:O2');
                $sheet->mergeCells('B3:D3');
                $sheet->mergeCells('F3:O3');
                $sheet->mergeCells('B4:O4');

                $sheet->mergeCells('A6:A7');
                $sheet->mergeCells('B6:B7');
                $sheet->mergeCells('C6:C7');
                $sheet->mergeCells('D6:J6');
                $sheet->mergeCells('K6:L6');
                $sheet->mergeCells('M6:M7');
                $sheet->mergeCells('N6:N7');
                $sheet->mergeCells('O6:O7');

                $sheet->getRowDimension(1)->setRowHeight(24);
                $sheet->getRowDimension(6)->setRowHeight(22);
                $sheet->getRowDimension(7)->setRowHeight(22);

                // Warna Header sesuai tampilan aplikasi
                $sheet->getStyle('A6:C7')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('64748B');
                $sheet->getStyle('D6:J7')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0284C7');
                $sheet->getStyle('K6:L7')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('16A34A');
                $sheet->getStyle('M6:N7')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('4F46E5');
                $sheet->getStyle('O6:O7')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('64748B');

                if ($totalRows >= 8) {
                    // Border seluruh tabel
                    $sheet->getStyle("A6:O{$totalRows}")->applyFromArray([
                        'borders' => [
                            'allBorders' => [
                                'borderStyle' => Border::BORDER_THIN,
                                'color'       => ['rgb' => 'CBD5E1'],
                            ],
                        ],
                    ]);

                    // Alignment data siswa
                    $sheet->getStyle("A8:A{$totalRows}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("C8:M{$totalRows}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("O8:O{$totalRows}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("A8:O{$totalRows}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
                    $sheet->getStyle("N8:N{$totalRows}")->getAlignment()->setWrapText(true);

                    // Bold kolom Nilai Akhir & Rata
                    $sheet->getStyle("I8:I{$totalRows}")->getFont()->setBold(true);
                    $sheet->getStyle("M8:M{$totalRows}")->getFont()->setBold(true);
                }
            },
        ];
    }
}