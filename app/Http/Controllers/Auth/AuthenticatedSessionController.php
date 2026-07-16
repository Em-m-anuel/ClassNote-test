<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();
        $request->session()->regenerate();

        $user = auth()->user();

        // Redirection sûre par rôle (sans casser si une route n'existe pas)
        $roleToRoute = [
            1 => 'admin.dashboard',
            2 => 'enseignant.dashboard',
            3 => 'secretariat.dashboard',
            4 => 'etudiant.dashboard',
        ];

        $routeName = $roleToRoute[$user->id_role] ?? 'dashboard';

        if (\Illuminate\Support\Facades\Route::has($routeName)) {
            return redirect()->intended(route($routeName));
        }

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
