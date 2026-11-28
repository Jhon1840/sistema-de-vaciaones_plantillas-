<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Services\AdminAccess;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): View
    {
        return view('settings.profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request, AdminAccess $access): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            DB::transaction(function () use ($request, $access): void {
                $access->ensureAdminRemains($access->adminRole(lock: true), $request->user(), 'email');
                $request->user()->email_verified_at = null;
                $request->user()->save();
            });
        } else {
            $request->user()->save();
        }

        return to_route('profile.edit')->with('success', __('Profile updated.'));
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request, AdminAccess $access): RedirectResponse
    {
        $user = $request->user();

        DB::transaction(function () use ($user, $access): void {
            $access->ensureAdminRemains($access->adminRole(lock: true), $user, 'password');
            if (DB::table('audit_logs')->where('actor_user_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['password' => 'No se puede eliminar una cuenta con historial de auditoría.']);
            }
            Auth::logout();
            $user->forceDelete();
        });

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
