<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class StoreOrder extends Model
{
    protected $fillable = ['store_id','customer_id','event_id','status','notes','quoted_total'];
    protected $casts = ['quoted_total' => 'decimal:2'];
    public function lines(): HasMany { return $this->hasMany(StoreOrderLine::class, 'order_id'); }
}
