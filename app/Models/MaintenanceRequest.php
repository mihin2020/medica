<?php

namespace App\Models;

use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\RequestStatus;
use App\Models\Concerns\HasPublicToken;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MaintenanceRequest extends Model
{
    use HasPublicToken;
    use HasUuids;

    protected $fillable = [
        'number', 'type', 'equipment_id', 'organization_id', 'channel', 'reporter_id', 'reporter_name',
        'reporter_phone', 'symptoms', 'summary', 'description', 'error_code', 'occurred_at', 'circumstances',
        'impact', 'priority', 'priority_rule_id', 'priority_overridden', 'status', 'assigned_to', 'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'symptoms' => 'array',
            'impact' => Impact::class,
            'priority' => Priority::class,
            'status' => RequestStatus::class,
            'priority_overridden' => 'boolean',
            'occurred_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function publicTokenColumn(): string
    {
        return 'tracking_token';
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function priorityRule(): BelongsTo
    {
        return $this->belongsTo(Rule::class, 'priority_rule_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(RequestAnswer::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(RequestAttachment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(RequestEvent::class)->orderBy('id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(RequestMessage::class)->orderBy('id');
    }

    public function analyses(): HasMany
    {
        return $this->hasMany(Analysis::class);
    }

    public function latestAnalysis(): HasOne
    {
        return $this->hasOne(Analysis::class)->latestOfMany();
    }

    public function interventions(): HasMany
    {
        return $this->hasMany(Intervention::class);
    }

    public function getReporterDisplayNameAttribute(): string
    {
        return $this->reporter?->name ?? $this->reporter_name ?? 'Personne non identifiée';
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isScopedToOrganization()
            ? $query->where('organization_id', $user->organization_id)
            : $query;
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', RequestStatus::open());
    }

    /** Priorité puis ancienneté, comme dans la maquette « Demandes ». */
    public function scopeByPriority(Builder $query): Builder
    {
        return $query->orderByRaw("FIELD(priority, 'urgent', 'high', 'normal', 'low')")->orderBy('created_at');
    }

    public static function nextNumber(): string
    {
        $last = static::query()->orderByRaw('CAST(SUBSTRING(number, 5) AS UNSIGNED) DESC')->value('number');
        $n = $last ? ((int) substr($last, 4)) + 1 : 1;

        return 'DEM-'.str_pad((string) $n, 3, '0', STR_PAD_LEFT);
    }
}
