<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class TimesheetDetail extends Model
{
    protected $fillable = [
        'timesheet_parent_id',
        'timesheet_parent_type',
        'work_date',
        'project_id',
        'hours_worked',
        'is_overtime',
        'hour_category',
        'task_description',
        'is_billable',
        'is_wfh',
        'entry_type',
        'leave_type',
        'leave_request_id',
    ];

    protected $casts = [
        'work_date' => 'date:Y-m-d',
        'hours_worked' => 'decimal:2',
        'is_overtime' => 'boolean',
        'is_billable' => 'boolean',
        'is_wfh' => 'boolean',
        'hour_category' => 'string',
    ];

    public function scopeWork($query)
    {
        return $query->where('entry_type', 'work');
    }

    public function scopeLeave($query)
    {
        return $query->where('entry_type', 'leave');
    }

    public function timesheetParent(): MorphTo
    {
        return $this->morphTo();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}