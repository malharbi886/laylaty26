<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StoreBranch extends Model
{
    protected $fillable = ['store_id','name','city','active'];
    protected $casts = ['active' => 'boolean'];
}
