<?php

namespace App\Http\Controllers\Public;

use App\Enums\Impact;
use App\Enums\Symptom;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReportRequest;
use App\Models\Equipment;
use App\Models\Organization;
use App\Services\Expert\ExpertSystem;
use App\Services\RequestWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Signalement sans compte, après le scan d'un QR code :
 *  - QR d'équipement : l'appareil, l'établissement et la ville sont connus d'office ;
 *  - QR d'établissement : la personne choisit l'appareil dans la liste.
 */
class PublicReportController extends Controller
{
    public function equipment(Request $request, string $token): Response
    {
        $equipment = Equipment::query()->where('qr_token', $token)->with('organization')->firstOrFail();
        abort_unless($equipment->organization->is_active, 404);

        return $this->form($request, $equipment->organization, $equipment);
    }

    public function organization(Request $request, string $token): Response
    {
        $organization = Organization::query()->where('qr_token', $token)->active()->firstOrFail();

        return $this->form($request, $organization, null);
    }

    public function questions(Request $request, ExpertSystem $expert): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'equipment_id' => ['nullable', 'uuid'],
            'symptoms' => ['array'],
            'symptoms.*' => ['string'],
        ]);
        $equipment = $this->resolveEquipment($data['token'], $data['equipment_id'] ?? null);

        return response()->json([
            'questions' => $expert->questionsFor($equipment, $data['symptoms'] ?? [])
                ->map(fn ($q) => $q->only(['key', 'label', 'options', 'help'])),
        ]);
    }

    public function store(Request $request, RequestWorkflow $workflow): RedirectResponse
    {
        // Champ piège invisible : rempli uniquement par les robots.
        abort_if(filled($request->input('website')), 422);

        $data = $request->validate(ReportRequest::baseRules(public: true) + [
            'token' => ['required', 'string'],
            'equipment_id' => ['nullable', 'uuid'],
        ], ReportRequest::customMessages(), ReportRequest::names());

        $equipment = $this->resolveEquipment($data['token'], $data['equipment_id'] ?? null);
        $organization = $equipment?->organization ?? Organization::query()->where('qr_token', $data['token'])->active()->firstOrFail();
        $user = $request->user();

        $created = $workflow->create($data, $equipment, $organization, $user, 'qr', $request->file('files', []));

        return redirect()->route('public.track', $created->tracking_token)
            ->with('success', "Signalement {$created->number} envoyé. Conservez cette page pour suivre votre demande.");
    }

    private function form(Request $request, Organization $organization, ?Equipment $equipment): Response
    {
        $user = $request->user();

        return Inertia::render('Public/Report', [
            'token' => $equipment ? $equipment->qr_token : $organization->qr_token,
            'organization' => ['name' => $organization->name, 'city' => $organization->city],
            'equipment' => $equipment ? [
                'id' => $equipment->id, 'code' => $equipment->code, 'name' => $equipment->name,
                'service' => $equipment->service, 'location' => $equipment->location,
            ] : null,
            'equipmentOptions' => $equipment ? [] : $organization->equipment()->orderBy('name')
                ->get(['id', 'code', 'name', 'service', 'location']),
            'symptoms' => Symptom::options(),
            'impacts' => array_map(fn (Impact $i) => $i->toArray(), Impact::cases()),
            'identity' => $user ? ['name' => $user->name, 'phone' => $user->phone] : null,
        ]);
    }

    /** Un équipement ne peut être choisi que dans l'établissement du QR code scanné. */
    private function resolveEquipment(string $token, ?string $equipmentId): ?Equipment
    {
        $byToken = Equipment::query()->where('qr_token', $token)->with('organization')->first();
        if ($byToken) {
            return $byToken;
        }

        $organization = Organization::query()->where('qr_token', $token)->active()->firstOrFail();

        return $equipmentId ? $organization->equipment()->with('organization')->findOrFail($equipmentId) : null;
    }
}
