<?php

namespace App\Http\Controllers;

use App\Reports\PdfRenderer;
use App\Reports\ReportService;
use App\Reports\ReportWorkbook;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reports (spec section 10) for Manager and Auditor (route permission reports.view).
 * Each report has a date range and can be downloaded as Excel or PDF; downloads are audit-logged.
 */
class ReportController extends Controller
{
    public function index(): View
    {
        return view('reports.index', ['keys' => ReportService::available()]);
    }

    public function show(Request $request, string $report, ReportService $reports, PdfRenderer $pdf): View|Response
    {
        abort_unless(in_array($report, ReportService::available(), true), 404);

        $today = now(config('app.display_timezone'))->toDateString();
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'format' => ['nullable', Rule::in(['xlsx', 'pdf'])],
        ]);
        $from = $data['from'] ?? now(config('app.display_timezone'))->startOfMonth()->toDateString();
        $to = $data['to'] ?? $today;

        $built = $reports->build($report, $from, $to);

        if ($format = $data['format'] ?? null) {
            AuditLogger::record('report_exported', null, null, ['report' => $report, 'format' => $format, 'from' => $from, 'to' => $to]);

            return $format === 'xlsx'
                ? Excel::download(new ReportWorkbook($built), $built->fileName('xlsx'))
                : response($pdf->render($built), 200, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'attachment; filename="'.$built->fileName('pdf').'"',
                ]);
        }

        return view('reports.show', [
            'report' => $built,
            'key' => $report,
            'from' => $from,
            'to' => $to,
            'pointInTime' => in_array($report, ['stock_on_date', 'team_holdings'], true),
        ]);
    }
}
