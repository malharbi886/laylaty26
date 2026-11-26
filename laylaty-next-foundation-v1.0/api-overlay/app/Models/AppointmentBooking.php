<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentBooking extends Model
{
    protected $fillable = [
        'store_id','branch_id','booking_resource_id','service_request_id','customer_id',
        'start_at','end_at','status','created_by','updated_by',
    ];
    protected $casts = ['start_at' => 'datetime', 'end_at' => 'datetime'];
    public function serviceRequest(): BelongsTo { return $this->belongsTo(ServiceRequest::class); }
    public function resource(): BelongsTo { return $this->belongsTo(BookingResource::class, 'booking_resource_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(StoreBranch::class, 'branch_id'); }
}
