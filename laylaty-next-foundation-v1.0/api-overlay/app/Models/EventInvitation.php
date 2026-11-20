<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class EventInvitation extends Model
{
    public function event(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(Event::class); }
    protected $fillable = ['event_id','invited_user_id','invited_by','status','role'];
}
