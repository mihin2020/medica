<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\EquipmentCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $category = EquipmentCategory::create($this->validated($request));
        AuditLog::record('category.created', "Catégorie {$category->name} créée", $category);

        return back()->with('success', 'Catégorie ajoutée.');
    }

    public function update(Request $request, EquipmentCategory $category): RedirectResponse
    {
        $category->update($this->validated($request, $category));
        AuditLog::record('category.updated', "Catégorie {$category->name} modifiée", $category);

        return back()->with('success', 'Catégorie enregistrée.');
    }

    public function destroy(EquipmentCategory $category): RedirectResponse
    {
        if ($category->equipment()->exists()) {
            return back()->with('error', 'Cette catégorie est utilisée par des équipements : elle ne peut pas être supprimée.');
        }
        AuditLog::record('category.deleted', "Catégorie {$category->name} supprimée");
        $category->delete();

        return back()->with('success', 'Catégorie supprimée.');
    }

    private function validated(Request $request, ?EquipmentCategory $category = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('equipment_categories', 'name')->ignore($category?->id)],
            'code' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z]{2,10}$/', Rule::unique('equipment_categories', 'code')->ignore($category?->id)],
        ], ['code.regex' => 'Code de 2 à 10 lettres (ex. HEM), utilisé pour nommer les règles.'], ['name' => 'nom']);
        $data['code'] = mb_strtoupper($data['code']);

        return $data;
    }
}
