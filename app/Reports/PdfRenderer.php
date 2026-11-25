<?php

namespace App\Reports;

use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;

/**
 * PDF export with mPDF. mPDF (unlike dompdf) joins Arabic-script letters correctly,
 * so Kurdish reports print properly. Uses the bundled Vazirmatn TTF (resources/fonts/pdf).
 */
class PdfRenderer
{
    public function render(Report $report): string
    {
        $rtl = in_array(app()->getLocale(), config('app.rtl_locales'), true);
        $tmp = storage_path('app/mpdf');
        if (! is_dir($tmp)) {
            mkdir($tmp, 0775, true);
        }

        $defaultFonts = (new FontVariables)->getDefaults();
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4-L',                       // landscape: reports are wide
            'tempDir' => $tmp,
            'fontDir' => array_merge((new ConfigVariables)->getDefaults()['fontDir'], [resource_path('fonts/pdf')]),
            'fontdata' => $defaultFonts['fontdata'] + [
                'vazirmatn' => [
                    'R' => 'Vazirmatn-Regular.ttf',
                    'B' => 'Vazirmatn-Bold.ttf',
                    'useOTL' => 0xFF,                 // OpenType layout: joins Arabic-script letters
                    'useKashida' => 75,
                ],
            ],
            'default_font' => 'vazirmatn',
            'directionality' => $rtl ? 'rtl' : 'ltr',
            'margin_top' => 12, 'margin_bottom' => 14, 'margin_left' => 10, 'margin_right' => 10,
        ]);
        $mpdf->SetTitle($report->title);
        $mpdf->SetFooter(__('app.name').' · '.now(config('app.display_timezone'))->format('Y-m-d H:i').'||{PAGENO} / {nbpg}');
        $mpdf->WriteHTML(view('reports.pdf', ['report' => $report, 'rtl' => $rtl])->render());

        return $mpdf->Output('', 'S');
    }
}
