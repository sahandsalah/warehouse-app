<x-layouts.app :title="$transaction ? __('transactions.edit_title', ['reference' => $transaction->reference ?? __('transactions.draft_no_ref')]) : __('screens.new_transaction')">
    <livewire:transaction-form :transaction="$transaction" />
</x-layouts.app>
