@use('App\Reports\ReportService')
{{-- PDF body (rendered by mPDF). Simple HTML/CSS only: mPDF supports a subset of CSS. --}}
<html dir="{{ $rtl ? 'rtl' : 'ltr' }}" lang="{{ app()->getLocale() }}">
<head>
    <style>
        body { font-family: vazirmatn; font-size: 9pt; color: #0f172a; }
        h1 { font-size: 15pt; margin: 0 0 2pt 0; color: #115e59; }
        h2 { font-size: 12pt; margin: 14pt 0 4pt 0; }
        .period { color: #475569; margin-bottom: 8pt; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #e2e8f0; font-weight: bold; padding: 4pt; border: 0.5pt solid #94a3b8; text-align: {{ $rtl ? 'right' : 'left' }}; }
        td { padding: 3pt 4pt; border: 0.5pt solid #cbd5e1; text-align: {{ $rtl ? 'right' : 'left' }}; }
        td.num, th.num { text-align: center; }
        tr.zebra td { background: #f8fafc; }
        .empty { color: #64748b; padding: 8pt 0; }
    </style>
</head>
<body>
    <h1>{{ $report->title }}</h1>
    <div class="period">{{ $report->period }}</div>

    @if (empty($report->rows))
        <div class="empty">{{ __('reports.no_rows') }}</div>
    @else
        <table>
            <thead>
                <tr>
                    @foreach ($report->columns as $key => $label)
                        <th @class(['num' => in_array($key, $report->numeric, true)])>{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($report->rows as $i => $row)
                    <tr @class(['zebra' => $i % 2 === 1])>
                        @foreach (array_keys($report->columns) as $key)
                            <td @class(['num' => in_array($key, $report->numeric, true)])>{{ ReportService::display($row[$key] ?? '') }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($report->matrix && ! empty($report->matrix['rows']))
        <h2>{{ $report->matrix['title'] }}</h2>
        <table>
            <thead>
                <tr>
                    @foreach ($report->matrix['columns'] as $key => $label)
                        <th @class(['num' => $key !== 'item'])>{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($report->matrix['rows'] as $i => $row)
                    <tr @class(['zebra' => $i % 2 === 1])>
                        @foreach (array_keys($report->matrix['columns']) as $key)
                            @php $v = $row[$key] ?? ''; @endphp
                            <td @class(['num' => $key !== 'item'])>{{ $key !== 'item' && (float) $v == 0.0 ? '·' : ReportService::display($v) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
