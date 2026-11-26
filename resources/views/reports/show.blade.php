@use('App\Reports\ReportService')
{{-- One report: date range, Excel/PDF download, then the rows (cards on phones, a table on wider screens). --}}
<x-layouts.app :title="$report->title">
    <form method="GET" action="{{ route('reports.show', $key) }}" class="card mb-4 grid gap-3 sm:grid-cols-3 sm:items-end">
        @unless ($pointInTime)
            <div>
                <label for="from" class="label">{{ __('transactions.date_from') }}</label>
                <input id="from" name="from" type="date" value="{{ $from }}" class="input" dir="ltr">
            </div>
        @endunless
        <div>
            <label for="to" class="label">{{ $pointInTime ? __('reports.on_date') : __('transactions.date_to') }}</label>
            <input id="to" name="to" type="date" value="{{ $to }}" class="input" dir="ltr">
        </div>
        <button type="submit" class="btn-primary">{{ __('transactions.apply_filters') }}</button>
    </form>

    <div class="mb-4 grid grid-cols-2 gap-3">
        <a href="{{ route('reports.show', [$key, 'from' => $from, 'to' => $to, 'format' => 'xlsx']) }}" class="btn-secondary">
            <x-icon name="list" class="size-5" />{{ __('reports.download_excel') }}
        </a>
        <a href="{{ route('reports.show', [$key, 'from' => $from, 'to' => $to, 'format' => 'pdf']) }}" class="btn-secondary">
            <x-icon name="clipboard" class="size-5" />{{ __('reports.download_pdf') }}
        </a>
    </div>

    <p class="text-sm text-slate-600">{{ $report->period }} · {{ __('reports.row_count', ['count' => count($report->rows)]) }}</p>
    @unless ($key === 'register')
        <x-counting-note class="mb-3" />
    @else
        <div class="mb-3"></div>
    @endunless

    @if (empty($report->rows))
        <div class="card text-slate-600">{{ __('reports.no_rows') }}</div>
    @else
        {{-- Phones: one card per row --}}
        <ul class="grid grid-cols-1 gap-2 md:hidden">
            @foreach ($report->rows as $row)
                <li class="card p-3">
                    <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
                        @foreach ($report->columns as $col => $label)
                            @continue(($row[$col] ?? '') === '' || ($row[$col] ?? null) === null)
                            <dt class="text-slate-600">{{ $label }}</dt>
                            <dd @class(['font-semibold' => in_array($col, $report->numeric, true)])><bdi>{{ ReportService::display($row[$col]) }}</bdi></dd>
                        @endforeach
                    </dl>
                </li>
            @endforeach
        </ul>

        {{-- Tablet / desktop: a table --}}
        <div class="hidden overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm md:block">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        @foreach ($report->columns as $col => $label)
                            <th scope="col" @class(['whitespace-nowrap px-3 py-2 font-semibold', 'text-center' => in_array($col, $report->numeric, true), 'text-start' => ! in_array($col, $report->numeric, true)])>{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($report->rows as $row)
                        <tr>
                            @foreach (array_keys($report->columns) as $col)
                                <td @class(['px-3 py-2', 'text-center font-semibold' => in_array($col, $report->numeric, true)])><bdi>{{ ReportService::display($row[$col] ?? '') }}</bdi></td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($report->matrix && ! empty($report->matrix['rows']))
        <h2 class="mb-2 mt-6 text-lg font-semibold">{{ $report->matrix['title'] }}</h2>
        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        @foreach ($report->matrix['columns'] as $col => $label)
                            <th scope="col" @class(['whitespace-nowrap px-3 py-2 font-semibold',
                                'sticky start-0 z-10 bg-slate-50 text-start' => $col === 'item', 'text-center' => $col !== 'item'])><bdi>{{ $label }}</bdi></th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($report->matrix['rows'] as $row)
                        <tr>
                            @foreach (array_keys($report->matrix['columns']) as $col)
                                @if ($col === 'item')
                                    <th scope="row" class="sticky start-0 z-10 max-w-40 bg-white px-3 py-2 text-start font-medium"><bdi>{{ $row['item'] }}</bdi></th>
                                @else
                                    <td @class(['px-3 py-2 text-center', 'text-slate-300' => (float) $row[$col] == 0.0, 'font-semibold' => (float) $row[$col] != 0.0]) dir="ltr">
                                        {{ (float) $row[$col] == 0.0 ? '·' : ReportService::display($row[$col]) }}
                                    </td>
                                @endif
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.app>
