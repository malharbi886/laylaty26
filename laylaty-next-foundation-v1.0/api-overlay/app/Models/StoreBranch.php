<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StoreBranch extends Model
{
    protected $table = 'store_branches';
    protected $fillable = ['store_id', 'name', 'city', 'active'];
    protected $casts = ['active' => 'boolean'];
    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
    public function resources(): HasMany { return $this->hasMany(BookingResource::class, 'branch_id'); }
}
