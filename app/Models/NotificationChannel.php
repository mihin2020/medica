<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class NotificationChannel extends Model
{
    use HasUuids;

    protected $fillable = ['event', 'label', 'platform', 'email', 'sms'];

    protected function casts(): array
    {
        return ['platform' => 'boolean', 'email' => 'boolean', 'sms' => 'boolean'];
    }

    /** Canaux Laravel actifs pour un événement. */
    public static function viaFor(string $event): array
    {
        $row = static::query()->where('event', $event)->first();
        if (! $row) {
            return ['database'];
        }

        return array_values(array_filter([
            $row->platform ? 'database' : null,
            $row->email ? 'mail' : null,
            $row->sms ? 'sms' : null,
        ]));
    }
}
