<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Event extends Model
{
    protected $fillable = ['owner_id','title','event_type','event_date','city','location_text','budget','status'];
    protected $casts = ['event_date' => 'date:Y-m-d', 'budget' => 'decimal:2'];

    public function owner(): BelongsTo { return $this->belongsTo(User::class, 'owner_id'); }
    public function tasks(): HasMany { return $this->hasMany(EventTask::class)->orderBy('sort_order')->orderBy('id'); }
    public function members(): HasMany { return $this->hasMany(EventMember::class); }
}
