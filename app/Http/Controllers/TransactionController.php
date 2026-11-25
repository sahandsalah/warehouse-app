<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Item;
use App\Models\Team;
use App\Models\Transaction;
use App\Models\User;
use App\Services\ReceiptImageService;
use App\Services\TransactionWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Transaction list, detail page, receipt photo and delete.
 * The form itself is the Livewire component App\Livewire\TransactionForm.
 */
class TransactionController extends Controller
{
    /**
     * Controller: "My transactions" (own, any status) — filter by status.
     * Manager/Auditor: "All transactions" (never drafts) — search by reference and filter by
     * date range, type, team, item, status and user (spec section 9).
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $viewAll = $user->can(Permission::TransactionsViewAll);

        $f = $request->validate([
            'status' => ['nullable', Rule::enum(TransactionStatus::class)],
            'q' => ['nullable', 'string', 'max:30'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'type' => ['nullable', Rule::enum(TransactionType::class)],
            'team' => ['nullable', 'integer', 'exists:teams,id'],
            'item' => ['nullable', 'integer', 'exists:items,id'],
            'user' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $status = $f['status'] ?? null;

        $query = Transaction::query()->with(['team', 'lines'])->latest('id');

        if ($viewAll) {
            $query->where('status', '!=', TransactionStatus::Draft->value);
            $query->when($f['q'] ?? null, fn ($q, $v) => $q->where('reference', 'like', '%'.trim($v).'%'))
                ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('transaction_date', '>=', $v))
                ->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('transaction_date', '<=', $v))
                ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
                ->when($f['team'] ?? null, fn ($q, $v) => $q->where('team_id', $v))
                ->when($f['item'] ?? null, fn ($q, $v) => $q->whereHas('lines', fn ($l) => $l->where('item_id', $v)))
                ->when($f['user'] ?? null, fn ($q, $v) => $q->where('created_by', $v));
        } else {
            $query->where('created_by', $user->id);
        }
        if ($status) {
            $query->where('status', $status);
        }

        return view('transactions.index', [
            'transactions' => $query->simplePaginate(20)->withQueryString(),
            'status' => $status,
            'filters' => $f,
            'viewAll' => $viewAll,
            'activeFilterCount' => count(array_filter(array_diff_key($f, ['status' => 1]))),
            'statuses' => collect(TransactionStatus::cases())
                ->reject(fn ($s) => $s === TransactionStatus::Draft && ! $user->can(Permission::TransactionsCreate)),
            'teams' => $viewAll ? Team::ordered()->get() : collect(),
            'items' => $viewAll ? Item::ordered()->get() : collect(),
            'users' => $viewAll ? User::orderBy('name')->get() : collect(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Transaction::class);

        return view('transactions.form', ['transaction' => null]);
    }

    public function edit(Transaction $transaction): View
    {
        $this->authorize('update', $transaction);

        return view('transactions.form', ['transaction' => $transaction->load('lines')]);
    }

    public function show(Transaction $transaction): View
    {
        $this->authorize('view', $transaction);
        $transaction->load(['team', 'lines.item', 'creator', 'reviewer', 'history.user']);

        return view('transactions.show', compact('transaction'));
    }

    /** Receipt photo, only for users allowed to see the transaction (spec section 10). */
    public function receipt(Transaction $transaction): StreamedResponse
    {
        $this->authorize('view', $transaction);
        $path = $transaction->receipt_image_path;
        abort_unless($path && Storage::disk(ReceiptImageService::DISK)->exists($path), 404);

        return Storage::disk(ReceiptImageService::DISK)->response($path, null, [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, Transaction $transaction, TransactionWorkflow $workflow): RedirectResponse
    {
        $this->authorize('delete', $transaction);
        $workflow->delete($request->user(), $transaction);

        return redirect()->route('transactions.index')->with('success', __('transactions.deleted'));
    }
}
