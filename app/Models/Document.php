<?php

namespace App\Models;

use App\Enums\DocumentType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Document extends Model
{
    use HasUuids;

    protected $fillable = [
        'equipment_id', 'category_id', 'type', 'title', 'version', 'pages', 'file_path', 'mime_type', 'note', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return ['type' => DocumentType::class];
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function pageContents(): HasMany
    {
        return $this->hasMany(DocumentPage::class);
    }
}
