<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StoreBooking extends Model
{
    protected $fillable = ['store_id','customer_id','event_id','branch_id','starts_at','ends_at','status','notes'];
    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
}
