<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class DiagnosticQuestion extends Model
{
    use HasUuids;

    protected $fillable = ['key', 'label', 'options', 'help', 'position'];

    protected function casts(): array
    {
        return ['options' => 'array'];
    }

    public function optionLabel(?string $value): ?string
    {
        return collect($this->options)->firstWhere('value', $value)['label'] ?? $value;
    }
}
