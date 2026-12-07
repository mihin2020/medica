<?php

namespace App\Console\Commands;

use App\Models\PreventivePlan;
use App\Models\Setting;
use App\Services\Notifier;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Règles d'alerte préventive (exécutée chaque matin) :
 *  A-01 : N jours avant l'échéance (une seule fois) ;
 *  A-02 : le jour de l'échéance ;
 *  A-03 : chaque jour tant qu'une échéance dépassée n'est pas enregistrée.
 */
class SendMaintenanceAlerts extends Command
{
    protected $signature = 'medica:alerts';

    protected $description = 'Envoie les alertes de maintenance préventive';

    public function handle(Notifier $notifier): int
    {
        $today = Carbon::today();
        $before = (int) Setting::get('alert_days_before', 15);
        $sent = 0;

        $plans = PreventivePlan::query()->where('is_active', true)->with('equipment.organization')->get();
        foreach ($plans as $plan) {
            $days = $plan->daysUntilDue($today);
            $kind = match (true) {
                $days < 0 && Setting::get('alert_daily_overdue', true) => 'overdue',
                $days === 0 && Setting::get('alert_on_due_day', true) => 'due',
                $days === $before => 'before',
                default => null,
            };
            if (! $kind) {
                continue;
            }

            // Une alerte par plan, par type et par jour, même si la commande est relancée.
            $key = "alert:{$plan->id}:{$kind}:{$plan->next_due_at->toDateString()}:".($kind === 'overdue' ? $today->toDateString() : '');
            if (Cache::add($key, true, now()->addDays(2))) {
                $notifier->preventiveDue($plan, $kind);
                $sent++;
            }
        }

        $this->info("{$sent} alerte(s) envoyée(s).");

        return self::SUCCESS;
    }
}
