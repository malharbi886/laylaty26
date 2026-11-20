<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CatalogItem extends Model
{
    protected $fillable = ['name', 'description', 'item_type', 'indicative_price', 'active'];
    protected $casts = ['indicative_price' => 'decimal:2', 'active' => 'boolean'];

    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
    public function requests(): HasMany { return $this->hasMany(ServiceRequest::class); }
}
