<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\TransactionStatus;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Home / dashboard: counts by status and today's movements; Managers also see the approval banner.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        $query = Transaction::query();
        if (! $user->can(Permission::TransactionsViewAll)) {
            $query->where('created_by', $user->id);   // Controller: own transactions
        }
        if (! $user->can(Permission::TransactionsCreate)) {
            $query->where('status', '!=', TransactionStatus::Draft->value); // others never see drafts
        }

        $counts = (clone $query)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        // Today's movements (Baghdad date): transactions dated today that this user may see, drafts excluded.
        $today = (clone $query)->with('team')
            ->where('status', '!=', TransactionStatus::Draft->value)
            ->whereDate('transaction_date', now(config('app.display_timezone'))->toDateString())
            ->latest('id')->limit(10)->get();

        return view('home', [
            'today' => $today,
            'counts' => collect(TransactionStatus::cases())
                ->reject(fn ($s) => $s === TransactionStatus::Draft && ! $user->can(Permission::TransactionsCreate))
                ->mapWithKeys(fn ($s) => [$s->value => (int) ($counts[$s->value] ?? 0)]),
        ]);
    }
}
