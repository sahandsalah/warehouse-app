{{-- Status badge with colour AND text (spec section 9): Draft grey, Pending amber, Approved green, Rejected red. --}}
@props(['status'])
<span {{ $attributes->merge(['class' => 'badge '.$status->badgeClasses()]) }}>{{ $status->label() }}</span>
