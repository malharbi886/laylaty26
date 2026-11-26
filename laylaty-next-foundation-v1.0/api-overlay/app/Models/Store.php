<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Store extends Model
{
    protected $fillable = ['owner_id','activity_id','name','slug','description','status'];
    public function branches(): HasMany { return $this->hasMany(StoreBranch::class); }
    public function resources(): HasMany { return $this->hasMany(BookingResource::class); }
    public function bookings(): HasMany { return $this->hasMany(AppointmentBooking::class); }
    public function documents(): HasMany { return $this->hasMany(StoreDocument::class); }
    public function staff(): HasMany { return $this->hasMany(StoreStaff::class); }
    public function catalogItems(): HasMany { return $this->hasMany(CatalogItem::class); }
    public function serviceRequests(): HasMany { return $this->hasMany(ServiceRequest::class); }
    public function activity(): BelongsTo { return $this->belongsTo(Activity::class); }
}
