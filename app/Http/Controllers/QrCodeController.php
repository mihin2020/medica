<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Equipment;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * QR codes à coller sur les appareils (un par équipement) ou à afficher
 * dans un établissement (choix de l'équipement après le scan).
 */
class QrCodeController extends Controller
{
    public static function svg(string $url, int $size = 220): string
    {
        return (string) QrCode::format('svg')->size($size)->margin(1)->errorCorrection('M')->generate($url);
    }

    public function equipmentSvg(Request $request, Equipment $equipment): HttpResponse
    {
        $this->authorizeVisible($request, $equipment);

        return response(self::svg(route('public.equipment', $equipment->qr_token), (int) $request->query('size', 220)), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'inline; filename="qr-'.$equipment->code.'.svg"',
        ]);
    }

    public function organizationSvg(Organization $organization): HttpResponse
    {
        return response(self::svg(route('public.organization', $organization->qr_token), 320), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'inline; filename="qr-'.str($organization->short_name ?: $organization->name)->slug().'.svg"',
        ]);
    }

    public function equipmentLabel(Request $request, Equipment $equipment): Response
    {
        $this->authorizeVisible($request, $equipment);
        $equipment->load(['organization', 'category']);

        return Inertia::render('Qr/Labels', [
            'title' => 'Étiquette QR · '.$equipment->code,
            'back' => route('equipment.show', $equipment),
            'poster' => null,
            'labels' => [$this->label($equipment)],
        ]);
    }

    public function organizationLabels(Organization $organization): Response
    {
        $equipment = $organization->equipment()->with(['organization', 'category'])->orderBy('code')->get();
        $url = route('public.organization', $organization->qr_token);

        return Inertia::render('Qr/Labels', [
            'title' => 'QR codes · '.$organization->display_name,
            'back' => route('admin.index', ['tab' => 'settings']),
            'poster' => [
                'name' => $organization->name,
                'city' => $organization->city,
                'url' => $url,
                'svg' => self::svg($url, 300),
            ],
            'labels' => $equipment->map(fn ($e) => $this->label($e))->values(),
        ]);
    }

    public function regenerateEquipment(Equipment $equipment): RedirectResponse
    {
        $equipment->regeneratePublicToken();
        AuditLog::record('qr.regenerated', "QR code de {$equipment->code} régénéré (l’ancienne étiquette ne fonctionne plus)", $equipment);

        return back()->with('success', 'Nouveau QR code généré. Pensez à remplacer l’étiquette collée sur l’appareil.');
    }

    public function regenerateOrganization(Organization $organization): RedirectResponse
    {
        $organization->regeneratePublicToken();
        AuditLog::record('qr.regenerated', "QR code de l’établissement {$organization->name} régénéré", $organization);

        return back()->with('success', 'Nouveau QR code d’établissement généré.');
    }

    private function label(Equipment $e): array
    {
        $url = route('public.equipment', $e->qr_token);

        return [
            'code' => $e->code,
            'name' => $e->name,
            'organization' => $e->organization->name,
            'city' => $e->organization->city,
            'service' => $e->service,
            'serial_number' => $e->serial_number,
            'url' => $url,
            'svg' => self::svg($url, 180),
        ];
    }

    private function authorizeVisible(Request $request, Equipment $equipment): void
    {
        $user = $request->user();
        abort_if($user->isScopedToOrganization() && $equipment->organization_id !== $user->organization_id, 404);
    }
}
