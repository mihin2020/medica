<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/Login', ['status' => session('status')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ], [], ['username' => 'identifiant', 'password' => 'mot de passe']);

        // L'identifiant peut être le nom d'utilisateur ou l'adresse e-mail.
        $field = filter_var($credentials['username'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $user = User::query()->where($field, $credentials['username'])->first();

        if (! $user || ! Auth::attempt([$field => $credentials['username'], 'password' => $credentials['password']], $request->boolean('remember'))) {
            throw ValidationException::withMessages(['username' => 'Identifiant ou mot de passe incorrect.']);
        }

        if (! $user->is_active) {
            Auth::logout();
            throw ValidationException::withMessages(['username' => 'Votre compte a été désactivé. Contactez l’administrateur.']);
        }

        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        AuditLog::record('auth.login', 'Connexion', $user);

        return redirect()->intended(Permissions::home($user));
    }

    public function destroy(Request $request): RedirectResponse
    {
        AuditLog::record('auth.logout', 'Déconnexion', $request->user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
