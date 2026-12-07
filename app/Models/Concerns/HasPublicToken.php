<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * Jeton public aléatoire (QR code, lien de suivi) : non devinable,
 * contrairement à l'identifiant numérique.
 */
trait HasPublicToken
{
    protected static function bootHasPublicToken(): void
    {
        static::creating(function ($model) {
            $column = $model->publicTokenColumn();
            if (empty($model->{$column})) {
                $model->{$column} = static::generatePublicToken();
            }
        });
    }

    public static function generatePublicToken(): string
    {
        return Str::lower(Str::random(24));
    }

    public function regeneratePublicToken(): void
    {
        $this->forceFill([$this->publicTokenColumn() => static::generatePublicToken()])->save();
    }

    public function publicTokenColumn(): string
    {
        return 'qr_token';
    }
}
