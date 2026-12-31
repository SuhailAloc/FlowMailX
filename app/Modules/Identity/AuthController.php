<?php

namespace App\Modules\Identity;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);
        $key = mb_strtolower($credentials['email']) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($key, 8)) {
            throw ValidationException::withMessages([
                'email' => 'Too many sign-in attempts. Try again in a few minutes.',
            ]);
        }

        if (!Auth::attempt($credentials + ['active' => true], $request->boolean('remember'))) {
            RateLimiter::hit($key, 300);
            throw ValidationException::withMessages([
                'email' => 'The supplied sign-in details are not valid.',
            ]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        $workspace = $request->user()->workspaces()->where('status', 'active')->first();

        return $workspace
            ? redirect()->route('workspace.dashboard', $workspace)
            : redirect()->route('platform.workspaces');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function passwordForm(): View
    {
        return view('auth.password');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => $request->user()->must_change_password
                ? ['nullable', 'string']
                : ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $request->user()->update([
            'password' => $validated['password'],
            'must_change_password' => false,
        ]);
        $request->session()->regenerate();

        $workspace = $request->user()->workspaces()->where('status', 'active')->first();

        return ($workspace
            ? redirect()->route('workspace.dashboard', $workspace)
            : redirect()->route('platform.workspaces'))->with('status', 'Password updated.');
    }
}
