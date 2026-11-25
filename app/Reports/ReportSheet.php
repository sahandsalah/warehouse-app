<?php

namespace App\Reports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * One worksheet: title + period on top, bold header row, frozen header, right-to-left when Kurdish.
 * Numbers stay real numbers so they can be summed in Excel.
 */
class ReportSheet implements FromArray, ShouldAutoSize, WithEvents, WithHeadings, WithTitle
{
    /** @param list<array> $rows */
    public function __construct(
        private readonly string $sheetTitle,
        private readonly string $heading,
        private readonly string $period,
        private readonly array $columns,
        private readonly array $rows,
    ) {}

    public function title(): string
    {
        // Excel sheet names: max 31 characters, no []:*?/\
        return mb_substr(preg_replace('/[\[\]:*?\/\\\\]/u', ' ', $this->sheetTitle), 0, 31);
    }

    public function headings(): array
    {
        return [[$this->heading], [$this->period], [], array_values($this->columns)];
    }

    public function array(): array
    {
        return array_map(
            fn (array $row) => array_map(fn ($key) => $row[$key] ?? '', array_keys($this->columns)),
            $this->rows,
        );
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->setRightToLeft(in_array(app()->getLocale(), config('app.rtl_locales'), true));
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
                $sheet->getStyle('4:4')->getFont()->setBold(true);
                $sheet->freezePane('A5');
            },
        ];
    }
}
