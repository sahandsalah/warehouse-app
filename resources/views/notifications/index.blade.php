{{-- In-app notifications: "your transaction was approved / rejected". Text is built in the reader's language. --}}
<x-layouts.app :title="__('notifications.title')">
    @if ($notifications->isEmpty())
        <div class="card text-slate-600">{{ __('notifications.none') }}</div>
    @endif

    <ul class="space-y-2">
        @foreach ($notifications as $n)
            @php
                $d = $n->data;
                $approved = ($d['status'] ?? '') === 'approved';
            @endphp
            <li>
                <a href="{{ route('transactions.show', $d['transaction_id']) }}"
                   @class(['card block hover:border-teal-600', 'border-s-4' => true,
                           'border-s-green-600' => $approved, 'border-s-red-600' => ! $approved,
                           'bg-teal-50' => in_array($n->id, $unreadIds, true)])>
                    <p class="font-semibold">
                        {{ $approved ? __('notifications.approved', ['reference' => $d['reference']]) : __('notifications.rejected', ['reference' => $d['reference']]) }}
                    </p>
                    @if (! $approved && ! empty($d['reason']))
                        <p class="mt-1 text-sm text-red-900"><bdi>{{ $d['reason'] }}</bdi></p>
                    @endif
                    <p class="mt-1 text-xs text-slate-600" dir="ltr">{{ $n->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</p>
                </a>
            </li>
        @endforeach
    </ul>
</x-layouts.app>
