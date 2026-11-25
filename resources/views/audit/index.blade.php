{{-- Audit log (spec section 10): read-only. Who, when, what changed (old → new), IP address. --}}
@php $tz = config('app.display_timezone'); $active = count(array_filter($filters)); @endphp
<x-layouts.app :title="__('screens.audit_log')">
    <details class="card mb-4" @if ($active) open @endif>
        <summary class="flex min-h-11 cursor-pointer items-center font-semibold">
            {{ __('transactions.filters') }}@if ($active) ({{ $active }})@endif
        </summary>
        <form method="GET" action="{{ route('audit.index') }}" class="mt-3 grid gap-3 sm:grid-cols-2">
            <div>
                <label for="from" class="label">{{ __('transactions.date_from') }}</label>
                <input id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}" class="input" dir="ltr">
            </div>
            <div>
                <label for="to" class="label">{{ __('transactions.date_to') }}</label>
                <input id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}" class="input" dir="ltr">
            </div>
            <div>
                <label for="user" class="label">{{ __('audit.user') }}</label>
                <select id="user" name="user" class="input">
                    <option value="">{{ __('transactions.any') }}</option>
                    @foreach ($users as $u)
                        <option value="{{ $u->id }}" @selected((string) ($filters['user'] ?? '') === (string) $u->id)>{{ $u->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="action" class="label">{{ __('audit.action') }}</label>
                <select id="action" name="action" class="input">
                    <option value="">{{ __('transactions.any') }}</option>
                    @foreach ($actions as $a)
                        <option value="{{ $a }}" @selected(($filters['action'] ?? '') === $a)>{{ __('audit.actions.'.$a) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="model" class="label">{{ __('audit.record') }}</label>
                <select id="model" name="model" class="input">
                    <option value="">{{ __('transactions.any') }}</option>
                    @foreach ($models as $m)
                        <option value="{{ $m }}" @selected(($filters['model'] ?? '') === $m)>{{ __('audit.models.'.$m) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3 sm:col-span-2">
                <button type="submit" class="btn-primary">{{ __('transactions.apply_filters') }}</button>
                <a href="{{ route('audit.index') }}" class="btn-secondary">{{ __('transactions.clear_filters') }}</a>
            </div>
        </form>
    </details>

    <p class="mb-3 text-sm text-slate-600">{{ __('audit.read_only') }}</p>

    @if ($logs->isEmpty())
        <div class="card text-slate-600">{{ __('audit.none') }}</div>
    @endif

    <ul class="grid grid-cols-1 gap-2">
        @foreach ($logs as $log)
            @php $keys = array_unique(array_merge(array_keys($log->old_values ?? []), array_keys($log->new_values ?? []))); @endphp
            <li class="card p-3" data-testid="audit-{{ $log->id }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-semibold">{{ __('audit.actions.'.$log->action) }}
                        @if ($log->model)
                            · {{ __('audit.models.'.$log->model) }} <span dir="ltr">#{{ $log->model_id }}</span>
                        @endif
                    </span>
                    <span class="text-xs text-slate-600" dir="ltr">{{ $log->created_at->timezone($tz)->format('Y-m-d H:i:s') }}</span>
                </div>
                <p class="text-sm text-slate-700">
                    {{ $log->user?->name ?? __('audit.system') }}
                    @if ($log->ip) · <span dir="ltr">{{ $log->ip }}</span> @endif
                </p>
                @if ($keys)
                    <details class="mt-1 text-sm">
                        <summary class="min-h-11 cursor-pointer py-2 text-teal-800">{{ __('audit.show_changes', ['count' => count($keys)]) }}</summary>
                        <dl class="grid grid-cols-1 gap-1">
                            @foreach ($keys as $k)
                                @php
                                    $old = $log->old_values[$k] ?? null;
                                    $new = $log->new_values[$k] ?? null;
                                    $fmt = fn ($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (is_bool($v) ? ($v ? 'true' : 'false') : (string) ($v ?? '—'));
                                @endphp
                                <div class="rounded bg-slate-50 p-2">
                                    <dt class="font-mono text-xs text-slate-600" dir="ltr">{{ $k }}</dt>
                                    <dd class="break-words" dir="auto">
                                        @if ($log->old_values !== null && array_key_exists($k, $log->old_values))
                                            <span class="text-red-800 line-through">{{ $fmt($old) }}</span> →
                                        @endif
                                        <span class="text-green-900">{{ $fmt($new) }}</span>
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </details>
                @endif
            </li>
        @endforeach
    </ul>

    <div class="mt-4">{{ $logs->links('pagination::simple-tailwind') }}</div>
</x-layouts.app>
