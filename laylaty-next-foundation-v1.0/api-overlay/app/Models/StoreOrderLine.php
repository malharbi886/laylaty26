<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StoreOrderLine extends Model
{
    public $timestamps = false;
    protected $fillable = ['store_id','order_id','item_id','quantity','quoted_unit_price','item_name'];
    protected $casts = ['quoted_unit_price' => 'decimal:2'];
}
