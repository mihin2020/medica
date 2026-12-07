<?php

namespace App\Models;

use App\Enums\InterventionResult;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Intervention extends Model
{
    use HasUuids;

    protected $fillable = [
        'equipment_id', 'maintenance_request_id', 'preventive_plan_id', 'technician_id', 'performed_at', 'type',
        'initial_problem', 'diagnosis', 'checks', 'operations', 'result', 'recommendations',
    ];

    protected function casts(): array
    {
        return [
            'performed_at' => 'date',
            'checks' => 'array',
            'result' => InterventionResult::class,
        ];
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class, 'maintenance_request_id');
    }

    public function preventivePlan(): BelongsTo
    {
        return $this->belongsTo(PreventivePlan::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function parts(): BelongsToMany
    {
        return $this->belongsToMany(SparePart::class, 'intervention_spare_part')->withPivot('quantity');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(InterventionAttachment::class);
    }
}
