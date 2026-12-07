<?php

namespace App\Http\Controllers;

use App\Enums\CheckResult;
use App\Enums\InterventionResult;
use App\Models\Equipment;
use App\Models\MaintenanceRequest;
use App\Models\PreventivePlan;
use App\Models\RuleFeedback;
use App\Models\SparePart;
use App\Services\InterventionRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InterventionController extends Controller
{
    public function create(Request $request): Response
    {
        $req = $request->query('demande')
            ? MaintenanceRequest::query()->where('number', $request->query('demande'))
                ->with(['equipment.organization', 'latestAnalysis.hypotheses.checks', 'latestAnalysis.hypotheses.rule'])->firstOrFail()
            : null;
        $plan = $request->query('plan') ? PreventivePlan::query()->with('equipment.organization')->findOrFail($request->query('plan')) : null;
        $equipment = $req?->equipment ?? $plan?->equipment
            ?? ($request->query('equipement') ? Equipment::query()->where('code', $request->query('equipement'))->with('organization')->firstOrFail() : null);

        $analysis = $req?->latestAnalysis;
        $confirmed = $analysis?->decision_hypothesis_id;

        return Inertia::render('Interventions/Create', [
            'context' => [
                'request' => $req ? ['id' => $req->id, 'number' => $req->number, 'summary' => $req->summary, 'description' => $req->description] : null,
                'plan' => $plan ? ['id' => $plan->id, 'operation' => $plan->operation, 'reference' => $plan->reference] : null,
                'equipment' => $equipment ? ['id' => $equipment->id, 'code' => $equipment->code, 'name' => $equipment->name, 'organization' => $equipment->organization->display_name] : null,
            ],
            'equipmentOptions' => $equipment ? [] : Equipment::query()->with('organization')->orderBy('name')->get()
                ->map(fn ($e) => ['id' => $e->id, 'label' => "{$e->name} · {$e->code} · {$e->organization->display_name}"]),
            'technician' => $request->user()->only(['id', 'name']),
            'hypotheses' => $analysis ? $analysis->hypotheses->map(fn ($h) => [
                'id' => $h->id, 'rank' => $h->rank, 'title' => $h->title, 'rule_id' => $h->rule_id, 'rule_code' => $h->rule_code,
                'confirmed' => $h->id === $confirmed,
            ]) : [],
            'otherCause' => $analysis?->decision_other_cause,
            'checks' => $analysis ? $analysis->hypotheses->flatMap(fn ($h) => $h->checks->map(fn ($c) => [
                'label' => $c->label, 'result' => $c->result?->value ?? CheckResult::NotDone->value,
            ]))->values() : [],
            'parts' => SparePart::query()->orderBy('name')->get(['id', 'reference', 'name', 'quantity']),
            'results' => array_map(fn (InterventionResult $r) => $r->toArray(), InterventionResult::cases()),
            'checkResults' => CheckResult::options(),
            'feedbackOptions' => collect(RuleFeedback::VERDICTS)->map(fn ($label, $value) => compact('value', 'label'))->values(),
            'today' => now()->toDateString(),
        ]);
    }

    public function store(Request $request, InterventionRecorder $recorder): RedirectResponse
    {
        $data = $request->validate([
            'equipment_id' => ['required', 'uuid', 'exists:equipment,id'],
            'maintenance_request_id' => ['nullable', 'uuid', 'exists:maintenance_requests,id'],
            'preventive_plan_id' => ['nullable', 'uuid', 'exists:preventive_plans,id'],
            'performed_at' => ['required', 'date', 'before_or_equal:today'],
            'type' => ['required', Rule::in(['corrective', 'preventive'])],
            'initial_problem' => ['nullable', 'string', 'max:2000'],
            'diagnosis' => ['nullable', 'string', 'max:255', 'required_if:type,corrective'],
            'checks' => ['nullable', 'array'],
            'checks.*.label' => ['nullable', 'string', 'max:255'],
            'checks.*.result' => ['nullable', Rule::enum(CheckResult::class)],
            'checks.*.note' => ['nullable', 'string', 'max:255'],
            'operations' => ['required', 'string', 'min:5', 'max:5000'],
            'parts' => ['nullable', 'array'],
            'parts.*.spare_part_id' => ['required', 'uuid', 'distinct', 'exists:spare_parts,id'],
            'parts.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'result' => ['required', Rule::enum(InterventionResult::class)],
            'recommendations' => ['nullable', 'string', 'max:2000'],
            'feedback' => ['nullable', Rule::in(array_keys(RuleFeedback::VERDICTS))],
            'feedback_rule_id' => ['nullable', 'uuid', 'exists:rules,id'],
            'feedback_comment' => ['nullable', 'string', 'max:1000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
            'close' => ['boolean'],
        ], [
            'diagnosis.required_if' => 'Indiquez le diagnostic retenu.',
            'parts.*.spare_part_id.distinct' => 'Une même pièce est ajoutée deux fois.',
        ], [
            'performed_at' => 'date de l’intervention', 'operations' => 'opérations effectuées', 'result' => 'résultat',
        ]);

        $equipment = Equipment::query()->findOrFail($data['equipment_id']);
        $intervention = $recorder->record($data, $equipment, $request->user(), $request->boolean('close'), $request->file('files', []));

        if ($intervention->maintenance_request_id) {
            $number = MaintenanceRequest::query()->whereKey($intervention->maintenance_request_id)->value('number');

            return redirect()->route('requests.show', $number)->with('success', $request->boolean('close')
                ? 'Intervention enregistrée et demande clôturée.'
                : 'Intervention enregistrée dans l’historique de l’équipement.');
        }

        return redirect()->route($intervention->preventive_plan_id ? 'preventive.index' : 'equipment.show', $intervention->preventive_plan_id ? [] : $equipment)
            ->with('success', 'Intervention enregistrée dans l’historique de l’équipement.');
    }
}
