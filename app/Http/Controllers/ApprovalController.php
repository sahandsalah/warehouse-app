<?php

namespace App\Http\Controllers;

use App\Enums\TransactionStatus;
use App\Models\Transaction;
use App\Services\ApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Manager's approval queue (spec sections 6 and 9): pending transactions, oldest first.
 * The detail page (TransactionController::show) carries the Approve / Reject buttons.
 * Routes are limited to the transactions.approve permission; ApprovalService checks everything again.
 */
class ApprovalController extends Controller
{
    public function index(): View
    {
        $pending = Transaction::with(['team', 'lines', 'creator'])
            ->where('status', TransactionStatus::Pending->value)
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->get();

        return view('approvals.index', compact('pending'));
    }

    public function approve(Request $request, Transaction $transaction, ApprovalService $approvals): RedirectResponse
    {
        $approvals->approve($request->user(), $transaction);

        return $this->next($transaction, __('approvals.approved', ['reference' => $transaction->reference]));
    }

    public function reject(Request $request, Transaction $transaction, ApprovalService $approvals): RedirectResponse
    {
        $approvals->reject($request->user(), $transaction, (string) $request->input('reason'));

        return $this->next($transaction, __('approvals.rejected', ['reference' => $transaction->reference]));
    }

    /** After a review, go straight to the next oldest pending transaction (or back to the empty queue). */
    private function next(Transaction $done, string $message): RedirectResponse
    {
        $next = Transaction::where('status', TransactionStatus::Pending->value)
            ->whereKeyNot($done->id)
            ->where('created_by', '!=', auth()->id())
            ->orderBy('submitted_at')->orderBy('id')
            ->first();

        return ($next ? redirect()->route('transactions.show', $next) : redirect()->route('approvals.index'))
            ->with('success', $message);
    }
}
