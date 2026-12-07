<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    use HasUuids;

    protected $fillable = [
        'name', 'username', 'email', 'phone', 'role', 'organization_id', 'is_active', 'password',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function assignedRequests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class, 'assigned_to');
    }

    public function hasRole(Role ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /** Un utilisateur rattaché à un établissement ne voit que celui-ci. */
    public function isScopedToOrganization(): bool
    {
        return $this->role === Role::User && $this->organization_id !== null;
    }

    public function initials(): string
    {
        $parts = preg_split('/[\s.]+/u', trim($this->name), -1, PREG_SPLIT_NO_EMPTY);

        return mb_strtoupper(collect($parts)->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode(''));
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeTechnicians(Builder $query): Builder
    {
        return $query->where('role', Role::Technician)->where('is_active', true);
    }

    /** Destinataire des SMS (canal « sms » des notifications). */
    public function routeNotificationForSms(): ?string
    {
        return $this->phone;
    }
}
