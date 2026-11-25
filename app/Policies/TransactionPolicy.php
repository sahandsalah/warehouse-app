<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\TransactionStatus;
use App\Models\Transaction;
use App\Models\User;

/**
 * Who may see and change a transaction (spec section 4, Phase 0 decision #9):
 * - Inventory Controller: own transactions in any status + every approved transaction.
 * - Manager / Auditor: every transaction except drafts (a draft is not visible to the Manager).
 * - Only the creator may edit or delete, and only while Draft or Rejected.
 * Receipt photos follow the same "view" rule.
 */
class TransactionPolicy
{
    public function view(User $user, Transaction $tx): bool
    {
        if ($tx->created_by === $user->id) {
            return true;
        }
        if ($user->can(Permission::TransactionsViewAll)) {
            return $tx->status !== TransactionStatus::Draft;
        }

        return $user->can(Permission::TransactionsCreate) && $tx->status === TransactionStatus::Approved;
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::TransactionsCreate);
    }

    public function update(User $user, Transaction $tx): bool
    {
        return $user->can(Permission::TransactionsCreate)
            && $tx->created_by === $user->id
            && in_array($tx->status, [TransactionStatus::Draft, TransactionStatus::Rejected], true);
    }

    public function delete(User $user, Transaction $tx): bool
    {
        return $this->update($user, $tx);
    }
}
