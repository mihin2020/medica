<?php

namespace App\Http\Middleware;

use App\Enums\RequestStatus;
use App\Models\MaintenanceRequest;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'app' => ['name' => config('app.name')],
            'auth' => fn () => $user ? [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'initials' => $user->initials(),
                    'role' => $user->role->value,
                    'role_label' => $user->role->label(),
                    'organization_id' => $user->organization_id,
                ],
                'can' => Permissions::for($user),
            ] : null,
            'counters' => fn () => $user ? [
                'notifications' => $user->unreadNotifications()->count(),
                'requests' => $this->requestsBadge($request),
            ] : null,
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ];
    }

    /** Demandes en attente d'une action de la personne connectée. */
    private function requestsBadge(Request $request): int
    {
        $user = $request->user();
        $query = MaintenanceRequest::query()->visibleTo($user);

        if ($user->can('requests.manage')) {
            return $query->where(function ($q) use ($user) {
                $q->where('status', RequestStatus::New)
                    ->orWhere(fn ($q) => $q->where('status', RequestStatus::Assigned)->where('assigned_to', $user->id));
            })->count();
        }

        // Utilisateur : demandes où le technicien attend sa réponse.
        return $query->where('reporter_id', $user->id)->where('status', RequestStatus::AwaitingInfo)->count();
    }
}
