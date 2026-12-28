<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RatePremiumChange;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Admin -> Rate staff: the people (about five) who update the daily rate premiums from their phones. Each has their own
 * sign-in, which opens only the phone page (Quick rates), never the rest of the admin. The owner adds, pauses, gives a new
 * password to, or removes them here; every change they make is in the premium history under their name.
 */
class RateStaffController extends Controller
{
    public function index(): View
    {
        $staff = User::where('role', 'rates')->orderBy('name')->get();
        $last = \App\Models\RateAudit::selectRaw('user_id, max(id) as last_id, count(*) as lines')->whereIn('user_id', $staff->pluck('id'))->groupBy('user_id')->get()->keyBy('user_id');
        $lastAt = \App\Models\RateAudit::whereIn('id', $last->pluck('last_id'))->get()->keyBy('user_id');

        return view('admin.rate-staff', ['staff' => $staff, 'last' => $last, 'lastAt' => $lastAt]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['required', 'string', 'min:8', 'max:100'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in(array_keys(User::RATE_PERMISSIONS))],
        ]);

        // A new person can only see the rates until the owner ticks more: nobody gets full access automatically.
        $permissions = array_values(array_unique(array_merge(['view'], $data['permissions'] ?? [])));
        unset($data['permissions']);
        User::create($data + ['role' => 'rates', 'rate_permissions' => $permissions]);

        return back()->with('success', $data['name'].' can now sign in at the login page and will land on the phone page. Give them the email and password you just set.');
    }

    /** What this person may change in Live Rates & Bar Pricing. Checked again on the server for every save. */
    public function permissions(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isRateStaff(), 404);
        $data = $request->validate(['permissions' => ['nullable', 'array'], 'permissions.*' => ['string', Rule::in(array_keys(User::RATE_PERMISSIONS))]]);
        $user->forceFill(['rate_permissions' => array_values(array_unique(array_merge(['view'], $data['permissions'] ?? [])))])->save();

        return back()->with('success', 'Permissions saved for '.$user->name.'.');
    }

    public function toggle(User $user): RedirectResponse
    {
        abort_unless($user->isRateStaff(), 404);
        $user->update(['is_blocked' => ! $user->is_blocked]);

        return back()->with('success', $user->is_blocked ? $user->name.' is paused and cannot sign in or update rates.' : $user->name.' can update rates again.');
    }

    public function password(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isRateStaff(), 404);
        $data = $request->validate(['password' => ['required', 'string', 'min:8', 'max:100']]);
        $user->update(['password' => $data['password']]);

        return back()->with('success', 'New password saved for '.$user->name.'.');
    }

    public function destroy(User $user): RedirectResponse
    {
        abort_unless($user->isRateStaff(), 404);
        $name = $user->name;
        $user->delete();   // their past changes stay in the history

        return back()->with('success', $name.' was removed. Their past changes stay in the history.');
    }
}
