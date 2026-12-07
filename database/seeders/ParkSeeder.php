<?php

namespace Database\Seeders;

use App\Enums\Criticality;
use App\Enums\DocumentType;
use App\Enums\EquipmentStatus;
use App\Enums\Role;
use App\Models\Document;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\Organization;
use App\Models\PreventivePlan;
use App\Models\SparePart;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Établissements, comptes, parc de 48 équipements, documents, plans préventifs, pièces.
 * Noms, sites et références fictifs (comme dans la maquette) : à remplacer par les données réelles.
 */
class ParkSeeder extends Seeder
{
    public const DEMO_PASSWORD = 'Medica@2026';

    public function run(): void
    {
        $a = Organization::create(['name' => 'Laboratoire du Site A', 'short_name' => 'Site A', 'city' => 'Ouagadougou', 'address' => '[adresse à compléter]', 'contact_name' => 'F. Compaoré', 'contact_phone' => '+226 70 00 00 01']);
        $b = Organization::create(['name' => 'Laboratoire du Site B', 'short_name' => 'Site B', 'city' => 'Bobo-Dioulasso', 'address' => '[adresse à compléter]', 'contact_name' => 'S. Traoré', 'contact_phone' => '+226 70 00 00 02']);
        $c = Organization::create(['name' => 'Laboratoire du Site C', 'short_name' => 'Site C', 'city' => 'Koudougou', 'address' => '[adresse à compléter]', 'contact_name' => 'M. Kaboré', 'contact_phone' => '+226 70 00 00 03']);

        $users = [
            ['Administrateur MEDICA', 'admin', 'admin@medicafaso.bf', Role::Admin, null, true, '+226 70 00 00 09'],
            ['K. Sawadogo', 'k.sawadogo', 'k.sawadogo@medicafaso.bf', Role::Manager, null, true, '+226 70 00 00 10'],
            ['A. Ouédraogo', 'a.ouedraogo', 'a.ouedraogo@medicafaso.bf', Role::Technician, null, true, '+226 70 00 00 11'],
            ['F. Compaoré', 'f.compaore', 'f.compaore@site-a.bf', Role::User, $a->id, true, '+226 70 00 00 01'],
            ['S. Traoré', 's.traore', 's.traore@site-b.bf', Role::User, $b->id, true, '+226 70 00 00 02'],
            ['M. Kaboré', 'm.kabore', 'm.kabore@site-c.bf', Role::User, $c->id, false, '+226 70 00 00 03'],
        ];
        foreach ($users as [$name, $username, $email, $role, $org, $active, $phone]) {
            User::create([
                'name' => $name, 'username' => $username, 'email' => $email, 'role' => $role, 'phone' => $phone,
                'organization_id' => $org, 'is_active' => $active, 'password' => self::DEMO_PASSWORD,
            ])->forceFill(['last_login_at' => $active ? now()->subHours(rand(1, 30)) : Carbon::create(2026, 10, 2, 9)])->save();
        }

        $cat = EquipmentCategory::query()->pluck('id', 'name');
        $today = Carbon::today();

        // Les 8 équipements de la maquette, avec leurs états et échéances.
        $main = [
            ['EQ-0012', 'Automate d’hématologie', 'Hématologie', $a, Criticality::High, EquipmentStatus::InService, 'Élevée — arrêt des analyses', [3, 'Entretien et calibration', 9, 'Manuel de service, ch. 8']],
            ['EQ-0007', 'Automate de biochimie', 'Biochimie', $a, Criticality::High, EquipmentStatus::InService, 'Élevée — arrêt des analyses', [3, 'Entretien et calibration', 5, 'Manuel de service, ch. 8']],
            ['EQ-0015', 'Autoclave', 'Stérilisation', $b, Criticality::High, EquipmentStatus::InService, 'Élevée — stérilisation impossible', [6, 'Contrôle des joints et test de vide', -3, 'Manuel de service, ch. 5']],
            ['EQ-0024', 'Analyseur d’électrolytes', 'Biochimie', $b, Criticality::High, EquipmentStatus::InService, null, [3, 'Remplacement des électrodes', 15, 'Manuel de service, ch. 6']],
            ['EQ-0021', 'Hotte de sécurité microbiologique', 'Sécurité biologique', $b, Criticality::Medium, EquipmentStatus::InService, null, [12, 'Contrôle des filtres et du flux', 53, 'Norme EN 12469']],
            ['EQ-0009', 'Incubateur', 'Microbiologie', $a, Criticality::Medium, EquipmentStatus::InService, null, [12, 'Contrôle de la régulation de température', 74, 'Manuel de service, ch. 4']],
            ['EQ-0018', 'Réfrigérateur de laboratoire', 'Conservation', $c, Criticality::Medium, EquipmentStatus::InService, null, [12, 'Contrôle de la température et dégivrage', 110, 'Manuel d’utilisation, ch. 5']],
            ['EQ-0003', 'Centrifugeuse de paillasse', 'Préparation', $c, Criticality::Low, EquipmentStatus::InService, null, [12, 'Contrôle de la vitesse et du frein', 4, 'Manuel de service, ch. 5']],
        ];

        $others = [
            ['Automate d’hématologie', 'Hématologie', Criticality::High], ['Automate de biochimie', 'Biochimie', Criticality::High],
            ['Spectrophotomètre', 'Biochimie', Criticality::Medium], ['Lecteur de microplaques', 'Biochimie', Criticality::Medium],
            ['Analyseur de gaz du sang', 'Biochimie', Criticality::High], ['Coagulomètre', 'Hématologie', Criticality::High],
            ['Microscope binoculaire', 'Microbiologie', Criticality::Low], ['Étuve bactériologique', 'Microbiologie', Criticality::Medium],
            ['Bain-marie', 'Préparation', Criticality::Low], ['Agitateur de tubes', 'Préparation', Criticality::Low],
            ['Centrifugeuse réfrigérée', 'Préparation', Criticality::Medium], ['Congélateur −20 °C', 'Conservation', Criticality::Medium],
            ['Congélateur −80 °C', 'Conservation', Criticality::High], ['Poupinel (four Pasteur)', 'Stérilisation', Criticality::Medium],
            ['Distillateur d’eau', 'Préparation', Criticality::Low], ['Balance de précision', 'Préparation', Criticality::Low],
            ['pH-mètre', 'Biochimie', Criticality::Low], ['Hotte à flux laminaire', 'Sécurité biologique', Criticality::Medium],
            ['Lecteur de glycémie', 'Biochimie', Criticality::Low], ['Compteur de cellules', 'Hématologie', Criticality::Medium],
        ];

        $all = [];
        foreach ($main as [$code, $name, $category, $org, $crit, $status, $note, $plan]) {
            $all[] = [$code, $name, $category, $org, $crit, $status, $note, $plan];
        }
        // 40 équipements complémentaires (EQ-0025 à EQ-0064) pour atteindre les 48 de la maquette.
        $orgs = [$a, $b, $c];
        foreach (range(0, 39) as $i) {
            [$name, $category, $crit] = $others[$i % count($others)];
            $code = 'EQ-'.str_pad((string) (25 + $i), 4, '0', STR_PAD_LEFT);
            $all[] = [$code, $name, $category, $orgs[$i % 3], $crit, EquipmentStatus::InService, null, [$i % 2 ? 6 : 12, 'Entretien général et contrôle de fonctionnement', 20 + $i * 7, null]];
        }

        $makers = ['Fabricant A', 'Fabricant B', 'Fabricant C', 'Fabricant D'];
        foreach ($all as $i => [$code, $name, $category, $org, $crit, $status, $note, $plan]) {
            $acquired = $today->copy()->subMonths(10 + ($i * 3) % 60);
            $equipment = Equipment::create([
                'code' => $code, 'name' => $name, 'category_id' => $cat[$category], 'organization_id' => $org->id,
                'service' => in_array($category, ['Stérilisation']) ? 'Stérilisation centrale' : 'Laboratoire',
                'location' => $i < 8 ? 'Salle '.(($i % 4) + 1) : null,
                'manufacturer' => $i % 9 === 4 ? null : $makers[$i % 4],
                'model' => $i % 9 === 4 ? null : 'Modèle '.chr(65 + $i % 6).'-'.(100 + $i * 10),
                'serial_number' => $i % 7 === 3 ? null : 'SN-'.substr($code, 3).'-'.(2020 + $i % 6),
                'acquired_at' => $acquired,
                'installed_at' => $acquired->copy()->addDays(14),
                'supplier' => 'MEDICA FASO',
                'warranty_ends_at' => $i % 5 === 1 ? null : $acquired->copy()->addYears(2),
                'maintenance_contract' => $i % 3 === 0 ? 'Contrat préventif annuel' : null,
                'criticality' => $crit, 'criticality_note' => $note, 'status' => $status,
            ]);

            [$months, $operation, $dueInDays, $reference] = $plan;
            $next = $today->copy()->addDays($dueInDays);
            PreventivePlan::create([
                'equipment_id' => $equipment->id, 'operation' => $operation, 'periodicity_months' => $months,
                'next_due_at' => $next, 'last_done_at' => $next->copy()->subMonthsNoOverflow($months), 'reference' => $reference,
            ]);
        }

        $this->documents();
        $this->parts();
    }

    private function documents(): void
    {
        $hem = Equipment::query()->where('code', 'EQ-0012')->first();
        $service = Document::create(['equipment_id' => $hem->id, 'type' => DocumentType::ServiceManual, 'title' => 'Manuel de service', 'version' => '[x]', 'pages' => 182]);
        $userManual = Document::create(['equipment_id' => $hem->id, 'type' => DocumentType::UserManual, 'title' => 'Manuel d’utilisation', 'pages' => 64]);
        Document::create(['equipment_id' => $hem->id, 'type' => DocumentType::Datasheet, 'title' => 'Fiche technique', 'pages' => 2]);
        Document::create(['equipment_id' => $hem->id, 'type' => DocumentType::InstallationReport, 'title' => 'Rapport d’installation', 'pages' => 3, 'note' => 'signé']);

        foreach ([
            [$service, 47, '6.2 Alimentation électrique', 'Avant toute intervention, procéder à la vérification de l’alimentation secteur, puis contrôler l’état du fusible principal situé à l’arrière de l’appareil. Remplacer uniquement par un fusible de même calibre (temporisé 2 A). Couper l’alimentation et débrancher le câble secteur avant d’ouvrir le porte-fusible.'],
            [$service, 49, '6.4 Diagnostic de l’alimentation', 'Si le voyant d’alimentation reste éteint, mesurer la tension en sortie du bloc d’alimentation conformément au tableau 6-3. Une tension absente ou hors tolérance indique un défaut du bloc d’alimentation, qui doit être remplacé.'],
            [$service, 52, '6.6 Carte de commande', 'Lorsque le voyant est allumé mais que l’écran reste noir, vérifier les connexions de la carte de commande et consulter les codes de démarrage.'],
            [$service, 120, '8.1 Calibration', 'La calibration complète est recommandée après tout remplacement de pièce du circuit de mesure et selon la périodicité trimestrielle.'],
            [$userManual, 12, '2.3 Mise sous tension', 'L’utilisateur doit vérifier que le câble d’alimentation est correctement branché avant de contacter le service technique. Si l’appareil ne démarre pas, ne pas l’ouvrir.'],
            [$userManual, 30, '3.4 Contrôle qualité', 'Passer les contrôles qualité chaque matin avant la première série. Un contrôle hors limites impose de suspendre les analyses patient.'],
        ] as [$doc, $page, $section, $content]) {
            $doc->pageContents()->create(['page_number' => $page, 'section' => $section, 'content' => $content]);
        }

        $bio = Equipment::query()->where('code', 'EQ-0007')->first();
        $bioService = Document::create(['equipment_id' => $bio->id, 'type' => DocumentType::ServiceManual, 'title' => 'Manuel de service', 'version' => '[x]', 'pages' => 210]);
        $bioService->pageContents()->create(['page_number' => 63, 'section' => '7.3 Aiguille de prélèvement', 'content' => 'En cas d’erreur d’aspiration répétée, inspecter l’aiguille de prélèvement, la nettoyer selon la procédure et vérifier l’étanchéité du circuit.']);
        $bioUser = Document::create(['equipment_id' => $bio->id, 'type' => DocumentType::UserManual, 'title' => 'Manuel d’utilisation', 'pages' => 96]);
        $bioUser->pageContents()->create(['page_number' => 34, 'section' => '4.2 Réactifs', 'content' => 'Vérifier le numéro de lot et la date de péremption de chaque réactif. Un réactif mal reconstitué entraîne des résultats incohérents sur les contrôles.']);

        $auto = Equipment::query()->where('code', 'EQ-0015')->first();
        $autoService = Document::create(['equipment_id' => $auto->id, 'type' => DocumentType::ServiceManual, 'title' => 'Manuel de service', 'pages' => 140]);
        $autoService->pageContents()->create(['page_number' => 38, 'section' => '5.2 Joint de porte', 'content' => 'Contrôler visuellement le joint de porte à chaque maintenance. Un joint usé provoque des fuites de vapeur et des défauts de vide.']);
        $autoService->pageContents()->create(['page_number' => 41, 'section' => '5.4 Test de vide', 'content' => 'Le test de vide permet de vérifier l’étanchéité de la chambre. Code E05 : cycle interrompu, vérifier l’alimentation et le vide.']);
        Document::create(['equipment_id' => $auto->id, 'type' => DocumentType::Procedure, 'title' => 'Procédure de chargement', 'pages' => 4]);
    }

    private function parts(): void
    {
        $eq = Equipment::query()->pluck('id', 'code');
        foreach ([
            // Stocks initiaux : l'historique d'interventions en consomme une partie.
            ['Fusible temporisé 2 A', 3, 3, ['EQ-0012', 'EQ-0007']],
            ['Joint de porte', 4, 1, ['EQ-0015']],
            ['Électrode de référence', 2, 1, ['EQ-0024']],
            ['Lampe UV', 2, 1, ['EQ-0021']],
            ['Balais de moteur', 4, 2, ['EQ-0003']],
        ] as [$name, $qty, $min, $codes]) {
            $part = SparePart::create(['reference' => '[réf.]', 'name' => $name, 'quantity' => $qty, 'min_threshold' => $min]);
            $part->equipment()->sync(collect($codes)->map(fn ($c) => $eq[$c])->all());
            if ($qty > 0) {
                $part->movements()->create(['quantity' => $qty, 'reason' => 'Stock initial', 'created_at' => now()->subDays(90)]);
            }
        }
    }
}
