<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class SalePhoto extends Model
{
    public const KIND_CLOSING = 'closing';
    public const KIND_OPENING = 'opening';

    protected $fillable = ['sale_id', 'kind', 'image_path', 'source', 'uploaded_by'];

    protected $appends = ['url'];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function getUrlAttribute(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }
}
