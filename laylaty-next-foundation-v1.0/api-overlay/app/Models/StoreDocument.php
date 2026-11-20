<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreDocument extends Model
{
    protected $fillable = ['store_id', 'uploaded_by', 'document_type', 'original_name', 'storage_path', 'mime_type', 'size_bytes', 'review_status'];
    protected $hidden = ['storage_path'];
    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
}
