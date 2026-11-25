<?php

namespace App\Livewire;

use App\Enums\TransactionType;
use App\Enums\Unit;
use App\Models\Item;
use App\Models\Team;
use App\Models\Transaction;
use App\Services\TransactionWorkflow;
use App\Support\Quantity;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The one-screen transaction form (spec section 5).
 *
 * Quantities, search and +/- buttons run in the browser (Alpine) so tapping does not wait
 * for the network; the server is only called when the type/team changes (to load available stock),
 * on Save draft, Review and Confirm. Every rule is checked again on the server by TransactionWorkflow.
 */
class TransactionForm extends Component
{
    use WithFileUploads;

    #[Locked]
    public ?int $transactionId = null;

    public string $type = '';

    public ?string $team_id = null;

    public string $other_team_name = '';

    public string $imported_from = '';

    public string $transaction_date = '';

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    /** @var array<int|string, string> item_id => typed quantity */
    public array $quantities = [];

    /** item_id => quantity that may be taken (exports: warehouse stock, returns: team holding); null for imports */
    #[Locked]
    public ?array $available = null;

    /** 'form' or 'summary' (shown before Submit) */
    public string $step = 'form';

    public function mount(?Transaction $transaction = null): void
    {
        if ($transaction?->exists) {
            $this->authorize('update', $transaction);
            $this->transactionId = $transaction->id;
            $this->type = $transaction->type->value;
            $this->team_id = $transaction->team_id ? (string) $transaction->team_id : null;
            $this->other_team_name = (string) $transaction->other_team_name;
            $this->imported_from = (string) $transaction->imported_from;
            $this->transaction_date = $transaction->transaction_date->toDateString();
            $this->quantities = $transaction->lines->mapWithKeys(fn ($l) => [$l->item_id => Quantity::format($l->quantity)])->all();
        } else {
            $this->authorize('create', Transaction::class);
            $this->transaction_date = now(config('app.display_timezone'))->toDateString();
        }

        $this->refreshAvailable();
    }

    // ------------------------------------------------------------ conditional fields

    /** Changing the type clears and hides the fields that no longer apply (spec section 5). */
    public function updatedType(): void
    {
        $this->team_id = null;
        $this->other_team_name = '';
        $this->imported_from = '';
        $this->resetValidation();
        $this->refreshAvailable();
    }

    public function updatedTeamId(): void
    {
        if (! $this->selectedTeam()?->is_other) {
            $this->other_team_name = '';
        }
        $this->resetValidation(['team_id', 'other_team_name']);
        $this->refreshAvailable();
    }

    public function updatedOtherTeamName(): void
    {
        $this->refreshAvailable();
    }

    // ------------------------------------------------------------ actions

    public function saveDraft(TransactionWorkflow $workflow)
    {
        $this->resetErrorBag();   // old messages from an earlier Submit attempt must not stay on screen
        $tx = $workflow->saveDraft(auth()->user(), $this->input(), $this->existing());

        session()->flash('success', __('transactions.saved_draft'));

        return $this->redirectRoute('transactions.show', $tx);
    }

    /** "Submit for approval": check everything, then show the summary screen. */
    public function review(TransactionWorkflow $workflow): void
    {
        $this->resetErrorBag();
        $existing = $this->existing();
        $this->refreshAvailable();
        $workflow->validateForSubmit($this->input(), $existing);
        $this->step = 'summary';
    }

    public function back(): void
    {
        $this->step = 'form';
    }

    /** "Confirm" on the summary screen. */
    public function confirm(TransactionWorkflow $workflow)
    {
        $this->resetErrorBag();
        $tx = $workflow->submit(auth()->user(), $this->input(), $this->existing());

        session()->flash('success', __('transactions.submitted', ['reference' => $tx->reference]));

        return $this->redirectRoute('transactions.show', $tx);
    }

    public function removePhoto(): void
    {
        $this->photo = null;
    }

    // ------------------------------------------------------------ helpers

    private function existing(): ?Transaction
    {
        if (! $this->transactionId) {
            $this->authorize('create', Transaction::class);

            return null;
        }
        $tx = Transaction::with('lines')->findOrFail($this->transactionId);
        $this->authorize('update', $tx);

        return $tx;
    }

    private function input(): array
    {
        return [
            'type' => $this->type,
            'team_id' => $this->team_id,
            'other_team_name' => $this->other_team_name,
            'imported_from' => $this->imported_from,
            'transaction_date' => $this->transaction_date,
            'quantities' => $this->quantities,
            'photo' => $this->photo,
        ];
    }

    private function selectedTeam(): ?Team
    {
        return $this->team_id ? Team::find($this->team_id) : null;
    }

    private function refreshAvailable(): void
    {
        $type = TransactionType::tryFrom($this->type);
        $team = $this->selectedTeam();
        $available = app(TransactionWorkflow::class)->available($type, $team, $this->other_team_name);

        $this->available = $available?->map(fn ($q) => (float) $q)->all();
    }

    public function render(): View
    {
        $existing = $this->transactionId ? Transaction::with('lines')->find($this->transactionId) : null;
        $existingItemIds = $existing?->lines->pluck('item_id')->all() ?? [];
        $existingTeamId = $existing?->team_id;

        $items = Item::ordered()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $existingItemIds))
            ->get();

        return view('livewire.transaction-form', [
            'existing' => $existing,
            'items' => $items,
            'itemsJson' => $items->map(fn (Item $i) => [
                'id' => $i->id,
                'name' => $i->name,
                'unit' => $i->unit->value,
                'decimal' => $i->unit === Unit::Metres,
            ])->values(),
            'teams' => Team::ordered()
                ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $existingTeamId))
                ->get(),
            'selectedTeam' => $this->selectedTeam(),
            'today' => now(config('app.display_timezone'))->toDateString(),
        ]);
    }
}
