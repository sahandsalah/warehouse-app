<?php

use App\Enums\Permission as P;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\Settings\ItemController;
use App\Http\Controllers\Settings\TeamController;
use App\Http\Controllers\Settings\UserController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\TransactionController;
use Illuminate\Support\Facades\Route;

/*
| Every permission check here is enforced on the server (spec section 4);
| hiding buttons in the views is only a convenience on top of this.
*/

Route::post('/locale/{locale}', LocaleController::class)->name('locale.switch');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/password', [PasswordController::class, 'update'])->name('password.update');

    Route::middleware('password.changed')->group(function () {
        Route::get('/', HomeController::class)->name('home');
        Route::view('/more', 'more')->name('more');
        Route::view('/profile', 'profile')->name('profile');

        // Transactions (Phase 2). The form is the Livewire component inside transactions/form.blade.php.
        Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
        Route::get('/transactions/new', [TransactionController::class, 'create'])
            ->middleware('can:'.P::TransactionsCreate)->name('transactions.create');
        Route::get('/transactions/{transaction}', [TransactionController::class, 'show'])->name('transactions.show');
        Route::get('/transactions/{transaction}/edit', [TransactionController::class, 'edit'])->name('transactions.edit');
        Route::get('/transactions/{transaction}/receipt', [TransactionController::class, 'receipt'])->name('transactions.receipt');
        Route::delete('/transactions/{transaction}', [TransactionController::class, 'destroy'])->name('transactions.destroy');

        // Approvals (Phase 3): Manager only. ApprovalService checks again (no self-approval, pending only, stock).
        Route::middleware('can:'.P::TransactionsApprove)->group(function () {
            Route::get('/approvals', [ApprovalController::class, 'index'])->name('approvals.index');
            Route::post('/approvals/{transaction}/approve', [ApprovalController::class, 'approve'])->name('approvals.approve');
            Route::post('/approvals/{transaction}/reject', [ApprovalController::class, 'reject'])->name('approvals.reject');
        });

        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');

        // Built in later phases — routes and access rules exist now.
        // Stock (Phase 4): every role.
        Route::middleware('can:'.P::StockView)->group(function () {
            Route::get('/stock', [StockController::class, 'warehouse'])->name('stock.index');
            Route::get('/stock/teams', [StockController::class, 'teams'])->name('stock.teams');
            Route::get('/stock/matrix', [StockController::class, 'matrix'])->name('stock.matrix');
            Route::get('/stock/items/{item}', [StockController::class, 'item'])->name('stock.item');
        });
        // Reports and audit log (Phase 5): Manager and Auditor.
        Route::middleware('can:'.P::ReportsView)->group(function () {
            Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
            Route::get('/reports/{report}', [ReportController::class, 'show'])->name('reports.show');
        });
        Route::get('/audit-log', [AuditLogController::class, 'index'])
            ->middleware('can:'.P::AuditView)->name('audit.index');

        // Settings: Manager only.
        Route::prefix('settings')->name('settings.')->middleware('can:'.P::SettingsManage)->group(function () {
            Route::view('/', 'settings.index')->name('index');

            Route::resource('users', UserController::class)->except(['show', 'destroy']);
            Route::put('users/{user}/password', [UserController::class, 'resetPassword'])->name('users.password');

            Route::resource('items', ItemController::class)->except(['show']);
            Route::post('items/{item}/move/{direction}', [ItemController::class, 'move'])->name('items.move');

            Route::resource('teams', TeamController::class)->except(['show']);
            Route::post('teams/{team}/move/{direction}', [TeamController::class, 'move'])->name('teams.move');
        });
    });
});
