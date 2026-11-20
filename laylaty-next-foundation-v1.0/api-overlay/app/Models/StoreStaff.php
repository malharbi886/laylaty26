<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StoreStaff extends Model
{
    protected $fillable = ['store_id','branch_id','user_id','role','active'];
}
