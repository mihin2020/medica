<?php

namespace App\Models;

use App\Enums\Criticality;
use App\Enums\EquipmentStatus;
use App\Models\Concerns\HasPublicToken;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Equipment extends Model
{
    use HasPublicToken;
    use HasUuids;

    protected $table = 'equipment';

    protected $fillable = [
        'code', 'name', 'category_id', 'organization_id', 'service', 'location', 'manufacturer', 'model',
        'serial_number', 'acquired_at', 'installed_at', 'supplier', 'warranty_ends_at', 'maintenance_contract',
        'criticality', 'criticality_note', 'status',
    ];

    protected function casts(): array
    {
        return [
            'criticality' => Criticality::class,
            'status' => EquipmentStatus::class,
            'acquired_at' => 'date',
            'installed_at' => 'date',
            'warranty_ends_at' => 'date',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(EquipmentCategory::class, 'category_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class);
    }

    public function interventions(): HasMany
    {
        return $this->hasMany(Intervention::class);
    }

    public function preventivePlans(): HasMany
    {
        return $this->hasMany(PreventivePlan::class);
    }

    public function nextPreventivePlan(): HasOne
    {
        return $this->hasOne(PreventivePlan::class)->where('is_active', true)->oldestOfMany('next_due_at');
    }

    public function spareParts(): BelongsToMany
    {
        return $this->belongsToMany(SparePart::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isScopedToOrganization()
            ? $query->where('organization_id', $user->organization_id)
            : $query;
    }

    /** Génère le prochain code libre : EQ-0049. */
    public static function nextCode(): string
    {
        $last = static::query()->where('code', 'like', 'EQ-%')->orderByRaw('CAST(SUBSTRING(code, 4) AS UNSIGNED) DESC')->value('code');
        $n = $last ? ((int) substr($last, 3)) + 1 : 1;

        return 'EQ-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }
}
