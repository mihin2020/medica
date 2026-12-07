<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SparePart extends Model
{
    use HasUuids;

    protected $fillable = ['reference', 'name', 'quantity', 'min_threshold'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'min_threshold' => 'integer'];
    }

    public function equipment(): BelongsToMany
    {
        return $this->belongsToMany(Equipment::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->latest('id');
    }

    /** out | low | ok */
    public function stockState(): string
    {
        return $this->quantity <= 0 ? 'out' : ($this->quantity < $this->min_threshold ? 'low' : 'ok');
    }
}
