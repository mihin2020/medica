<?php

namespace Tests\Feature;

use App\Enums\EquipmentStatus;
use App\Enums\RequestStatus;
use App\Models\Document;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\MaintenanceRequest;
use App\Models\Organization;
use App\Models\Rule;
use App\Models\SparePart;
use App\Models\User;
use App\Services\Expert\ExpertSystem;
use Database\Seeders\ParkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Parcours critiques de MEDICA FASO, sur la base de démonstration complète
 * (migrée et alimentée une fois, chaque test étant annulé par transaction).
 */
class PlatformTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function as(string $username): static
    {
        return $this->actingAs(User::query()->where('username', $username)->firstOrFail());
    }

    public function test_every_screen_opens_for_each_role(): void
    {
        $eq = Equipment::query()->where('code', 'EQ-0012')->firstOrFail();
        $doc = Document::query()->orderBy('id')->firstOrFail();
        $pages = [
            '/equipements', "/equipements/{$eq->code}", "/equipements/{$eq->code}/etiquette", '/documents', '/documents?q=fusible',
            "/documents/{$doc->id}?page=47", '/demandes', '/demandes/DEM-041', '/preventif', '/connaissances', '/connaissances?tab=feedback',
            '/pieces', '/notifications', '/recherche?q=automate',
        ];
        $expected = [
            'admin' => ['/tableau-de-bord' => 200, '/administration' => 200, '/administration?tab=journal' => 200, '/administration?tab=settings' => 200, '/signaler' => 200, '/equipements/nouveau' => 200, '/interventions/nouvelle?demande=DEM-041' => 403],
            'k.sawadogo' => ['/tableau-de-bord' => 200, '/administration' => 403, '/signaler' => 200, '/interventions/nouvelle' => 403],
            'a.ouedraogo' => ['/tableau-de-bord' => 403, '/administration' => 403, '/interventions/nouvelle?demande=DEM-041' => 200, '/equipements/nouveau' => 200],
            'f.compaore' => ['/tableau-de-bord' => 403, '/administration' => 403, '/signaler' => 200, '/equipements/nouveau' => 403, '/interventions/nouvelle' => 403],
        ];

        foreach ($expected as $username => $specific) {
            $this->as($username);
            foreach ($pages as $url) {
                $this->get($url)->assertOk();
            }
            foreach ($specific as $url => $status) {
                $this->get($url)->assertStatus($status);
            }
        }
    }

    public function test_home_redirects_each_role_to_its_start_page(): void
    {
        $this->as('k.sawadogo')->get('/')->assertRedirect('/tableau-de-bord');
        $this->as('a.ouedraogo')->get('/')->assertRedirect('/demandes');
        auth()->logout();
        // Sans compte : page d'accueil publique (scan d'un QR code ou connexion).
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Home'));
    }

    public function test_equipment_with_history_cannot_be_deleted_but_a_new_one_can(): void
    {
        $used = Equipment::query()->has('requests')->firstOrFail();
        $this->as('admin')->delete("/equipements/{$used->code}")->assertRedirect();
        $this->assertModelExists($used);

        $fresh = Equipment::query()->doesntHave('requests')->doesntHave('interventions')->firstOrFail();
        $this->delete("/equipements/{$fresh->code}")->assertRedirect('/equipements');
        $this->assertModelMissing($fresh);

        $other = Equipment::query()->doesntHave('requests')->doesntHave('interventions')->firstOrFail();
        $this->as('f.compaore')->delete("/equipements/{$other->code}")->assertForbidden();
    }

    public function test_configuration_is_reserved_to_admin_and_guards_deletions(): void
    {
        $this->as('k.sawadogo')->get('/configuration')->assertForbidden();
        $this->as('admin')->get('/configuration?tab=categories')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Configuration/Index')->where('tab', 'categories'));

        $usedCategory = Equipment::query()->firstOrFail()->category;
        $this->delete("/configuration/categories/{$usedCategory->id}")->assertSessionHas('error');
        $this->assertModelExists($usedCategory);

        $this->post('/configuration/categories', ['name' => 'Catégorie de test', 'code' => 'TST'])->assertSessionHasNoErrors();
        $category = EquipmentCategory::query()->where('code', 'TST')->firstOrFail();
        $this->delete("/configuration/categories/{$category->id}")->assertSessionHas('success');
        $this->assertModelMissing($category);

        $siteA = Organization::query()->where('short_name', 'Site A')->firstOrFail();
        $this->delete("/configuration/etablissements/{$siteA->id}")->assertSessionHas('error');
        $this->assertModelExists($siteA);
    }

    public function test_excel_exports_are_real_xlsx_files(): void
    {
        $this->as('admin');
        foreach (['/equipements/export', '/demandes/export', '/preventif/export'] as $url) {
            $response = $this->get($url)->assertOk();
            $this->assertStringContainsString('spreadsheetml', $response->headers->get('content-type'));
            $this->assertStringStartsWith('PK', $response->streamedContent(), "{$url} n’est pas un classeur XLSX");
        }
    }

    public function test_preventive_table_is_paginated_and_filterable_by_day(): void
    {
        $this->as('admin')->get('/preventif?range=all')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Preventive/Index')->has('plans.data')->where('plans.per_page', 10));

        $this->get('/preventif?range=all&day=pas-une-date')->assertOk();
    }

    public function test_document_metadata_can_be_edited_by_a_manager_only(): void
    {
        $doc = Document::query()->whereNotNull('equipment_id')->firstOrFail();
        $payload = ['equipment_id' => $doc->equipment_id, 'type' => $doc->type->value, 'title' => 'Manuel de service (révisé)', 'version' => 'v2'];

        $this->as('f.compaore')->put("/documents/{$doc->id}", $payload)->assertForbidden();
        $this->as('a.ouedraogo')->put("/documents/{$doc->id}", $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Manuel de service (révisé)', $doc->fresh()->title);
        $this->assertSame('v2', $doc->fresh()->version);
    }

    public function test_assistant_answers_from_the_documentation_only_and_respects_the_site_scope(): void
    {
        config(['services.anthropic.key' => null]); // aucune requête vers l'API pendant les tests

        $this->as('a.ouedraogo')->get('/assistant')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Assistant/Index')->where('enabled', false));

        $this->postJson('/assistant/question', ['question' => 'Comment remplacer le fusible ?'])
            ->assertOk()->assertJsonPath('mode', 'extract')->assertJsonStructure(['answer', 'sources' => [['n', 'document_id', 'title', 'page', 'excerpt']]]);

        $this->postJson('/assistant/question', ['question' => 'xyzzy plugh'])->assertOk()->assertJsonPath('mode', 'none');
        $this->postJson('/assistant/question', ['question' => 'a'])->assertUnprocessable();

        $siteB = Equipment::query()->whereHas('organization', fn ($o) => $o->where('short_name', 'Site B'))->firstOrFail();
        $this->as('f.compaore')->postJson('/assistant/question', ['question' => 'fusible', 'equipment' => $siteB->code])->assertNotFound();
    }

    public function test_login_by_username_and_deactivated_account_is_refused(): void
    {
        $this->post('/connexion', ['username' => 'a.ouedraogo', 'password' => ParkSeeder::DEMO_PASSWORD])->assertRedirect('/demandes');
        $this->assertAuthenticated();
        auth()->logout();

        $this->post('/connexion', ['username' => 'm.kabore', 'password' => ParkSeeder::DEMO_PASSWORD])->assertSessionHasErrors();
        $this->assertGuest();
    }

    public function test_user_only_sees_his_own_site(): void
    {
        $other = Equipment::query()->whereHas('organization', fn ($o) => $o->where('short_name', 'Site B'))->firstOrFail();
        $this->as('f.compaore')->get("/equipements/{$other->code}")->assertNotFound();
        $this->get('/demandes/DEM-038')->assertNotFound(); // autoclave du site B

        $this->get('/equipements')->assertInertia(fn (Assert $page) => $page
            ->component('Equipment/Index')
            ->where('organizations', [])
            ->where('equipment.data', fn ($rows) => collect($rows)->every(fn ($r) => $r['organization']['short_name'] === 'Site A')));
    }

    public function test_qr_scan_of_a_device_creates_an_analysed_and_assigned_request_without_account(): void
    {
        $eq = Equipment::query()->where('code', 'EQ-0003')->firstOrFail();
        $this->get("/qr/e/{$eq->qr_token}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Report')
            ->where('equipment.code', 'EQ-0003')
            ->where('organization.city', $eq->organization->city));

        $this->postJson('/qr/questions', ['token' => $eq->qr_token, 'symptoms' => ['abnormal_noise']])
            ->assertOk()->assertJsonPath('questions.0.key', 'load_balanced');

        $response = $this->post('/qr/signaler', [
            'token' => $eq->qr_token, 'type' => 'report', 'symptoms' => ['abnormal_noise'],
            'answers' => ['load_balanced' => 'no'], 'description' => 'Grincement fort en fin de cycle.',
            'impact' => 'full_stop', 'reporter_name' => 'Test QR', 'reporter_phone' => '+226 70 11 22 33',
        ]);

        $request = MaintenanceRequest::query()->latest('id')->firstOrFail();
        $response->assertRedirect("/suivi/{$request->tracking_token}");
        $this->assertSame('qr', $request->channel);
        $this->assertSame($eq->id, $request->equipment_id);
        $this->assertSame($eq->organization_id, $request->organization_id);
        $this->assertNull($request->reporter_id);
        $this->assertSame(RequestStatus::Assigned, $request->status);
        $this->assertNotNull($request->assigned_to);
        $this->assertNotNull($request->latestAnalysis);
        $this->assertSame(EquipmentStatus::Down, $eq->fresh()->status);

        $this->get("/suivi/{$request->tracking_token}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Track')->where('request.number', $request->number));
    }

    public function test_organization_qr_only_accepts_its_own_equipment(): void
    {
        $siteA = Organization::query()->where('short_name', 'Site A')->firstOrFail();
        $foreign = Equipment::query()->where('organization_id', '!=', $siteA->id)->firstOrFail();

        $this->get("/qr/o/{$siteA->qr_token}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('equipment', null)->has('equipmentOptions'));

        $this->post('/qr/signaler', [
            'token' => $siteA->qr_token, 'equipment_id' => $foreign->id, 'type' => 'report', 'symptoms' => ['leak'],
            'description' => 'Fuite sous l’appareil.', 'impact' => 'minor', 'reporter_name' => 'Test', 'reporter_phone' => '+226 70 11 22 33',
        ])->assertNotFound();
    }

    public function test_public_report_is_validated_and_bots_are_rejected(): void
    {
        $eq = Equipment::query()->where('code', 'EQ-0003')->firstOrFail();
        $this->post('/qr/signaler', ['token' => $eq->qr_token, 'type' => 'report'])
            ->assertSessionHasErrors(['symptoms', 'description', 'impact', 'reporter_name', 'reporter_phone']);

        $this->post('/qr/signaler', ['token' => $eq->qr_token, 'website' => 'spam'])->assertStatus(422);
        $this->get('/qr/e/jeton-inexistant')->assertNotFound();
    }

    public function test_regenerated_qr_code_invalidates_the_old_label(): void
    {
        $eq = Equipment::query()->where('code', 'EQ-0003')->firstOrFail();
        $old = $eq->qr_token;
        $this->as('admin')->post("/equipements/{$eq->code}/qr/regenerer")->assertRedirect();
        $this->get("/qr/e/{$old}")->assertNotFound();
        $this->get('/qr/e/'.$eq->fresh()->qr_token)->assertOk();
    }

    public function test_technician_confirms_then_records_an_intervention_that_closes_the_request(): void
    {
        $request = MaintenanceRequest::query()->where('number', 'DEM-041')->firstOrFail();
        $analysis = $request->latestAnalysis;
        $hypothesis = $analysis->hypotheses()->orderBy('rank')->firstOrFail();
        $fuse = SparePart::query()->where('name', 'like', 'Fusible%')->firstOrFail();
        $stock = $fuse->quantity;

        $this->as('a.ouedraogo')->post("/analyses/{$analysis->id}/decision", [
            'decision' => 'confirm', 'hypothesis_id' => $hypothesis->id, 'go_to_intervention' => true,
        ])->assertRedirect('/interventions/nouvelle?demande=DEM-041');
        $this->assertSame(RequestStatus::InProgress, $request->fresh()->status);

        $this->post('/interventions', [
            'equipment_id' => $request->equipment_id, 'maintenance_request_id' => $request->id,
            'performed_at' => now()->toDateString(), 'type' => 'corrective', 'diagnosis' => $hypothesis->title,
            'operations' => 'Remplacement du fusible, test de mise sous tension conforme.',
            'parts' => [['spare_part_id' => $fuse->id, 'quantity' => 1]], 'result' => 'resolved',
            'feedback' => 'correct', 'feedback_rule_id' => $hypothesis->rule_id, 'close' => true,
        ])->assertRedirect('/demandes/DEM-041');

        $request->refresh();
        $this->assertSame(RequestStatus::Resolved, $request->status);
        $this->assertNotNull($request->resolved_at);
        $this->assertSame($stock - 1, $fuse->fresh()->quantity);
        $this->assertSame(EquipmentStatus::InService, $request->equipment->fresh()->status);
    }

    public function test_intervention_cannot_take_more_parts_than_in_stock(): void
    {
        $request = MaintenanceRequest::query()->where('number', 'DEM-041')->firstOrFail();
        $part = SparePart::query()->where('quantity', 0)->firstOrFail();

        $this->as('a.ouedraogo')->post('/interventions', [
            'equipment_id' => $request->equipment_id, 'maintenance_request_id' => $request->id,
            'performed_at' => now()->toDateString(), 'type' => 'corrective', 'diagnosis' => 'Test',
            'operations' => 'Opération de test.', 'parts' => [['spare_part_id' => $part->id, 'quantity' => 1]], 'result' => 'resolved',
        ])->assertSessionHasErrors();
        $this->assertSame(0, $part->fresh()->quantity);
        $this->assertTrue($request->fresh()->status->isOpen());
    }

    public function test_request_info_moves_to_awaiting_and_reporter_reply_returns_it_to_the_technician(): void
    {
        $request = MaintenanceRequest::query()->where('number', 'DEM-040')->firstOrFail();
        $this->as('a.ouedraogo')->post("/analyses/{$request->latestAnalysis->id}/decision", [
            'decision' => 'request_info', 'comment' => 'Les tubes étaient-ils de même volume ?',
        ])->assertSessionHasNoErrors();
        $this->assertSame(RequestStatus::AwaitingInfo, $request->fresh()->status);

        auth()->logout();
        $this->post("/suivi/{$request->tracking_token}/messages", ['body' => 'Oui, tous identiques.'])->assertRedirect();
        $this->assertSame(RequestStatus::Assigned, $request->fresh()->status);
    }

    public function test_invalid_status_transition_is_refused(): void
    {
        // Une demande résolue ne peut qu’être rouverte (« Transmise au technicien »).
        $request = MaintenanceRequest::query()->where('status', RequestStatus::Resolved)->firstOrFail();
        $this->as('a.ouedraogo')->put("/demandes/{$request->number}/statut", ['status' => 'in_progress'])->assertSessionHasErrors('status');
        $this->assertSame(RequestStatus::Resolved, $request->fresh()->status);
    }

    public function test_rule_lifecycle_creates_versions_and_bumps_the_ruleset(): void
    {
        $before = ExpertSystem::rulesetVersion();
        $this->as('a.ouedraogo')->post('/connaissances', [
            'code' => 'R-HEM-099', 'type' => 'diagnostic', 'title' => 'Règle de test',
            'conditions' => [['field' => 'symptom', 'operator' => 'has', 'value' => 'leak']],
            'checks' => [['label' => 'Contrôler le circuit hydraulique']], 'recommendation_level' => 'technician',
        ])->assertRedirect();
        $rule = Rule::query()->where('code', 'R-HEM-099')->firstOrFail();
        $this->assertSame('draft', $rule->status->value);

        $this->put("/connaissances/{$rule->id}/statut", ['status' => 'validated'])->assertRedirect();
        $rule->refresh();
        $this->assertSame('v1.0', $rule->version);
        $this->assertNotSame($before, ExpertSystem::rulesetVersion());
        $this->assertSame(2, $rule->versions()->count());

        $this->as('k.sawadogo')->put("/connaissances/{$rule->id}/statut", ['status' => 'archived'])->assertForbidden();
    }

    public function test_admin_keeps_at_least_one_active_administrator(): void
    {
        $admin = User::query()->where('username', 'admin')->firstOrFail();
        $this->as('admin')->put("/administration/comptes/{$admin->id}", [
            'name' => $admin->name, 'username' => 'admin', 'email' => $admin->email, 'role' => 'manager', 'is_active' => true,
        ])->assertSessionHas('error');
        $this->assertSame('admin', $admin->fresh()->role->value);
    }
}
