<?php

namespace App\Reports;

/**
 * One finished report, already in the reader's language and with display-ready values,
 * so the screen, the Excel file and the PDF show exactly the same numbers.
 */
final class Report
{
    /**
     * @param  array<string, string>  $columns  key => column title
     * @param  list<array<string, string|int|float|null>>  $rows
     * @param  list<string>  $numeric  column keys that hold numbers (right-aligned, numeric cells in Excel)
     * @param  array<string, string|int|float>|null  $totals  a totals row (same keys as columns)
     * @param  array{title: string, columns: array<string,string>, rows: list<array>}|null  $matrix  optional second table
     */
    public function __construct(
        public readonly string $key,
        public readonly string $title,
        public readonly string $period,
        public readonly array $columns,
        public readonly array $rows,
        public readonly array $numeric = [],
        public readonly ?array $totals = null,
        public readonly ?array $matrix = null,
    ) {}

    public function fileName(string $extension): string
    {
        return 'warehouse-'.$this->key.'-'.now(config('app.display_timezone'))->format('Ymd-His').'.'.$extension;
    }
}
