<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaskTemplate extends Model
{
    public $timestamps = false;
    protected $fillable = ['event_type', 'activity_id', 'title', 'recommended_days_before', 'sort_order', 'active'];
    protected $casts = ['active' => 'boolean'];
}
