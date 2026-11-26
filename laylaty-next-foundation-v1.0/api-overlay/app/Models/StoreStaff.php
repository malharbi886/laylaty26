<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StoreStaff extends Model
{
    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(User::class); }
    protected $fillable = ['store_id','branch_id','user_id','role','active','employee_number'];
}
