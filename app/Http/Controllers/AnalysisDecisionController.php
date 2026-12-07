<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Models\Analysis;
use App\Services\RequestWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnalysisDecisionController extends Controller
{
    public function __invoke(Request $request, Analysis $analysis, RequestWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(array_keys(Analysis::DECISIONS))],
            'hypothesis_id' => ['nullable', 'uuid', 'required_if:decision,confirm'],
            'other_cause' => ['nullable', 'string', 'max:255', 'required_if:decision,correct'],
            'comment' => ['nullable', 'string', 'max:2000', 'required_if:decision,request_info', 'required_if:decision,reject'],
            'checks' => ['nullable', 'array'],
            'checks.*' => ['nullable', 'string'],
            'go_to_intervention' => ['boolean'],
        ], [
            'hypothesis_id.required_if' => 'Choisissez l’hypothèse que vous confirmez.',
            'other_cause.required_if' => 'Précisez la cause retenue.',
            'comment.required_if' => 'Indiquez vos observations (elles seront transmises).',
        ]);

        $analysis->load('request');
        abort_unless($analysis->request->status->isOpen(), 422, 'Cette demande est clôturée.');

        $workflow->decide($analysis, $data, $request->user());

        if ($request->boolean('go_to_intervention') && $data['decision'] !== 'request_info') {
            $req = $analysis->request->refresh();
            if ($req->status->canTransitionTo(RequestStatus::InProgress)) {
                $workflow->changeStatus($req, RequestStatus::InProgress, $request->user());
            }

            return redirect()->route('interventions.create', ['demande' => $req->number]);
        }

        return back()->with('success', $data['decision'] === 'request_info'
            ? 'Votre question a été transmise à la personne qui a signalé.'
            : 'Décision enregistrée dans la mémoire de l’équipement.');
    }
}
