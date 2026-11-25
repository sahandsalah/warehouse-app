{{-- Success / error messages in plain words (spec section 9). --}}
@if (session('success'))
    <div role="status" class="mb-4 flex items-start gap-2 rounded-lg border border-green-300 bg-green-50 p-3 text-green-900">
        <x-icon name="check" class="size-6 shrink-0" />
        <span>{{ session('success') }}</span>
    </div>
@endif
@if ($errors->any())
    <div role="alert" class="mb-4 rounded-lg border border-red-300 bg-red-50 p-3 text-red-900">
        <p class="font-semibold">{{ __('app.fix_errors') }}</p>
        <ul class="mt-1 list-disc ps-5 text-sm">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
