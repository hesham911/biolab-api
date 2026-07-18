<?php

namespace App\Exports\Reports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Single-sheet Customer Maintenance & Spare Parts sheet, styled after the
 * existing Spare Parts workbook: a small title/info block, one bold header
 * row, then flat bordered data rows.
 *
 * Nothing in the data region is merged, so the sheet stays sortable and
 * filterable in Excel.
 */
class CustomerMaintenanceHistoryExport implements FromCollection, ShouldAutoSize, WithEvents, WithHeadings, WithStrictNullComparison, WithTitle
{
    private const SHEET_TITLE = 'Customer Maintenance & Spare Parts Report';

    /**
     * @param  array<int, string>  $headings
     * @param  Collection<int, array<int, mixed>>  $rows
     * @param  string|null  $branchFilter  BioLab/vendor branch name, when the
     *                                     export was scoped to one. Omitted
     *                                     entirely from the sheet when null.
     */
    public function __construct(
        private readonly array $headings,
        private readonly Collection $rows,
        private readonly string $customerName,
        private readonly string $reportPeriod,
        private readonly string $generatedAt,
        private readonly bool $rightToLeft = false,
        private readonly ?string $branchFilter = null,
    ) {}

    public function collection(): Collection
    {
        return $this->rows;
    }

    public function title(): string
    {
        return 'Maintenance & Spare Parts';
    }

    /**
     * Multi-row heading: title, info block, spacer, then the column headers.
     *
     * @return array<int, array<int, string>>
     */
    public function headings(): array
    {
        $info = [
            [self::SHEET_TITLE],
            ['Customer:', $this->customerName],
            ['Report Period:', $this->reportPeriod],
        ];

        if ($this->branchFilter !== null) {
            $info[] = ['Branch:', $this->branchFilter];
        }

        $info[] = ['Generated At:', $this->generatedAt];
        $info[] = [];
        $info[] = $this->headings;

        return $info;
    }

    /**
     * Sheet row holding the column headers — derived from the info block so
     * the optional Branch row can never desynchronise the styling.
     */
    private function headerRow(): int
    {
        return count($this->headings());
    }

    /**
     * Last row of the info block that should be bold (the label column).
     */
    private function lastInfoRow(): int
    {
        return $this->headerRow() - 2;
    }

    /**
     * @return array<string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $lastColumn = $sheet->getHighestColumn();
                $headerRow = $this->headerRow();
                $lastRow = max($headerRow, $sheet->getHighestRow());

                $sheet->setRightToLeft($this->rightToLeft);

                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
                $sheet->getStyle('A2:A'.$this->lastInfoRow())->getFont()->setBold(true);

                $sheet->getStyle("A{$headerRow}:{$lastColumn}{$headerRow}")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => '2F5496'],
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'wrapText' => true,
                    ],
                ]);

                $sheet->getStyle("A{$headerRow}:{$lastColumn}{$lastRow}")->applyFromArray([
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['rgb' => '9E9E9E'],
                        ],
                    ],
                ]);

                // Keep the column headers visible while scrolling the flat rows.
                $sheet->freezePane('A'.($headerRow + 1));
                $sheet->setAutoFilter("A{$headerRow}:{$lastColumn}{$lastRow}");
            },
        ];
    }
}
