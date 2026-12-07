<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OrganizationController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $organization = Organization::create($this->validated($request));
        AuditLog::record('organization.created', "Établissement {$organization->name} créé", $organization);

        return back()->with('success', "Établissement {$organization->name} créé. Son QR code est disponible.");
    }

    public function update(Request $request, Organization $organization): RedirectResponse
    {
        $organization->update($this->validated($request));
        AuditLog::record('organization.updated', "Établissement {$organization->name} modifié", $organization);

        return back()->with('success', 'Établissement enregistré.');
    }

    /** Suppression possible uniquement sans équipement, compte ni demande ; sinon, désactiver. */
    public function destroy(Organization $organization): RedirectResponse
    {
        if ($organization->equipment()->exists() || $organization->users()->exists() || $organization->requests()->exists()) {
            return back()->with('error', "{$organization->name} a des équipements, des comptes ou des demandes : il ne peut pas être supprimé. Désactivez-le pour bloquer les nouveaux signalements.");
        }
        AuditLog::record('organization.deleted', "Établissement {$organization->name} supprimé");
        $organization->delete();

        return back()->with('success', "Établissement {$organization->name} supprimé.");
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'short_name' => ['nullable', 'string', 'max:60'],
            'city' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'regex:/^\+?[0-9 ]{8,20}$/'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'is_active' => ['boolean'],
        ], [], ['name' => 'nom', 'short_name' => 'nom court', 'city' => 'ville', 'contact_phone' => 'téléphone du contact']);
    }
}
