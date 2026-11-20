<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class EventTask extends Model
{
    protected $fillable = ['event_id','title','status','priority','sort_order','due_date','task_template_id','activity_id','completed_by_request_id'];
    public function activity(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(Activity::class); }
    protected $casts = ['due_date' => 'date:Y-m-d'];
}
