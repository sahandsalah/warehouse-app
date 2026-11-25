<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/** In-app notifications ("your transaction was approved / rejected"). Opening the list marks them read. */
class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $notifications = $user->notifications()->latest()->limit(50)->get();
        $unreadIds = $notifications->whereNull('read_at')->pluck('id')->all();

        $user->unreadNotifications()->update(['read_at' => now()]);

        return view('notifications.index', compact('notifications', 'unreadIds'));
    }
}
