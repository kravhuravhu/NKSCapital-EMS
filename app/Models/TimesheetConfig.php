<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TimesheetConfig extends Model
{
    protected $fillable = [
        'scope_key',
        'client_id',
        'employee_type',
        'service_type',
        'timesheet_arrangement',
        'label',
        'fixed_monthly_hours',
        'daily_regular_hours',
        'max_hours_per_day',
        'max_overtime_hours_monthly',
        'require_overtime_pre_approval',
        'require_weekend_holiday_pre_approval',
        'allow_wfh',
        'allow_future_entries',
        'submission_deadline_day',
        'close_after_days',
        'description',
        'updated_by',
    ];

    protected $casts = [
        'fixed_monthly_hours' => 'decimal:2',
        'daily_regular_hours' => 'decimal:2',
        'max_hours_per_day' => 'decimal:2',
        'max_overtime_hours_monthly' => 'decimal:2',
        'require_overtime_pre_approval' => 'boolean',
        'require_weekend_holiday_pre_approval' => 'boolean',
        'allow_wfh' => 'boolean',
        'allow_future_entries' => 'boolean',
        'submission_deadline_day' => 'integer',
        'close_after_days' => 'integer',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}