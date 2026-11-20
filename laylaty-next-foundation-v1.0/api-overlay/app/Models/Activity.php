<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Activity extends Model
{
    public $timestamps = false;
    protected $fillable = ['slug','name_ar','kind'];
}
