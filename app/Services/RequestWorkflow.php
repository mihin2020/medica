<?php

namespace App\Services;

use App\Enums\CheckResult;
use App\Enums\EquipmentStatus;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Models\Analysis;
use App\Models\AnalysisCheck;
use App\Models\AuditLog;
use App\Models\DiagnosticQuestion;
use App\Models\Equipment;
use App\Models\MaintenanceRequest;
use App\Models\Organization;
use App\Models\Rule;
use App\Models\Setting;
use App\Models\User;
use App\Services\Expert\ExpertSystem;
use App\Services\Expert\Facts;
use App\Services\Expert\PriorityEngine;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cycle de vie d'une demande : signalement → analyse → transmission →
 * décision du technicien → intervention → clôture.
 */
class RequestWorkflow
{
    public function __construct(
        private readonly ExpertSystem $expert,
        private readonly PriorityEngine $priorities,
        private readonly Notifier $notifier,
    ) {}

    /**
     * @param  array{type:string, symptoms?:array, summary?:string, description?:string, error_code?:string,
     *               occurred_at?:string, circumstances?:string, impact?:string, answers?:array,
     *               reporter_name?:string, reporter_phone?:string}  $data
     * @param  list<UploadedFile>  $files
     */
    public function create(array $data, ?Equipment $equipment, Organization $organization, ?User $reporter, string $channel, array $files = []): MaintenanceRequest
    {
        $request = DB::transaction(function () use ($data, $equipment, $organization, $reporter, $channel, $files) {
            $facts = Facts::fromInput($data, $equipment?->criticality?->value);
            $proposal = $this->priorities->propose($facts);

            $request = MaintenanceRequest::create([
                'number' => MaintenanceRequest::nextNumber(),
                'type' => $data['type'],
                'equipment_id' => $equipment?->id,
                'organization_id' => $organization->id,
                'channel' => $channel,
                'reporter_id' => $reporter?->id,
                'reporter_name' => $reporter ? null : ($data['reporter_name'] ?? null),
                'reporter_phone' => $reporter ? $reporter->phone : ($data['reporter_phone'] ?? null),
                'symptoms' => $data['type'] === 'report' ? array_values($data['symptoms'] ?? []) : null,
                'summary' => $this->summary($data),
                'description' => $data['description'] ?? null,
                'error_code' => $data['error_code'] ?? null,
                'occurred_at' => $data['occurred_at'] ?? null,
                'circumstances' => $data['circumstances'] ?? null,
                'impact' => $data['type'] === 'report' ? ($data['impact'] ?? null) : null,
                'priority' => $proposal['priority'],
                'priority_rule_id' => $proposal['rule']?->id,
                'status' => RequestStatus::New,
            ]);

            $this->event($request, 'created', null, RequestStatus::New->value, $channel === 'qr' ? 'Signalement par QR code' : null, $reporter);

            foreach ($data['answers'] ?? [] as $key => $value) {
                $question = DiagnosticQuestion::query()->where('key', $key)->first();
                if ($question && $value !== null && $value !== '') {
                    $request->answers()->create(['question_id' => $question->id, 'value' => $value]);
                }
            }

            foreach ($files as $file) {
                $request->attachments()->create([
                    'path' => $file->store('requests/'.$request->id, 'local'),
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType(),
                    'size' => $file->getSize(),
                ]);
            }

            // L'état de l'équipement reflète l'impact déclaré.
            if ($equipment && $request->impact && ($status = $request->impact->equipmentStatus())) {
                $equipment->update(['status' => $status]);
            }

            if ($request->type === 'report' && $equipment) {
                $this->changeStatus($request, RequestStatus::Analysing, null, notify: false);
                $analysis = $this->expert->analyse($request);
                $this->event($request, 'analysis', null, null, $analysis->is_covered
                    ? $analysis->rules_applicable.' hypothèse(s) proposée(s)'
                    : 'Aucune hypothèse : cas non couvert');

                $technician = $this->pickTechnician();
                $request->update(['assigned_to' => $technician?->id]);
                $this->changeStatus($request, RequestStatus::Assigned, null, notify: false,
                    note: $technician ? $technician->name.' informé' : 'Équipe technique informée');
            }

            AuditLog::record('request.created', "Demande {$request->number} créée", $request, [
                'actor' => $request->reporter_display_name,
                'channel' => $channel,
            ]);

            return $request;
        });

        $request->refresh()->load(['equipment.organization', 'latestAnalysis', 'assignee', 'organization']);
        $this->notifier->newRequest($request);
        $this->detectRecurringFailure($request);

        return $request;
    }

    public function changeStatus(MaintenanceRequest $request, RequestStatus $target, ?User $by, bool $notify = true, ?string $note = null): void
    {
        $from = $request->status;
        if ($from === $target) {
            return;
        }
        if (! $from->canTransitionTo($target)) {
            throw ValidationException::withMessages([
                'status' => "Passage impossible de « {$from->label()} » à « {$target->label()} ».",
            ]);
        }

        $request->update([
            'status' => $target,
            'resolved_at' => $target === RequestStatus::Resolved ? Carbon::now() : null,
        ]);
        $this->event($request, 'status', $from->value, $target->value, $note, $by);

        if ($notify) {
            $this->notifier->statusChanged($request, $target->label());
        }
    }

    public function changePriority(MaintenanceRequest $request, Priority $priority, User $by, ?string $reason): void
    {
        $from = $request->priority;
        if ($from === $priority) {
            return;
        }
        $request->update(['priority' => $priority, 'priority_overridden' => true]);
        $this->event($request, 'priority', $from->value, $priority->value, $reason, $by);
        AuditLog::record('request.priority', "Priorité de {$request->number} : {$from->label()} → {$priority->label()}", $request, ['reason' => $reason]);
    }

    public function assign(MaintenanceRequest $request, ?User $technician, User $by): void
    {
        $request->update(['assigned_to' => $technician?->id]);
        $this->event($request, 'assigned', null, $technician?->name, null, $by);
        if ($request->status === RequestStatus::New || $request->status === RequestStatus::Analysing) {
            $this->changeStatus($request, RequestStatus::Assigned, $by);
        }
    }

    /**
     * Décision du technicien sur l'analyse.
     *
     * @param  array{decision:string, hypothesis_id?:?int, other_cause?:?string, comment?:?string, checks?:array<int,string>}  $data
     */
    public function decide(Analysis $analysis, array $data, User $technician): void
    {
        DB::transaction(function () use ($analysis, $data, $technician) {
            $hypothesisIds = $analysis->hypotheses()->pluck('id');
            $hypothesisId = $data['hypothesis_id'] ?? null;
            if ($hypothesisId && ! $hypothesisIds->contains($hypothesisId)) {
                throw ValidationException::withMessages(['hypothesis_id' => 'Hypothèse inconnue pour cette analyse.']);
            }

            foreach ($data['checks'] ?? [] as $checkId => $result) {
                $check = AnalysisCheck::query()
                    ->whereIn('analysis_hypothesis_id', $hypothesisIds)->find($checkId);
                if ($check && CheckResult::tryFrom((string) $result)) {
                    $check->update(['result' => $result]);
                }
            }

            $analysis->update([
                'decision' => $data['decision'],
                'decision_hypothesis_id' => $hypothesisId,
                'decision_other_cause' => $data['other_cause'] ?? null,
                'decision_comment' => $data['comment'] ?? null,
                'decided_by' => $technician->id,
                'decided_at' => Carbon::now(),
            ]);

            $request = $analysis->request;
            $label = Analysis::DECISIONS[$data['decision']];
            $comment = $data['comment'] ?? null;
            $this->event($request, 'decision', null, $data['decision'], $label.($comment ? ' : '.$comment : ''), $technician);

            if ($data['decision'] === 'request_info') {
                if ($comment) {
                    $request->messages()->create(['user_id' => $technician->id, 'body' => $comment]);
                    $this->notifier->technicianReply($request, $technician);
                }
                $this->changeStatus($request, RequestStatus::AwaitingInfo, $technician);
            }

            AuditLog::record('analysis.decision', "Décision « {$label} » sur {$request->number}", $request);
        });
    }

    public function addMessage(MaintenanceRequest $request, string $body, ?User $author, ?string $authorName = null): void
    {
        $request->messages()->create([
            'user_id' => $author?->id,
            'author_name' => $author ? null : $authorName,
            'body' => $body,
        ]);

        $isStaff = $author && $author->hasRole(Role::Technician, Role::Manager, Role::Admin);
        if ($isStaff) {
            $this->notifier->technicianReply($request, $author);
        } else {
            $this->notifier->reporterReply($request);
            // Le demandeur a apporté l'information attendue : retour chez le technicien.
            if ($request->status === RequestStatus::AwaitingInfo) {
                $this->changeStatus($request, RequestStatus::Assigned, $author, notify: false, note: 'Information complémentaire reçue');
            }
        }
    }

    /** Clôture : l'équipement redevient disponible. */
    public function resolve(MaintenanceRequest $request, User $by): void
    {
        $this->changeStatus($request, RequestStatus::Resolved, $by);
        if ($request->equipment && ! $request->equipment->requests()->open()->whereKeyNot($request->id)->exists()) {
            $request->equipment->update(['status' => EquipmentStatus::InService]);
        }
    }

    /** Technicien le moins chargé (demandes ouvertes) : répartition simple et prévisible. */
    public function pickTechnician(): ?User
    {
        return User::query()->technicians()
            ->withCount(['assignedRequests as open_count' => fn ($q) => $q->whereIn('status', RequestStatus::open())])
            ->orderBy('open_count')
            ->orderBy('id')
            ->first();
    }

    private function detectRecurringFailure(MaintenanceRequest $request): void
    {
        if (! $request->equipment || $request->type !== 'report') {
            return;
        }
        $threshold = (int) (Rule::query()->where('code', 'A-04')->validated()->first()?->actions['threshold'] ?? 3);
        $count = $request->equipment->requests()
            ->where('type', 'report')
            ->where('created_at', '>=', Carbon::now()->subDays(60))
            ->count();

        if ($count === $threshold) {
            $this->notifier->recurringFailure($request->equipment, $count);
        }
    }

    private function summary(array $data): string
    {
        if (! empty($data['summary'])) {
            return mb_strimwidth($data['summary'], 0, 120, '…');
        }

        $base = $data['description'] ?? '';
        $base = trim(preg_replace('/\s+/', ' ', $base));

        return mb_strimwidth($base !== '' ? $base : 'Signalement', 0, 120, '…');
    }

    private function event(MaintenanceRequest $request, string $type, ?string $from, ?string $to, ?string $note = null, ?User $by = null): void
    {
        $request->events()->create([
            'user_id' => $by?->id,
            'type' => $type,
            'from_value' => $from,
            'to_value' => $to,
            'note' => $note,
        ]);
    }

    public static function bumpRulesetVersion(): string
    {
        [$major, $minor] = array_map('intval', explode('.', (string) Setting::get('ruleset_version', '1.0')) + [0, 0]);
        $version = $major.'.'.($minor + 1);
        Setting::put('ruleset_version', $version);

        return $version;
    }

    public static function impactOptions(): array
    {
        return array_map(fn (Impact $i) => $i->toArray(), Impact::cases());
    }
}
