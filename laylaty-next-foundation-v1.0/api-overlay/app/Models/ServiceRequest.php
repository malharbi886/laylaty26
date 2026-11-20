<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceRequest extends Model
{
    protected $fillable = [
        'event_id', 'store_id', 'catalog_item_id', 'event_task_id', 'customer_id',
        'client_request_id', 'requested_date', 'notes', 'indicative_price', 'status',
        'confirmed_at', 'completed_at',
    ];
    protected $casts = [
        'requested_date' => 'date:Y-m-d', 'indicative_price' => 'decimal:2',
        'confirmed_at' => 'datetime', 'completed_at' => 'datetime',
    ];

    public function event(): BelongsTo { return $this->belongsTo(Event::class); }
    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
    public function catalogItem(): BelongsTo { return $this->belongsTo(CatalogItem::class); }
    public function task(): BelongsTo { return $this->belongsTo(EventTask::class, 'event_task_id'); }
}
