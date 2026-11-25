<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    /** $this->authorize('view', $model) → policy check, 403 "Not allowed" page on failure. */
    use AuthorizesRequests;
}
