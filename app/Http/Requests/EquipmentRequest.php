<?php

namespace App\Http\Requests;

use App\Enums\Criticality;
use App\Enums\EquipmentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EquipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('equipment.manage');
    }

    public function rules(): array
    {
        $id = $this->route('equipment')?->id;

        return [
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', Rule::unique('equipment', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['required', 'exists:equipment_categories,id'],
            'organization_id' => ['required', 'exists:organizations,id'],
            'service' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'manufacturer' => ['nullable', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'serial_number' => ['nullable', 'string', 'max:255'],
            'acquired_at' => ['nullable', 'date', 'before_or_equal:today'],
            'installed_at' => ['nullable', 'date', 'after_or_equal:acquired_at'],
            'supplier' => ['required', 'string', 'max:255'],
            'warranty_ends_at' => ['nullable', 'date'],
            'maintenance_contract' => ['nullable', 'string', 'max:255'],
            'criticality' => ['required', Rule::enum(Criticality::class)],
            'criticality_note' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::enum(EquipmentStatus::class)],
        ];
    }

    public function attributes(): array
    {
        return [
            'code' => 'identifiant', 'name' => 'désignation', 'category_id' => 'catégorie',
            'organization_id' => 'établissement', 'acquired_at' => 'date d’acquisition',
            'installed_at' => 'date d’installation', 'supplier' => 'fournisseur', 'criticality' => 'criticité',
            'status' => 'état', 'serial_number' => 'numéro de série',
        ];
    }

    public function messages(): array
    {
        return ['code.regex' => 'L’identifiant ne contient que des majuscules, chiffres et tirets (ex. EQ-0049).'];
    }
}
