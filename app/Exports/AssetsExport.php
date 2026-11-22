<?php

namespace App\Exports;

use App\Models\Asset;
use App\Support\SpreadsheetSanitizer;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AssetsExport implements FromQuery, WithColumnWidths, WithCustomStartCell, WithEvents, WithHeadings, WithMapping, WithStyles, WithTitle
{
    private const HEADING_ROW = 2;

    private const FIRST_DATA_ROW = 3;

    private int $rowNumber = 0;

    /** @var array<int, string> */
    private array $rowConditions = [];

    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(private readonly array $filters = []) {}

    public function startCell(): string
    {
        return 'A2';
    }

    public function query(): Builder
    {
        return Asset::query()->with('category')->filter($this->filters)->orderBy('asset_code');
    }

    public function title(): string
    {
        return 'Inventaris Aset Tetap';
    }

    public function headings(): array
    {
        return [
            'No',
            'Kode Aset',
            'Nama Barang',
            'Kategori',
            'Merk / Spesifikasi',
            'Lokasi Penempatan',
            'Kondisi',
            'Tanggal Perolehan',
            'Umur Aset',
            'Status Usulan',
            'Nilai Perolehan (Rp)',
            'Catatan',
        ];
    }

    public function map(mixed $row): array
    {
        /** @var Asset $row */
        $this->rowNumber++;
        $this->rowConditions[] = $row->condition_status;

        $ageStr = '-';
        $statusUsulan = 'Aktif';
        if ($row->acquisition_date) {
            $diffY = max(0, (int) $row->acquisition_date->diffInYears(now(), false));
            $ageStr = $diffY.' Tahun';
            if ($diffY >= 5) {
                $statusUsulan = 'Siap Lelang / Jual (≥ 5 Th)';
            }
        }

        return [
            $this->rowNumber,
            SpreadsheetSanitizer::cell($row->asset_code),
            SpreadsheetSanitizer::cell($row->name),
            SpreadsheetSanitizer::cell($row->category?->name ?? '-'),
            SpreadsheetSanitizer::cell($row->brand_spec ?: '-'),
            SpreadsheetSanitizer::cell($row->location),
            SpreadsheetSanitizer::cell($row->status_label),
            $row->acquisition_date?->format('d-m-Y') ?? '-',
            $ageStr,
            $statusUsulan,
            $row->acquisition_value !== null ? (float) $row->acquisition_value : null,
            SpreadsheetSanitizer::cell($row->notes ?: '-'),
        ];
    }

    /**
     * @return array<int|string, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        $border = [
            'allBorders' => [
                'top' => ['borderStyle' => Border::BORDER_THIN, 'argb' => 'FFCBD5E1'],
                'bottom' => ['borderStyle' => Border::BORDER_THIN, 'argb' => 'FFCBD5E1'],
                'left' => ['borderStyle' => Border::BORDER_THIN, 'argb' => 'FFCBD5E1'],
                'right' => ['borderStyle' => Border::BORDER_THIN, 'argb' => 'FFCBD5E1'],
            ],
        ];

        return [
            1 => [
                'font' => ['bold' => true, 'size' => 14],
                'alignment' => ['horizontal' => 'center', 'vertical' => 'center'],
            ],
            self::HEADING_ROW => [
                'font' => ['bold' => true, 'size' => 10, 'color' => ['argb' => Color::COLOR_WHITE]],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FF1D4ED8'],
                ],
                'alignment' => [
                    'horizontal' => 'center',
                    'vertical' => 'center',
                    'wrapText' => true,
                ],
                'borders' => $border['allBorders'],
            ],
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,
            'B' => 24,
            'C' => 30,
            'D' => 20,
            'E' => 24,
            'F' => 20,
            'G' => 15,
            'H' => 17,
            'I' => 14,
            'J' => 26,
            'K' => 20,
            'L' => 28,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $widths = $this->columnWidths();

                foreach ($widths as $letter => $width) {
                    $sheet->getColumnDimension($letter)->setAutoSize(false);
                    $sheet->getColumnDimension($letter)->setWidth($width);
                }

                $lastColumn = 'L';
                $sheet->setCellValue('A1', 'REKAPITULASI INVENTARIS ASET TETAP');
                $sheet->mergeCells("A1:{$lastColumn}1");
                $sheet->getStyle("A1:{$lastColumn}1")
                    ->getAlignment()
                    ->setHorizontal('center')
                    ->setVertical('center');
                $sheet->getRowDimension(1)->setRowHeight(26);
                $sheet->getRowDimension(self::HEADING_ROW)->setRowHeight(30);

                $conditionColors = [
                    'baik' => 'FF047857',
                    'servis' => 'FFB45309',
                    'rusak' => 'FFB91C1C',
                ];

                foreach ($this->rowConditions as $i => $conditionStatus) {
                    $row = self::FIRST_DATA_ROW + $i;

                    $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal('center');
                    $sheet->getStyle("H{$row}")->getAlignment()->setHorizontal('center');
                    $sheet->getStyle("K{$row}")
                        ->getNumberFormat()
                        ->setFormatCode('#,##0');
                    $sheet->getStyle("G{$row}")
                        ->getFont()
                        ->setBold(true)
                        ->getColor()->setARGB($conditionColors[$conditionStatus] ?? 'FF334155');
                }

                if ($this->rowConditions !== []) {
                    $lastRow = self::FIRST_DATA_ROW + count($this->rowConditions) - 1;
                    $sheet->getStyle("A3:{$lastColumn}{$lastRow}")
                        ->getBorders()
                        ->getAllBorders()
                        ->setBorderStyle(Border::BORDER_THIN)
                        ->getColor()
                        ->setARGB('FFCBD5E1');
                }

                $sheet->freezePane('A'.self::FIRST_DATA_ROW);
            },
        ];
    }
}
