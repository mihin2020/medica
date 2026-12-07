<?php

namespace App\Http\Requests;

use App\Enums\Impact;
use App\Enums\Symptom;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation commune du signalement (compte connecté ou QR code).
 */
class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public static function baseRules(bool $public): array
    {
        return [
            'type' => ['required', Rule::in(['report', 'question'])],
            'symptoms' => ['exclude_if:type,question', 'required', 'array', 'min:1'],
            'symptoms.*' => [Rule::enum(Symptom::class)],
            'summary' => ['nullable', 'string', 'max:120'],
            'description' => ['required', 'string', 'min:5', 'max:3000'],
            'error_code' => ['nullable', 'string', 'max:100'],
            'occurred_at' => ['nullable', 'date', 'before_or_equal:now'],
            'circumstances' => ['nullable', 'string', 'max:255'],
            'impact' => ['exclude_if:type,question', 'required', Rule::enum(Impact::class)],
            'answers' => ['nullable', 'array'],
            'answers.*' => ['nullable', 'string', 'max:60'],
            'files' => ['nullable', 'array', 'max:3'],
            'files.*' => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
            'reporter_name' => $public ? ['required', 'string', 'min:2', 'max:120'] : ['nullable'],
            'reporter_phone' => $public ? ['required', 'string', 'regex:/^\+?[0-9 ]{8,20}$/'] : ['nullable'],
        ];
    }

    public function rules(): array
    {
        return self::baseRules(false) + [
            'equipment_id' => ['required', 'uuid', 'exists:equipment,id'],
        ];
    }

    public static function names(): array
    {
        return [
            'symptoms' => 'symptôme observé', 'description' => 'description du problème', 'impact' => 'impact sur l’activité',
            'occurred_at' => 'date et heure d’apparition', 'reporter_name' => 'nom', 'reporter_phone' => 'téléphone',
            'equipment_id' => 'équipement concerné', 'files.*' => 'pièce jointe',
        ];
    }

    public function attributes(): array
    {
        return self::names();
    }

    public static function customMessages(): array
    {
        return [
            'symptoms.required' => 'Choisissez au moins un symptôme.',
            'reporter_phone.regex' => 'Indiquez un numéro de téléphone valide (ex. +226 70 00 00 00).',
            'files.*.max' => 'Chaque fichier doit faire 10 Mo au maximum.',
            'files.*.mimes' => 'Formats acceptés : JPG, PNG ou PDF.',
        ];
    }

    public function messages(): array
    {
        return self::customMessages();
    }
}
