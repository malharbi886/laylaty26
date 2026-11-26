<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookingResource extends Model
{
    protected $fillable = ['store_id','branch_id','name','kind','active'];
    protected $casts = ['active' => 'boolean'];
    public function branch(): BelongsTo { return $this->belongsTo(StoreBranch::class, 'branch_id'); }
    public function bookings(): HasMany { return $this->hasMany(AppointmentBooking::class); }
}
