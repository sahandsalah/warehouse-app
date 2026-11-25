<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Support\Reorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Manager-only team list (spec section 8). "Other" is a fixed option:
 * it cannot be renamed, moved, deactivated or deleted, and always stays last.
 * A team used in any transaction can never be deleted, only deactivated.
 */
class TeamController extends Controller
{
    public function index(): View
    {
        return view('settings.teams.index', ['teams' => Team::ordered()->get()]);
    }

    public function create(): View
    {
        return view('settings.teams.form', ['team' => new Team(['is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $last = (int) Team::where('is_other', false)->max('sort_order');
        Team::create($data + ['is_active' => true, 'sort_order' => $last + 10]);

        return redirect()->route('settings.teams.index')->with('success', __('settings.team_saved'));
    }

    public function edit(Team $team): View
    {
        abort_if($team->is_other, 403);

        return view('settings.teams.form', compact('team'));
    }

    public function update(Request $request, Team $team): RedirectResponse
    {
        abort_if($team->is_other, 403);

        $data = $this->validated($request, $team);
        $team->update($data + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('settings.teams.index')->with('success', __('settings.team_saved'));
    }

    public function destroy(Team $team): RedirectResponse
    {
        abort_if($team->is_other, 403);

        if ($team->isUsed()) {
            return back()->withErrors(['delete' => __('settings.used_cannot_delete')]);
        }
        $team->delete();

        return redirect()->route('settings.teams.index')->with('success', __('settings.team_deleted'));
    }

    public function move(Team $team, string $direction): RedirectResponse
    {
        abort_if($team->is_other, 403);
        Reorder::move($team, Team::where('is_other', false), $direction);

        return back();
    }

    private function validated(Request $request, ?Team $team): array
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);

        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('teams', 'name')->ignore($team?->id)],
        ]);
    }
}
