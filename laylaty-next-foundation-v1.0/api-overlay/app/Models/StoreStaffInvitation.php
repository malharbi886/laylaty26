<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreStaffInvitation extends Model
{
    protected $fillable = ['store_id','branch_id','invited_user_id','invited_by','employee_number','role','status'];
    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
    public function branch(): BelongsTo { return $this->belongsTo(StoreBranch::class, 'branch_id'); }
    public function invitedUser(): BelongsTo { return $this->belongsTo(User::class, 'invited_user_id'); }
}
