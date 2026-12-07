<?php

namespace Database\Seeders;

use App\Enums\Priority;
use App\Enums\RuleStatus;
use App\Enums\RuleType;
use App\Models\DiagnosticQuestion;
use App\Models\EquipmentCategory;
use App\Models\NotificationChannel;
use App\Models\Rule;
use App\Models\Setting;
use App\Services\Expert\ConditionEvaluator;
use Illuminate\Database\Seeder;

/**
 * Données de référence : catégories, questions complémentaires,
 * base de connaissances (règles), canaux de notification, paramètres.
 */
class ReferenceSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['Hématologie', 'HEM'], ['Biochimie', 'BIO'], ['Microbiologie', 'MIC'], ['Stérilisation', 'STE'],
            ['Sécurité biologique', 'SEC'], ['Conservation', 'CON'], ['Préparation', 'PRE'],
        ] as [$name, $code]) {
            EquipmentCategory::create(compact('name', 'code'));
        }

        // « fact » : formulation du fait dans la justification affichée au technicien.
        $yesNo = fn (string $yes, string $no) => [
            ['value' => 'yes', 'label' => 'Oui', 'fact' => $yes],
            ['value' => 'no', 'label' => 'Non', 'fact' => $no],
            ['value' => 'unknown', 'label' => 'Je ne sais pas'],
        ];
        $questions = [
            ['power_led', 'Le voyant d’alimentation est-il allumé ?', [['value' => 'on', 'label' => 'Allumé', 'fact' => 'voyant d’alimentation allumé'], ['value' => 'off', 'label' => 'Éteint', 'fact' => 'voyant d’alimentation éteint'], ['value' => 'unknown', 'label' => 'Je ne sais pas']]],
            ['mains_available', 'L’alimentation secteur de la prise est-elle disponible ?', $yesNo('alimentation secteur disponible', 'alimentation secteur absente'), 'Branchez un autre appareil sur la même prise pour vérifier.'],
            ['cable_plugged', 'Le câble d’alimentation est-il correctement branché ?', $yesNo('câble correctement branché', 'câble mal branché')],
            ['recent_power_cut', 'Une coupure de courant a-t-elle eu lieu récemment ?', [['value' => 'yes', 'label' => 'Oui, la veille', 'fact' => 'coupure de courant la veille'], ['value' => 'yes_older', 'label' => 'Oui, il y a plusieurs jours', 'fact' => 'coupure de courant il y a plusieurs jours'], ['value' => 'no', 'label' => 'Non', 'fact' => 'pas de coupure de courant récente'], ['value' => 'unknown', 'label' => 'Je ne sais pas']]],
            ['control_out_of_range', 'Le contrôle qualité du jour est-il hors limites ?', $yesNo('contrôle qualité hors limites', 'contrôle qualité conforme')],
            ['reagent_changed', 'Un réactif a-t-il été changé récemment ?', $yesNo('réactif changé récemment', 'aucun changement de réactif')],
            ['aspiration_error', 'Le message mentionne-t-il un défaut d’aspiration ou de prélèvement ?', $yesNo('défaut d’aspiration signalé', 'pas de défaut d’aspiration')],
            ['vacuum_error', 'Le message mentionne-t-il un défaut de vide ?', $yesNo('défaut de vide signalé', 'pas de défaut de vide')],
            ['door_seal', 'Le joint de porte présente-t-il une trace d’usure ou de déchirure ?', $yesNo('joint de porte usé', 'joint de porte intact')],
            ['temperature_out', 'La température affichée est-elle en dehors de la consigne ?', $yesNo('température hors consigne', 'température conforme')],
            ['load_balanced', 'Les tubes étaient-ils chargés de façon équilibrée (opposés deux à deux) ?', $yesNo('charge équilibrée', 'charge déséquilibrée')],
        ];
        foreach ($questions as $i => $q) {
            DiagnosticQuestion::create(['key' => $q[0], 'label' => $q[1], 'options' => $q[2], 'help' => $q[3] ?? null, 'position' => $i + 1]);
        }

        $cat = EquipmentCategory::query()->pluck('id', 'code');
        $c = fn (string $field, string $value, ?string $op = null) => ['field' => $field, 'operator' => $op ?? ($field === 'symptom' ? 'has' : 'eq'), 'value' => $value];
        $check = fn (string $label, ?string $type = null, ?int $page = null, ?string $section = null, ?string $detail = null) => array_filter(
            ['label' => $label, 'document_type' => $type, 'page' => $page, 'section' => $section, 'detail' => $detail], fn ($v) => $v !== null);

        $diagnostic = [
            ['R-HEM-001', 'HEM', 'Défaut de la carte de commande ou de l’écran', [$c('symptom', 'no_start'), $c('answer.power_led', 'on')], [$check('Vérifier l’affichage et les messages au démarrage', 'service_manual', 52, '6.6 Carte de commande')], RuleStatus::Validated, [1, 0], 'technician', []],
            ['R-HEM-002', 'HEM', 'Usure de la pompe péristaltique', [$c('symptom', 'abnormal_noise'), $c('symptom', 'inconsistent_results')], [$check('Contrôler l’état des tubulures de la pompe', 'service_manual', 88, '9.2 Pompe péristaltique')], RuleStatus::Validated, [1, 0], 'technician', []],
            ['R-HEM-004', 'HEM', 'Défaut de la chaîne d’alimentation (fusible ou bloc d’alimentation)', [$c('symptom', 'no_start'), $c('answer.power_led', 'off'), $c('answer.mains_available', 'yes')],
                [$check('Contrôler l’état du fusible principal à l’arrière de l’appareil', 'service_manual', 47, '6.2 Alimentation électrique'), $check('Mesurer la tension en sortie du bloc d’alimentation', 'service_manual', 49, '6.4 Diagnostic de l’alimentation', 'tableau 6-3')],
                RuleStatus::Validated, [1, 2], 'technician', []],
            ['R-HEM-005', 'HEM', 'Défaut du câble ou du connecteur d’alimentation', [$c('symptom', 'no_start'), $c('answer.power_led', 'off')], [$check('Tester l’appareil avec un câble d’alimentation de remplacement', 'user_manual', 12, '2.3 Mise sous tension')], RuleStatus::Validated, [1, 0], 'technician', []],
            ['R-HEM-007', 'HEM', 'Dérive de calibration', [$c('symptom', 'inconsistent_results'), $c('answer.control_out_of_range', 'yes')], [$check('Relancer une calibration complète', 'service_manual', 120, '8.1 Calibration')], RuleStatus::Review, [0, 3], 'technician', []],
            ['R-BIO-001', 'BIO', 'Réactif mal reconstitué ou périmé', [$c('symptom', 'inconsistent_results'), $c('answer.reagent_changed', 'yes')], [$check('Vérifier le lot et la date de péremption du réactif', 'user_manual', 34, '4.2 Réactifs')], RuleStatus::Validated, [1, 1], 'all', ['Vérifiez la date de péremption du réactif en place.', 'Ne relancez pas de série patient avant l’avis du technicien.']],
            ['R-BIO-002', 'BIO', 'Obstruction de l’aiguille de prélèvement', [$c('symptom', 'error_code'), $c('answer.aspiration_error', 'yes')], [$check('Inspecter et nettoyer l’aiguille de prélèvement', 'service_manual', 63, '7.3 Aiguille de prélèvement')], RuleStatus::Validated, [1, 1], 'technician', []],
            ['R-BIO-003', 'BIO', 'Fuite du circuit hydraulique', [$c('symptom', 'leak')], [$check('Repérer l’origine de la fuite (raccords, vannes)', 'service_manual', 70, '7.5 Circuit hydraulique')], RuleStatus::Validated, [1, 0], 'all', ['Coupez l’appareil et essuyez le liquide avec des gants.']],
            ['R-STE-001', 'STE', 'Défaut de vide (joint de porte ou pompe à vide)', [$c('symptom', 'cycle_stop'), $c('answer.vacuum_error', 'yes')], [$check('Réaliser un test de vide', 'service_manual', 41, '5.4 Test de vide')], RuleStatus::Draft, [0, 1], 'technician', []],
            ['R-STE-002', 'STE', 'Joint de porte défectueux', [$c('symptom', 'leak'), $c('answer.door_seal', 'yes')], [$check('Contrôler et remplacer le joint de porte', 'service_manual', 38, '5.2 Joint de porte')], RuleStatus::Validated, [1, 0], 'technician', []],
            ['R-STE-003', 'STE', 'Cycle interrompu par une coupure d’alimentation', [$c('symptom', 'cycle_stop'), $c('answer.recent_power_cut', 'yes')], [$check('Consulter le journal des cycles et relancer un cycle à vide', 'user_manual', 22, '3.5 Reprise après coupure')], RuleStatus::Validated, [1, 0], 'all', ['Ne réutilisez pas la charge interrompue : elle n’est pas stérile.']],
            ['R-MIC-001', 'MIC', 'Défaut de régulation de température', [$c('symptom', 'other'), $c('answer.temperature_out', 'yes')], [$check('Contrôler la sonde de température avec un thermomètre étalon', 'service_manual', 30, '4.1 Régulation')], RuleStatus::Validated, [1, 0], 'technician', []],
            ['R-PRE-001', 'PRE', 'Rotor déséquilibré (chargement des tubes)', [$c('symptom', 'abnormal_noise'), $c('answer.load_balanced', 'no')], [$check('Rééquilibrer la charge et relancer', 'user_manual', 15, '2.4 Chargement')], RuleStatus::Validated, [1, 0], 'all', ['Arrêtez le cycle et rééquilibrez les tubes (opposés deux à deux).']],
            ['R-PRE-002', 'PRE', 'Usure des balais du moteur ou des roulements', [$c('symptom', 'abnormal_noise'), $c('answer.load_balanced', 'yes')], [$check('Contrôler l’usure des balais du moteur', 'service_manual', 27, '5.1 Moteur')], RuleStatus::Validated, [1, 0], 'technician', []],
        ];

        $summaries = [
            'R-HEM-001' => 'Ne démarre pas · voyant allumé',
            'R-HEM-002' => 'Bruit anormal · résultats incohérents',
            'R-HEM-004' => 'Ne démarre pas · voyant éteint · secteur disponible',
            'R-HEM-005' => 'Ne démarre pas · voyant éteint',
            'R-HEM-007' => 'Résultats incohérents · contrôle hors limites',
            'R-BIO-001' => 'Résultats incohérents · réactif changé',
            'R-BIO-002' => 'Erreur d’aspiration · code affiché',
            'R-BIO-003' => 'Fuite',
            'R-STE-001' => 'Cycle interrompu · défaut de vide',
            'R-STE-002' => 'Fuite · joint de porte usé',
            'R-STE-003' => 'Cycle interrompu · coupure de courant',
            'R-MIC-001' => 'Température hors consigne',
            'R-PRE-001' => 'Bruit anormal · charge déséquilibrée',
            'R-PRE-002' => 'Bruit anormal · charge équilibrée',
        ];

        foreach ($diagnostic as [$code, $catCode, $title, $conditions, $checks, $status, [$maj, $min], $level, $advice]) {
            $rule = Rule::create([
                'code' => $code, 'type' => RuleType::Diagnostic, 'category_id' => $cat[$catCode], 'title' => $title,
                'summary' => $summaries[$code] ?? $this->summary($conditions), 'status' => $status, 'version_major' => $maj, 'version_minor' => $min,
                'conditions' => $conditions, 'actions' => ['checks' => $checks, 'user_advice' => $advice],
                'recommendation_level' => $level, 'notify_technician' => true,
                'source' => collect($checks)->pluck('section')->filter()->map(fn ($s) => (str_contains($checks[0]['document_type'] ?? '', 'user') ? 'Manuel d’utilisation' : 'Manuel de service').', section '.$s)->first(),
            ]);
            $this->versions($rule, $maj, $min);
        }

        $priority = [
            ['P-01', 'Question : priorité faible', [$c('type', 'question')], Priority::Low],
            ['P-02', 'Équipement critique à l’arrêt : urgente', [$c('criticality', 'high'), $c('impact', 'full_stop')], Priority::Urgent],
            ['P-03', 'Équipement critique dégradé : élevée', [$c('criticality', 'high'), $c('impact', 'degraded')], Priority::High],
            ['P-04', 'Arrêt complet : élevée', [$c('impact', 'full_stop')], Priority::High],
            ['P-05', 'Gêne mineure : faible', [$c('impact', 'minor')], Priority::Low],
        ];
        foreach ($priority as [$code, $title, $conditions, $p]) {
            $rule = Rule::create([
                'code' => $code, 'type' => RuleType::Priority, 'title' => $title, 'summary' => $this->summary($conditions),
                'status' => RuleStatus::Validated, 'version_major' => 1, 'version_minor' => 0,
                'conditions' => $conditions, 'actions' => ['priority' => $p->value], 'source' => 'Cahier des charges v2',
            ]);
            $this->versions($rule, 1, 0);
        }

        $alerts = [
            ['A-01', 'Alerte 15 jours avant l’échéance', 'Maintenance préventive', ['event' => 'preventive_before', 'days' => 15]],
            ['A-02', 'Alerte le jour de l’échéance', 'Maintenance préventive', ['event' => 'preventive_due']],
            ['A-03', 'Alerte quotidienne tant qu’une échéance dépassée n’est pas enregistrée', 'Maintenance préventive', ['event' => 'preventive_overdue']],
            ['A-04', 'Panne récurrente : 3 signalements en 60 jours', 'Signalements', ['event' => 'recurring_failure', 'threshold' => 3, 'days' => 60]],
            ['A-05', 'Stock d’une pièce sous le seuil minimal', 'Pièces de rechange', ['event' => 'low_stock']],
        ];
        foreach ($alerts as [$code, $title, $summary, $actions]) {
            Rule::create([
                'code' => $code, 'type' => RuleType::Alert, 'title' => $title, 'summary' => $summary,
                'status' => RuleStatus::Validated, 'version_major' => 1, 'version_minor' => 0,
                'conditions' => [], 'actions' => $actions, 'source' => 'Cahier des charges v2',
            ]);
        }

        foreach ([
            ['new_report', 'Nouveau signalement', true, true, false],
            ['urgent_request', 'Demande urgente', true, true, true],
            ['not_covered', 'Système incapable de conclure', true, true, false],
            ['preventive_due', 'Échéance préventive', true, true, false],
            ['technician_reply', 'Réponse du technicien', true, false, false],
            ['status_change', 'Changement de statut', true, false, false],
            ['low_stock', 'Seuil minimal de pièce atteint', true, false, false],
        ] as [$event, $label, $platform, $email, $sms]) {
            NotificationChannel::create(compact('event', 'label', 'platform', 'email', 'sms'));
        }

        Setting::put('ruleset_version', '1.3');
        Setting::put('alert_days_before', 15);
        Setting::put('alert_on_due_day', true);
        Setting::put('alert_daily_overdue', true);
        Setting::put('urgent_response_hours', 4);
    }

    private function summary(array $conditions): string
    {
        $evaluator = app(ConditionEvaluator::class);

        return collect($conditions)->map(fn ($c) => $evaluator->valueLabel($c['field'], $c['value']))
            ->map(fn ($l, $i) => $i === 0 ? $l : mb_strtolower($l))->implode(' · ');
    }

    private function versions(Rule $rule, int $major, int $minor): void
    {
        // Historique plausible des versions (v1.0 → v1.2 pour R-HEM-004, etc.).
        $start = $major === 0 ? 1 : 0;
        for ($m = $start; $m <= $minor; $m++) {
            $rule->versions()->create([
                'version' => "v{$major}.{$m}",
                'status' => $m === $minor ? $rule->status->value : RuleStatus::Validated->value,
                'snapshot' => $rule->snapshot(),
                'change_note' => $m === $start ? 'Création' : 'Précision des vérifications',
                'created_at' => now()->subDays(80 - $m * 12),
            ]);
        }
    }
}
