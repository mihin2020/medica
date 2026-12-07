<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EquipmentCategory;
use App\Models\Organization;
use App\Support\Present;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Données de référence de la plateforme : établissements (avec leur QR code) et catégories d'équipement.
 */
class ConfigurationController extends Controller
{
    public function index(Request $request): Response
    {
        $tab = $request->query('tab') === 'categories' ? 'categories' : 'organizations';
        $search = trim((string) $request->query('search', ''));
        $like = fn ($q, array $columns) => $q->when($search, fn ($q) => $q->where(function ($w) use ($columns, $search) {
            foreach ($columns as $c) {
                $w->orWhere($c, 'like', "%{$search}%");
            }
        }));

        return Inertia::render('Configuration/Index', [
            'tab' => $tab,
            'search' => $search,
            'organizations' => $like(Organization::query(), ['name', 'short_name', 'city', 'contact_name'])
                ->withCount(['equipment', 'users', 'requests'])
                ->orderByDesc('is_active')->orderBy('short_name')->orderBy('name')
                ->get()->map(fn (Organization $o) => [
                    ...Present::organization($o),
                    'address' => $o->address, 'contact_name' => $o->contact_name, 'contact_phone' => $o->contact_phone,
                    'contact_email' => $o->contact_email, 'is_active' => $o->is_active,
                    'equipment_count' => $o->equipment_count, 'users_count' => $o->users_count, 'requests_count' => $o->requests_count,
                    'deletable' => $o->equipment_count === 0 && $o->users_count === 0 && $o->requests_count === 0,
                    'qr_url' => route('public.organization', $o->qr_token),
                    'labels_url' => route('organizations.labels', $o),
                ]),
            'categories' => $like(EquipmentCategory::query(), ['name', 'code'])
                ->withCount(['equipment', 'rules', 'documents'])->orderBy('name')
                ->get()->map(fn (EquipmentCategory $c) => [
                    'id' => $c->id, 'name' => $c->name, 'code' => $c->code,
                    'equipment_count' => $c->equipment_count, 'rules_count' => $c->rules_count, 'documents_count' => $c->documents_count,
                    'deletable' => $c->equipment_count === 0,
                ]),
            'counts' => ['organizations' => Organization::count(), 'categories' => EquipmentCategory::count()],
        ]);
    }
}
