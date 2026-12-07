<?php

namespace Database\Seeders;

use App\Enums\RequestStatus;
use App\Models\Equipment;
use App\Models\Intervention;
use App\Models\MaintenanceRequest;
use App\Models\SparePart;
use App\Models\User;
use App\Services\InterventionRecorder;
use App\Services\RequestWorkflow;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Historique d'activité généré en rejouant le vrai workflow dans le passé
 * (Carbon::setTestNow) : signalement, analyse du système expert, décision,
 * intervention, clôture. Les chronologies et statistiques sont donc cohérentes.
 */
class ActivitySeeder extends Seeder
{
    private RequestWorkflow $workflow;

    private InterventionRecorder $recorder;

    private User $tech;

    public function run(RequestWorkflow $workflow, InterventionRecorder $recorder): void
    {
        $this->workflow = $workflow;
        $this->recorder = $recorder;
        $this->tech = User::query()->where('username', 'a.ouedraogo')->firstOrFail();
        $now = Carbon::now();

        // Maintenance préventive passée de l'automate d'hématologie.
        $this->preventiveHistory('EQ-0012', $now->copy()->subDays(95), 'Nettoyage, contrôle des aiguilles de prélèvement, calibration. Conforme.');
        $this->preventiveHistory('EQ-0015', $now->copy()->subDays(200), 'Contrôle des joints, test de vide. Conforme.');

        // 34 demandes passées, toutes clôturées.
        foreach ($this->history($now) as $s) {
            $this->replay($s);
        }

        // Demandes en cours (écrans « Demandes » et « Tableau de bord » de la maquette).
        $this->openRequests($now);

        Carbon::setTestNow();
        auth()->forgetUser();
    }

    private function history(Carbon $now): array
    {
        $fuse = SparePart::query()->where('name', 'Fusible temporisé 2 A')->value('id');
        $seal = SparePart::query()->where('name', 'Joint de porte')->value('id');
        $electrode = SparePart::query()->where('name', 'Électrode de référence')->value('id');
        $brushes = SparePart::query()->where('name', 'Balais de moteur')->value('id');

        $catalog = [
            'centrifuge' => ['EQ-0003', ['abnormal_noise'], ['load_balanced' => 'no'], 'minor', 'Bruit fort au démarrage de la centrifugation.', null, 'Rotor déséquilibré (chargement des tubes)', 'Rééquilibrage de la charge, contrôle du rotor. Essai conforme.', []],
            'aspiration' => ['EQ-0007', ['error_code'], ['aspiration_error' => 'yes'], 'degraded', 'Message d’erreur d’aspiration sur plusieurs échantillons.', 'E-ASP 12', 'Obstruction de l’aiguille de prélèvement', 'Nettoyage et décolmatage de l’aiguille de prélèvement. Contrôles conformes.', []],
            'seal' => ['EQ-0015', ['leak'], ['door_seal' => 'yes'], 'degraded', 'Fuite de vapeur au niveau de la porte pendant le cycle.', null, 'Joint de porte défectueux', 'Remplacement du joint de porte, test de vide conforme.', [[$seal, 1]]],
            'incubator' => ['EQ-0009', ['other'], ['temperature_out' => 'yes'], 'degraded', 'La température affichée monte à 39 °C au lieu de 37 °C.', null, 'Défaut de régulation de température', 'Recalibration de la sonde de température, contrôle sur 24 h conforme.', []],
            'reagent' => ['EQ-0007', ['inconsistent_results'], ['reagent_changed' => 'yes'], 'degraded', 'Contrôles hors limites après changement de flacon.', null, 'Réactif mal reconstitué ou périmé', 'Reconstitution d’un nouveau flacon de réactif, contrôles conformes.', []],
            'electrode' => ['EQ-0024', ['inconsistent_results', 'other'], [], 'degraded', 'Valeurs de potassium instables, dérive en cours de série.', null, 'Électrode de référence usée', 'Remplacement de l’électrode de référence, calibration.', [[$electrode, 1]]],
            'fuse_bio' => ['EQ-0007', ['no_start'], [], 'full_stop', 'L’automate ne s’allume plus ce matin.', null, 'Fusible principal grillé', 'Remplacement du fusible principal. Essai d’un cycle complet conforme.', [[$fuse, 1]]],
            'brushes' => ['EQ-0003', ['abnormal_noise'], ['load_balanced' => 'yes'], 'minor', 'Grincement en fin de cycle malgré une charge équilibrée.', null, 'Usure des balais du moteur ou des roulements', 'Contrôle des balais : usure dans la tolérance, nettoyage du moteur.', []],
            'hood' => ['EQ-0021', ['error_code'], [], 'degraded', 'Voyant de filtre allumé en permanence.', '[code affiché]', 'Préfiltre colmaté', 'Remplacement du préfiltre, contrôle du flux conforme.', []],
            'fridge' => ['EQ-0018', ['other'], [], 'minor', 'Givre important dans le compartiment.', null, 'Dégivrage nécessaire', 'Dégivrage complet et nettoyage du joint.', []],
        ];

        $generic = Equipment::query()->where('code', '>=', 'EQ-0025')->orderBy('code')->pluck('code')->all();
        $users = ['f.compaore', 's.traore'];
        $scenarios = [];

        // 20 demandes entre J-170 et J-35 (dont 2 sur l'automate d'hématologie), puis 14 dans les 30 derniers jours.
        $offsets = array_merge(
            array_map(fn ($i) => 170 - $i * 7, range(0, 19)),
            array_map(fn ($i) => 29 - $i * 1.6, range(0, 13)),
        );
        $keys = array_keys($catalog);
        foreach ($offsets as $i => $days) {
            $at = $now->copy()->subMinutes((int) round($days * 1440))->setTime(8 + $i % 8, ($i * 13) % 60);

            if ($i === 16) { // ≈ J-58 : arrêt de l'automate d'hématologie
                $scenarios[] = ['at' => $at, 'code' => 'EQ-0012', 'symptoms' => ['cycle_stop'], 'answers' => ['recent_power_cut' => 'yes'], 'impact' => 'degraded',
                    'description' => 'Arrêt en cours d’analyse juste après une coupure de courant.', 'error_code' => null,
                    'diagnosis' => 'Arrêt sur coupure de courant', 'operations' => 'Redémarrage contrôlé, vérification de l’intégrité des données, essai conforme.',
                    'parts' => [], 'reporter' => 'f.compaore', 'resolve_after' => 6];

                continue;
            }
            if ($i === 18) { // ≈ J-44 : fusible grillé (base du raisonnement de DEM-041)
                $scenarios[] = ['at' => $at, 'code' => 'EQ-0012', 'symptoms' => ['no_start'], 'answers' => ['power_led' => 'off', 'mains_available' => 'yes', 'cable_plugged' => 'yes'], 'impact' => 'full_stop',
                    'description' => 'L’automate ne démarre pas, voyant d’alimentation éteint.', 'error_code' => null,
                    'diagnosis' => 'Défaut de la chaîne d’alimentation (fusible ou bloc d’alimentation)', 'operations' => 'Remplacement du fusible d’alimentation. Essais de fonctionnement conformes.',
                    'parts' => [[$fuse, 1]], 'reporter' => 'f.compaore', 'resolve_after' => 20, 'confirm' => true];

                continue;
            }

            $useCatalog = $i % 3 !== 2;
            if ($useCatalog) {
                [$code, $symptoms, $answers, $impact, $description, $error, $diagnosis, $operations, $parts] = $catalog[$keys[$i % count($keys)]];
            } else {
                $code = $generic[$i % count($generic)];
                [$symptoms, $answers, $impact, $description, $error, $diagnosis, $operations, $parts] = [['other'], [], 'minor', 'Comportement inhabituel signalé par l’utilisateur.', null, 'Réglage hors tolérance', 'Réglage et contrôle de fonctionnement. Conforme.', []];
            }
            $equipment = Equipment::query()->where('code', $code)->with('organization')->first();
            $reporter = $equipment->organization->short_name === 'Site B' ? 's.traore' : 'f.compaore';

            $scenarios[] = [
                'at' => $at, 'code' => $code, 'symptoms' => $symptoms, 'answers' => $answers, 'impact' => $impact,
                'description' => $description, 'error_code' => $error, 'diagnosis' => $diagnosis, 'operations' => $operations,
                'parts' => $parts, 'reporter' => $i % 5 === 4 ? null : $reporter, 'resolve_after' => 4 + ($i % 6) * 9,
                'confirm' => $i % 4 !== 3, 'partial' => $i === 7,
            ];
        }

        return $scenarios;
    }

    /** Rejoue un signalement complet dans le passé. */
    private function replay(array $s, bool $close = true): MaintenanceRequest
    {
        Carbon::setTestNow($s['at']);
        $equipment = Equipment::query()->where('code', $s['code'])->with('organization')->firstOrFail();
        $reporter = $s['reporter'] ? User::query()->where('username', $s['reporter'])->first() : null;
        auth()->setUser($reporter ?? $this->tech);

        $request = $this->workflow->create([
            'type' => $s['type'] ?? 'report',
            'symptoms' => $s['symptoms'] ?? [],
            'description' => $s['description'],
            'error_code' => $s['error_code'] ?? null,
            'occurred_at' => $s['at']->copy()->subMinutes($s['occurred_minutes'] ?? 30 + (crc32($s['code'].$s['at']) % 2400))->toDateTimeString(),
            'impact' => $s['impact'] ?? null,
            'answers' => $s['answers'] ?? [],
            'reporter_name' => $reporter ? null : 'Infirmier de garde',
            'reporter_phone' => $reporter ? null : '+226 70 11 22 33',
        ], $equipment, $equipment->organization, $reporter, $reporter ? 'web' : 'qr');

        if (! $close) {
            return $request;
        }

        $request->refresh()->load('latestAnalysis.hypotheses');
        $analysis = $request->latestAnalysis;
        auth()->setUser($this->tech);

        if ($analysis && $analysis->is_covered) {
            Carbon::setTestNow($s['at']->copy()->addMinutes(50));
            $first = $analysis->hypotheses->first();
            $this->workflow->decide($analysis, ($s['confirm'] ?? true)
                ? ['decision' => 'confirm', 'hypothesis_id' => $first->id, 'comment' => null]
                : ['decision' => 'correct', 'hypothesis_id' => null, 'other_cause' => $s['diagnosis'], 'comment' => 'Cause différente constatée sur place.'], $this->tech);
        }

        Carbon::setTestNow($s['at']->copy()->addHours($s['resolve_after']));
        $partial = $s['partial'] ?? false;
        $this->recorder->record([
            'maintenance_request_id' => $request->id,
            'performed_at' => Carbon::now()->toDateString(),
            'type' => 'corrective',
            'initial_problem' => $s['description'],
            'diagnosis' => $s['diagnosis'],
            'checks' => [],
            'operations' => $s['operations'],
            'parts' => array_map(fn ($p) => ['spare_part_id' => $p[0], 'quantity' => $p[1]], $s['parts']),
            'result' => $partial ? 'partial' : 'resolved',
            'recommendations' => $s['code'] === 'EQ-0012' && ($s['parts'] ?? []) ? 'Surveiller l’alimentation électrique : coupures fréquentes sur le site.' : null,
            'feedback' => $analysis?->is_covered ? (($s['confirm'] ?? true) ? 'correct' : 'incomplete') : 'new_case',
            'feedback_rule_id' => $analysis?->hypotheses->first()?->rule_id,
        ], $equipment, $this->tech, close: ! $partial);

        if ($partial) {
            // Suivi puis clôture deux jours plus tard.
            Carbon::setTestNow(Carbon::now()->addDays(2));
            $this->recorder->record([
                'maintenance_request_id' => $request->id, 'performed_at' => Carbon::now()->toDateString(), 'type' => 'corrective',
                'diagnosis' => $s['diagnosis'], 'operations' => 'Contrôle de suivi : fonctionnement normal.', 'result' => 'resolved',
            ], $equipment, $this->tech, close: true);
        }

        return $request;
    }

    private function openRequests(Carbon $now): void
    {
        // Question résolue : procédure de dégivrage (réponse du technicien).
        Carbon::setTestNow($now->copy()->subDays(6)->setTime(13, 50));
        $fridge = Equipment::query()->where('code', 'EQ-0018')->with('organization')->first();
        $kabore = User::query()->where('username', 'm.kabore')->first();
        auth()->setUser($kabore);
        $q = $this->workflow->create(['type' => 'question', 'description' => 'Quelle est la procédure de dégivrage du réfrigérateur de laboratoire ?', 'summary' => 'Procédure de dégivrage du réfrigérateur ?'], $fridge, $fridge->organization, $kabore, 'web');
        Carbon::setTestNow($now->copy()->subDays(6)->setTime(14, 20));
        auth()->setUser($this->tech);
        $this->workflow->addMessage($q, 'Débranchez l’appareil, transférez les produits dans le réfrigérateur de secours, laissez la porte ouverte 2 h puis nettoyez le joint. La procédure est au chapitre 5 du manuel d’utilisation.', $this->tech);
        $this->workflow->resolve($q->refresh(), $this->tech);

        // DEM-038 · hotte : aucune règle applicable (cas non couvert).
        $this->replay(['at' => $now->copy()->subDays(3)->setTime(9, 10), 'code' => 'EQ-0021', 'symptoms' => ['error_code', 'other'], 'answers' => [],
            'impact' => 'degraded', 'description' => 'L’alarme de flux d’air se déclenche puis s’arrête, plusieurs fois par heure.', 'error_code' => '[code affiché]',
            'reporter' => 's.traore'], close: false);

        // DEM-039 · biochimie : le technicien demande une précision.
        $r39 = $this->replay(['at' => $now->copy()->subDays(2)->setTime(10, 5), 'code' => 'EQ-0007', 'symptoms' => ['inconsistent_results'], 'answers' => ['reagent_changed' => 'unknown'],
            'impact' => 'degraded', 'description' => 'Résultats incohérents sur le contrôle de ce matin.', 'reporter' => 'f.compaore'], close: false);
        Carbon::setTestNow($now->copy()->subDays(2)->setTime(11, 30));
        auth()->setUser($this->tech);
        $a39 = $r39->refresh()->latestAnalysis;
        $this->workflow->decide($a39, ['decision' => 'request_info', 'hypothesis_id' => null,
            'comment' => 'Pouvez-vous vérifier si un flacon de réactif a été changé hier, et me donner son numéro de lot ?'], $this->tech);

        // DEM-040 · autoclave : hypothèse confirmée, intervention en cours.
        $r40 = $this->replay(['at' => $now->copy()->subDays(1)->setTime(8, 40), 'code' => 'EQ-0015', 'symptoms' => ['cycle_stop', 'error_code'], 'answers' => ['recent_power_cut' => 'yes', 'vacuum_error' => 'unknown'],
            'impact' => 'degraded', 'description' => 'Cycle interrompu, code E05.', 'error_code' => 'E05', 'reporter' => 's.traore'], close: false);
        Carbon::setTestNow($now->copy()->subDays(1)->setTime(9, 5));
        auth()->setUser($this->tech);
        $a40 = $r40->refresh()->latestAnalysis()->with('hypotheses')->first();
        $this->workflow->decide($a40, ['decision' => 'confirm', 'hypothesis_id' => $a40->hypotheses->first()?->id, 'comment' => null], $this->tech);
        $this->workflow->changeStatus($r40->refresh(), RequestStatus::InProgress, $this->tech);

        // DEM-035 · question sur l'incubateur.
        Carbon::setTestNow($now->copy()->subHours(5));
        $compaore = User::query()->where('username', 'f.compaore')->first();
        auth()->setUser($compaore);
        $inc = Equipment::query()->where('code', 'EQ-0009')->with('organization')->first();
        $this->workflow->create(['type' => 'question', 'summary' => 'Fréquence de nettoyage recommandée ?', 'description' => 'Quelle est la fréquence de nettoyage recommandée pour l’incubateur ?'], $inc, $inc->organization, $compaore, 'web');

        // DEM-037 · centrifugeuse : bruit anormal, signalée par QR code.
        $this->replay(['at' => $now->copy()->subHours(4), 'code' => 'EQ-0003', 'symptoms' => ['abnormal_noise'], 'answers' => ['load_balanced' => 'unknown'],
            'impact' => 'minor', 'description' => 'Bruit anormal en fin de cycle.', 'reporter' => null], close: false);

        // DEM-041 · automate d'hématologie : urgente, deux hypothèses.
        $r41 = $this->replay(['at' => $now->copy()->subHours(2)->subMinutes(5), 'code' => 'EQ-0012', 'symptoms' => ['no_start'],
            'answers' => ['power_led' => 'off', 'mains_available' => 'yes', 'cable_plugged' => 'yes', 'recent_power_cut' => 'yes'],
            'impact' => 'full_stop', 'occurred_minutes' => 25, 'description' => 'À la mise sous tension, l’automate ne s’allume pas. Le voyant d’alimentation reste éteint.',
            'reporter' => 'f.compaore'], close: false);
        Carbon::setTestNow($now->copy()->subHours(1)->subMinutes(42));
        auth()->setUser($this->tech);
        $this->workflow->addMessage($r41->refresh(), 'Bien reçu. Je passe ce matin avant 11 h.', $this->tech);
    }

    private function preventiveHistory(string $code, Carbon $date, string $operations): void
    {
        $equipment = Equipment::query()->where('code', $code)->firstOrFail();
        Intervention::create([
            'equipment_id' => $equipment->id, 'technician_id' => $this->tech->id, 'performed_at' => $date->toDateString(),
            'type' => 'preventive', 'operations' => $operations, 'result' => 'resolved', 'diagnosis' => 'Maintenance préventive',
        ])->forceFill(['created_at' => $date, 'updated_at' => $date])->save();
    }
}
