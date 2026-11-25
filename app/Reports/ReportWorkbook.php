<?php

namespace App\Reports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Excel file for a report: the main table, plus the items × teams matrix on a second sheet when present. */
class ReportWorkbook implements WithMultipleSheets
{
    public function __construct(private readonly Report $report) {}

    public function sheets(): array
    {
        $r = $this->report;
        $sheets = [new ReportSheet($r->title, $r->title, $r->period, $r->columns, $r->rows)];

        if ($r->matrix) {
            $sheets[] = new ReportSheet($r->matrix['title'], $r->title.' — '.$r->matrix['title'], $r->period, $r->matrix['columns'], $r->matrix['rows']);
        }

        return $sheets;
    }
}
