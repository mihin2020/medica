<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $password = $data['password'] ?? null;
        $generated = ! $password;
        $password ??= $this->temporaryPassword();

        $user = User::create([...$data, 'password' => $password, 'is_active' => true]);
        AuditLog::record('user.created', "Compte {$user->username} créé ({$user->role->label()})", $user);

        return back()->with('success', $generated
            ? "Compte créé. Mot de passe provisoire à transmettre à {$user->name} : {$password}"
            : "Compte {$user->username} créé.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);

        // Garde-fous : on ne se retire pas ses propres droits, il reste toujours un administrateur actif.
        if ($user->is($request->user()) && (($data['role'] ?? null) !== Role::Admin->value || ! ($data['is_active'] ?? true))) {
            return back()->with('error', 'Vous ne pouvez pas retirer vos propres droits d’administrateur ni désactiver votre compte.');
        }
        if ($user->role === Role::Admin && (($data['role'] ?? '') !== Role::Admin->value || ! ($data['is_active'] ?? true))
            && User::query()->where('role', Role::Admin)->where('is_active', true)->count() <= 1) {
            return back()->with('error', 'Il doit rester au moins un administrateur actif.');
        }

        unset($data['password']);
        $user->update($data);
        AuditLog::record('user.updated', "Compte {$user->username} modifié", $user, ['role' => $user->role->value, 'active' => $user->is_active]);

        return back()->with('success', "Compte {$user->username} enregistré.");
    }

    public function resetPassword(User $user): RedirectResponse
    {
        $password = $this->temporaryPassword();
        $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
        AuditLog::record('user.password', "Mot de passe de {$user->username} réinitialisé", $user);

        return back()->with('success', "Nouveau mot de passe provisoire pour {$user->name} : {$password}");
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9._-]+$/', Rule::unique('users', 'username')->ignore($user?->id)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9 ]{8,20}$/'],
            'role' => ['required', Rule::enum(Role::class)],
            'organization_id' => ['nullable', 'exists:organizations,id', Rule::requiredIf(fn () => $request->input('role') === Role::User->value)],
            'is_active' => ['boolean'],
            'password' => [$user ? 'prohibited' : 'nullable', Password::min(8)->letters()->numbers()],
        ], [
            'username.regex' => 'Identifiant en minuscules, sans espace (ex. f.compaore).',
            'organization_id.required' => 'Un utilisateur doit être rattaché à un établissement.',
        ], ['name' => 'nom', 'username' => 'identifiant', 'role' => 'rôle', 'organization_id' => 'établissement', 'phone' => 'téléphone']);

        // Seuls les utilisateurs sont limités à un établissement ; l'équipe MEDICA voit tout.
        if ($data['role'] !== Role::User->value) {
            $data['organization_id'] = null;
        }

        return $data;
    }

    private function temporaryPassword(): string
    {
        return 'Medica-'.random_int(1000, 9999).Str::lower(Str::random(3));
    }
}
