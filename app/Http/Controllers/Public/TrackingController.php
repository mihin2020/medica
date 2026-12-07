<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Controllers\RequestController;
use App\Models\MaintenanceRequest;
use App\Services\RequestWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Suivi d'une demande par son lien privé (écran « Mobile · Suivi de demande »). */
class TrackingController extends Controller
{
    public function show(string $token): Response
    {
        $r = MaintenanceRequest::query()->where('tracking_token', $token)
            ->with(['equipment.organization', 'organization', 'assignee', 'events', 'messages.user', 'latestAnalysis.hypotheses.rule'])
            ->firstOrFail();

        return Inertia::render('Public/Track', [
            'token' => $token,
            'request' => [
                'number' => $r->number,
                'status' => $r->status->toArray(),
                'summary' => $r->summary,
                'sent_at' => $r->created_at->isToday() ? $r->created_at->format('H:i') : $r->created_at->format('d/m/Y H:i'),
                'equipment' => $r->equipment ? ['name' => $r->equipment->name, 'code' => $r->equipment->code] : null,
                'organization' => $r->organization->name.' · '.$r->organization->city,
                'is_open' => $r->status->isOpen(),
                'awaiting_info' => $r->status->value === 'awaiting_info',
            ],
            'steps' => RequestController::trackingSteps($r),
            'advice' => $r->status->isOpen() ? RequestController::adviceFor($r) : [],
            'messages' => $r->messages->map(fn ($m) => [
                'author' => $m->user ? $m->user->name.' · '.mb_strtolower($m->user->role->label()) : ($m->author_name ?? $r->reporter_display_name),
                'initials' => $m->user?->initials() ?? mb_strtoupper(mb_substr($m->author_name ?? $r->reporter_display_name, 0, 2)),
                'is_staff' => (bool) $m->user && $m->user->role->value !== 'user',
                'body' => $m->body,
                'when' => $m->created_at->isToday() ? $m->created_at->format('H:i') : $m->created_at->format('d/m H:i'),
            ]),
        ]);
    }

    public function message(Request $request, string $token, RequestWorkflow $workflow): RedirectResponse
    {
        $r = MaintenanceRequest::query()->where('tracking_token', $token)->firstOrFail();
        abort_unless($r->status->isOpen(), 422, 'Cette demande est clôturée.');
        abort_if(filled($request->input('website')), 422);
        $data = $request->validate(['body' => ['required', 'string', 'min:2', 'max:2000']], [], ['body' => 'message']);

        $user = $request->user();
        $workflow->addMessage($r, $data['body'], $user && $user->id === $r->reporter_id ? $user : null, $r->reporter_display_name);

        return back()->with('success', 'Message transmis au technicien.');
    }
}
