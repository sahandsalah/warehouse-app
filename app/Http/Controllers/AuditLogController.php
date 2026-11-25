<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Audit log screen (spec section 10) for Manager and Auditor: read-only, newest first,
 * filter by date range, user, action and record type. There is no edit or delete anywhere.
 */
class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $f = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'user' => ['nullable', 'integer'],
            'action' => ['nullable', 'string', 'max:40'],
            'model' => ['nullable', 'string', 'max:60'],
        ]);
        $tz = config('app.display_timezone');

        $logs = AuditLog::with('user')
            // Dates are picked in Baghdad time; the log is stored in UTC.
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', now($tz)->parse($v, $tz)->startOfDay()->utc()))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', now($tz)->parse($v, $tz)->endOfDay()->utc()))
            ->when($f['user'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($f['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($f['model'] ?? null, fn ($q, $v) => $q->where('model', $v))
            ->latest('id')
            ->simplePaginate(50)
            ->withQueryString();

        return view('audit.index', [
            'logs' => $logs,
            'filters' => $f,
            'users' => User::orderBy('name')->get(['id', 'name']),
            'actions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action'),
            'models' => AuditLog::query()->whereNotNull('model')->distinct()->orderBy('model')->pluck('model'),
        ]);
    }
}
