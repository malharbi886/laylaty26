<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class AppointmentAuditLog extends Model
{
    public $timestamps = false;
    protected $fillable = [
        'appointment_booking_id','store_id','actor_id','employee_number','action','from_status','to_status',
    ];
}
