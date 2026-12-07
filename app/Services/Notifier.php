<?php

namespace App\Services;

use App\Enums\Priority;
use App\Enums\Role;
use App\Models\Equipment;
use App\Models\MaintenanceRequest;
use App\Models\PreventivePlan;
use App\Models\SparePart;
use App\Models\User;
use App\Notifications\PlatformNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Centralise qui est prévenu, de quoi, et par quel lien.
 */
class Notifier
{
    public function technicians(): Collection
    {
        return User::query()->technicians()->get();
    }

    public function managers(): Collection
    {
        return User::query()->active()->where('role', Role::Manager)->get();
    }

    public function newRequest(MaintenanceRequest $request): void
    {
        $request->loadMissing(['equipment.organization', 'latestAnalysis']);
        $equipment = $request->equipment;
        $where = $equipment ? "{$equipment->name} ({$equipment->organization->short_name})" : $request->organization->name;
        $url = route('requests.show', $request);

        if ($request->type === 'question') {
            $this->send($this->technicians(), new PlatformNotification(
                'new_report', "Nouvelle question · {$request->number}", "{$where} : « {$request->summary} ».", $url,
            ));

            return;
        }

        $analysis = $request->latestAnalysis;
        $hypotheses = $analysis?->rules_applicable ?? 0;
        $expert = $analysis && ! $analysis->is_covered
            ? 'Le système n’a pas pu proposer d’hypothèse.'
            : "Le système expert propose {$hypotheses} hypothèse".($hypotheses > 1 ? 's' : '').'.';

        $urgent = $request->priority === Priority::Urgent;
        $recipients = $request->assignee ? collect([$request->assignee]) : $this->technicians();
        if ($urgent) {
            $recipients = $recipients->merge($this->managers())->unique('id');
        }

        $this->send($recipients, new PlatformNotification(
            $urgent ? 'urgent_request' : 'new_report',
            ($urgent ? 'Nouveau signalement urgent' : 'Nouveau signalement')." · {$request->number}",
            "{$where} : « {$request->summary} ». {$expert}",
            $url,
            $urgent ? 'danger' : 'info',
        ));

        if ($analysis && ! $analysis->is_covered) {
            $this->send($recipients, new PlatformNotification(
                'not_covered',
                "Le système n’a pas pu conclure · {$request->number}",
                'Aucune règle applicable aux symptômes déclarés'.($equipment ? ' sur '.mb_strtolower($equipment->name) : '').'. Une analyse par le technicien est nécessaire.',
                $url,
                'warning',
            ));
        }
    }

    public function statusChanged(MaintenanceRequest $request, string $label): void
    {
        $title = "Changement de statut · {$request->number}";
        $body = 'La demande'.($request->equipment ? ' sur '.mb_strtolower($request->equipment->name) : '')." est passée au statut « {$label} ».";
        $this->notifyReporter($request, new PlatformNotification('status_change', $title, $body, $this->reporterUrl($request)));
    }

    public function technicianReply(MaintenanceRequest $request, User $technician): void
    {
        $this->notifyReporter($request, new PlatformNotification(
            'technician_reply',
            "Réponse du technicien · {$request->number}",
            "{$technician->name} a répondu à votre demande « {$request->summary} ».",
            $this->reporterUrl($request),
        ));
    }

    public function reporterReply(MaintenanceRequest $request): void
    {
        $recipients = $request->assignee ? collect([$request->assignee]) : $this->technicians();
        $this->send($recipients, new PlatformNotification(
            'technician_reply',
            "Nouvelle réponse du demandeur · {$request->number}",
            "{$request->reporter_display_name} a ajouté une information à la demande.",
            route('requests.show', $request),
        ));
    }

    /** $kind : before | due | overdue */
    public function preventiveDue(PreventivePlan $plan, string $kind): void
    {
        $plan->loadMissing('equipment');
        $e = $plan->equipment;
        $date = $plan->next_due_at->format('d/m/Y');
        [$title, $body, $tone] = match ($kind) {
            'overdue' => ["Échéance préventive dépassée · {$e->name} {$e->code}", "La maintenance préventive prévue le {$date} n’a pas été enregistrée.", 'danger'],
            'due' => ["Échéance préventive aujourd’hui · {$e->name} {$e->code}", "{$plan->operation} prévue aujourd’hui ({$date}).", 'warning'],
            default => ["Échéance proche · {$e->name} {$e->code}", "{$plan->operation} prévue le {$date} (dans {$plan->daysUntilDue()} jours).", 'warning'],
        };

        $recipients = $kind === 'overdue' ? $this->technicians()->merge($this->managers()) : $this->technicians();
        $this->send($recipients, new PlatformNotification('preventive_due', $title, $body, route('preventive.index'), $tone));
    }

    public function recurringFailure(Equipment $equipment, int $count): void
    {
        $this->send($this->technicians()->merge($this->managers()), new PlatformNotification(
            'urgent_request',
            "Panne récurrente · {$equipment->name}",
            "{$count} signalements en 60 jours sur {$equipment->code} ({$equipment->organization->short_name}).",
            route('equipment.show', $equipment),
            'warning',
        ));
    }

    public function lowStock(SparePart $part): void
    {
        $this->send($this->technicians(), new PlatformNotification(
            'low_stock',
            "Seuil minimal atteint · {$part->name}",
            "Stock disponible : {$part->quantity} (seuil : {$part->min_threshold}).",
            route('parts.index'),
            $part->quantity <= 0 ? 'danger' : 'warning',
        ));
    }

    private function notifyReporter(MaintenanceRequest $request, PlatformNotification $notification): void
    {
        if ($request->reporter) {
            $request->reporter->notify($notification);
        } elseif ($request->reporter_phone) {
            // Personne venue par QR code, sans compte : SMS si le canal est activé.
            Notification::route('sms', $request->reporter_phone)->notify($notification);
        }
    }

    private function reporterUrl(MaintenanceRequest $request): string
    {
        return $request->reporter
            ? route('requests.show', $request)
            : route('public.track', $request->tracking_token);
    }

    private function send(Collection $users, PlatformNotification $notification): void
    {
        if ($users->isNotEmpty()) {
            Notification::send($users->unique('id'), $notification);
        }
    }
}
