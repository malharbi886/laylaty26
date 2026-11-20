<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StoreItem extends Model
{
    protected $fillable = ['store_id', 'type', 'name', 'description', 'price', 'active'];
    protected $casts = ['active' => 'boolean', 'price' => 'decimal:2'];
}
