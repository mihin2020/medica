<?php

namespace App\Services;

use App\Enums\EquipmentStatus;
use App\Enums\InterventionResult;
use App\Enums\RequestStatus;
use App\Models\AuditLog;
use App\Models\Equipment;
use App\Models\Intervention;
use App\Models\MaintenanceRequest;
use App\Models\PreventivePlan;
use App\Models\RuleFeedback;
use App\Models\SparePart;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enregistre une intervention et propage ses effets : historique de
 * l'équipement, stock de pièces, échéance préventive, statut de la demande,
 * retour sur la règle du système expert.
 */
class InterventionRecorder
{
    public function __construct(
        private readonly RequestWorkflow $workflow,
        private readonly Notifier $notifier,
    ) {}

    /**
     * @param  array  $data  données validées
     * @param  list<UploadedFile>  $files
     */
    public function record(array $data, Equipment $equipment, User $technician, bool $close, array $files = []): Intervention
    {
        $request = ! empty($data['maintenance_request_id']) ? MaintenanceRequest::query()->findOrFail($data['maintenance_request_id']) : null;
        $plan = ! empty($data['preventive_plan_id']) ? PreventivePlan::query()->findOrFail($data['preventive_plan_id']) : null;

        if ($request && $request->equipment_id !== $equipment->id) {
            throw ValidationException::withMessages(['maintenance_request_id' => 'La demande ne concerne pas cet équipement.']);
        }
        if ($plan && $plan->equipment_id !== $equipment->id) {
            throw ValidationException::withMessages(['preventive_plan_id' => 'Ce plan préventif ne concerne pas cet équipement.']);
        }

        $result = InterventionResult::from($data['result']);
        if ($close && $request && $result !== InterventionResult::Resolved) {
            throw ValidationException::withMessages(['result' => 'Seule une intervention « Résolu » permet de clôturer la demande.']);
        }

        $lowParts = [];

        $intervention = DB::transaction(function () use ($data, $equipment, $technician, $request, $plan, $result, $close, $files, &$lowParts) {
            $intervention = Intervention::create([
                'equipment_id' => $equipment->id,
                'maintenance_request_id' => $request?->id,
                'preventive_plan_id' => $plan?->id,
                'technician_id' => $technician->id,
                'performed_at' => $data['performed_at'],
                'type' => $data['type'],
                'initial_problem' => $data['initial_problem'] ?? null,
                'diagnosis' => $data['diagnosis'] ?? null,
                'checks' => array_values(array_filter($data['checks'] ?? [], fn ($c) => ! empty($c['label']))),
                'operations' => $data['operations'],
                'result' => $result,
                'recommendations' => $data['recommendations'] ?? null,
            ]);

            // Pièces : sortie de stock tracée, alerte si le seuil est franchi.
            foreach ($data['parts'] ?? [] as $line) {
                $part = SparePart::query()->lockForUpdate()->findOrFail($line['spare_part_id']);
                $qty = (int) $line['quantity'];
                if ($qty > $part->quantity) {
                    throw ValidationException::withMessages([
                        'parts' => "Stock insuffisant pour « {$part->name} » : {$part->quantity} disponible(s).",
                    ]);
                }
                $intervention->parts()->attach($part->id, ['quantity' => $qty]);
                $wasAbove = $part->quantity >= $part->min_threshold;
                $part->decrement('quantity', $qty);
                $part->movements()->create([
                    'quantity' => -$qty,
                    'reason' => "Intervention sur {$equipment->code}".($request ? " ({$request->number})" : ''),
                    'intervention_id' => $intervention->id,
                    'user_id' => $technician->id,
                ]);
                $part->refresh();
                if ($wasAbove && $part->quantity < $part->min_threshold) {
                    $lowParts[] = $part;
                }
            }

            foreach ($files as $file) {
                $intervention->attachments()->create([
                    'path' => $file->store('interventions/'.$intervention->id, 'local'),
                    'original_name' => $file->getClientOriginalName(),
                ]);
            }

            if ($plan) {
                $plan->markDone(Carbon::parse($data['performed_at']));
            }

            $equipment->update(['status' => match ($result) {
                InterventionResult::Resolved => EquipmentStatus::InService,
                InterventionResult::Partial => EquipmentStatus::Degraded,
                InterventionResult::Unresolved => $equipment->status === EquipmentStatus::InService ? EquipmentStatus::Degraded : $equipment->status,
            }]);

            if (! empty($data['feedback'])) {
                RuleFeedback::create([
                    'rule_id' => $data['feedback_rule_id'] ?? null,
                    'request_id' => $request?->id,
                    'user_id' => $technician->id,
                    'verdict' => $data['feedback'],
                    'comment' => $data['feedback_comment'] ?? null,
                ]);
            }

            if ($request) {
                if ($request->status !== RequestStatus::InProgress && $request->status->canTransitionTo(RequestStatus::InProgress)) {
                    $this->workflow->changeStatus($request, RequestStatus::InProgress, $technician);
                }
                if ($close) {
                    $this->workflow->resolve($request->refresh(), $technician);
                }
            }

            AuditLog::record('intervention.created', "Intervention enregistrée sur {$equipment->code}", $intervention);

            return $intervention;
        });

        foreach ($lowParts as $part) {
            $this->notifier->lowStock($part);
        }

        return $intervention;
    }
}
