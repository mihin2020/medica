<?php

namespace App\Http\Controllers;

use App\Enums\Priority;
use App\Enums\RequestStatus;
use App\Models\Analysis;
use App\Models\Equipment;
use App\Models\MaintenanceRequest;
use App\Models\Organization;
use App\Models\PreventivePlan;
use App\Models\Setting;
use App\Support\Present;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public const PERIODS = [
        '30d' => '30 derniers jours',
        '7d' => '7 derniers jours',
        'quarter' => 'Trimestre en cours',
    ];

    public function __invoke(Request $request): Response
    {
        $period = array_key_exists($request->query('period'), self::PERIODS) ? $request->query('period') : '30d';
        $orgId = (Str::isUuid($request->query('organization')) ? $request->query('organization') : null);
        $from = match ($period) {
            '7d' => Carbon::now()->subDays(7),
            'quarter' => Carbon::now()->firstOfQuarter(),
            default => Carbon::now()->subDays(30),
        };
        $soonDays = (int) (Setting::get('alert_days_before', 15));

        $equipment = Equipment::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId));
        $requests = MaintenanceRequest::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId));
        $plans = PreventivePlan::query()->where('is_active', true)
            ->when($orgId, fn ($q) => $q->whereHas('equipment', fn ($e) => $e->where('organization_id', $orgId)));

        $open = (clone $requests)->open();
        $overdue = (clone $plans)->whereDate('next_due_at', '<', Carbon::today())->count();
        $soon = (clone $plans)->whereBetween('next_due_at', [Carbon::today(), Carbon::today()->addDays($soonDays)])->count();

        $periodRequests = (clone $requests)->where('created_at', '>=', $from);
        $reportDelay = (clone $periodRequests)->whereNotNull('occurred_at')
            ->avg(DB::raw('TIMESTAMPDIFF(MINUTE, occurred_at, created_at)'));
        $resolutionDelay = (clone $requests)->whereNotNull('resolved_at')->where('resolved_at', '>=', $from)
            ->avg(DB::raw('TIMESTAMPDIFF(MINUTE, created_at, resolved_at)'));

        $analyses = Analysis::query()->where('created_at', '>=', $from)
            ->when($orgId, fn ($q) => $q->whereHas('request', fn ($r) => $r->where('organization_id', $orgId)));
        $decided = (clone $analyses)->whereNotNull('decision')->where('is_covered', true)->count();
        $confirmed = (clone $analyses)->where('decision', 'confirm')->count();

        return Inertia::render('Dashboard', [
            'filters' => ['period' => $period, 'organization' => $orgId],
            'periods' => collect(self::PERIODS)->map(fn ($label, $value) => compact('value', 'label'))->values(),
            'organizations' => Organization::query()->orderBy('short_name')->get()->map(fn ($o) => Present::organization($o)),
            'kpis' => [
                'equipment' => (clone $equipment)->count(),
                'organizations' => $orgId ? 1 : Organization::query()->active()->count(),
                'open_requests' => (clone $open)->count(),
                'urgent_requests' => (clone $open)->where('priority', Priority::Urgent)->count(),
                'preventive_due' => $overdue + $soon,
                'preventive_overdue' => $overdue,
                'preventive_soon' => $soon,
                'soon_days' => $soonDays,
                'completeness' => $this->completeness($orgId),
                'report_delay' => $this->days($reportDelay),
                'resolution_delay' => $this->days($resolutionDelay),
            ],
            'priorityRequests' => (clone $open)->with(['equipment.organization', 'organization'])
                ->byPriority()->limit(4)->get()->map(fn ($r) => Present::requestRow($r)),
            'statusCounts' => collect(RequestStatus::open())->map(fn (RequestStatus $s) => [
                ...$s->toArray(),
                'count' => (clone $requests)->where('status', $s)->count(),
            ]),
            'alerts' => $this->alerts($orgId, $soonDays),
            'expert' => [
                'analyses' => (clone $analyses)->count(),
                'confirmed' => $confirmed,
                'not_covered' => (clone $analyses)->where('is_covered', false)->count(),
                'concordance' => $decided > 0 ? (int) round($confirmed / $decided * 100) : null,
            ],
        ]);
    }

    /** Part des champs d'identification renseignés sur l'ensemble du parc. */
    private function completeness(?string $orgId): ?int
    {
        $fields = ['manufacturer', 'model', 'serial_number', 'acquired_at', 'installed_at', 'service', 'warranty_ends_at'];
        $rows = Equipment::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->get($fields);
        if ($rows->isEmpty()) {
            return null;
        }
        $filled = $rows->sum(fn ($e) => collect($fields)->filter(fn ($f) => filled($e->{$f}))->count());

        return (int) round($filled / ($rows->count() * count($fields)) * 100);
    }

    private function days(?float $minutes): ?string
    {
        return $minutes === null ? null : number_format($minutes / 1440, 1, ',', ' ').' j';
    }

    private function alerts(?string $orgId, int $soonDays): array
    {
        $alerts = [];
        $planQuery = fn () => PreventivePlan::query()->where('is_active', true)->with('equipment')
            ->when($orgId, fn ($q) => $q->whereHas('equipment', fn ($e) => $e->where('organization_id', $orgId)));

        foreach ($planQuery()->whereDate('next_due_at', '<', Carbon::today())->orderBy('next_due_at')->get() as $p) {
            $alerts[] = ['tone' => 'danger', 'title' => "Échéance dépassée · {$p->equipment->name} {$p->equipment->code}",
                'body' => 'Maintenance préventive prévue le '.$p->next_due_at->format('d/m/Y'), 'url' => route('preventive.index')];
        }

        $urgent = MaintenanceRequest::query()->open()->where('priority', Priority::Urgent)
            ->whereIn('status', [RequestStatus::New, RequestStatus::Analysing, RequestStatus::Assigned])
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->get();
        $delay = (int) Setting::get('urgent_response_hours', 4);
        foreach ($urgent as $r) {
            $alerts[] = ['tone' => 'danger', 'title' => "Demande urgente · {$r->number}",
                'body' => "Prise en charge attendue sous {$delay} h", 'url' => route('requests.show', $r)];
        }

        foreach ($planQuery()->whereBetween('next_due_at', [Carbon::today(), Carbon::today()->addDays($soonDays)])->orderBy('next_due_at')->limit(3)->get() as $p) {
            $alerts[] = ['tone' => 'warning', 'title' => "Échéance proche · {$p->equipment->name}",
                'body' => 'Dans '.$p->daysUntilDue().' jours ('.$p->next_due_at->format('d/m/Y').')', 'url' => route('preventive.index')];
        }

        $recurring = MaintenanceRequest::query()->select('equipment_id', DB::raw('COUNT(*) as total'))
            ->where('type', 'report')->whereNotNull('equipment_id')
            ->where('created_at', '>=', Carbon::now()->subDays(60))
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->groupBy('equipment_id')->having('total', '>=', 3)->with('equipment')->get();
        foreach ($recurring as $row) {
            $alerts[] = ['tone' => 'warning', 'title' => "Panne récurrente · {$row->equipment->name}",
                'body' => "{$row->total} signalements en 60 jours", 'url' => route('equipment.show', $row->equipment)];
        }

        return $alerts;
    }
}
