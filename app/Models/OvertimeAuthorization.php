<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OvertimeAuthorization extends Model
{
    protected $fillable = [
        'user_id',
        'month_year',
        'project_id',
        'requested_hours',
        'requested_dates',
        'approved_dates',
        'approved_hours',
        'weekend_holiday_hours',
        'regular_hours_cap',
        'status',
        'reason',
        'manager_comment',
        'requested_by',
        'approved_by',
        'approved_at',
    ];

    protected $casts = [
        'month_year' => 'date:Y-m-d',
        'requested_hours' => 'decimal:2',
        'requested_dates' => 'array',
        'approved_dates' => 'array',
        'approved_hours' => 'decimal:2',
        'weekend_holiday_hours' => 'decimal:2',
        'regular_hours_cap' => 'decimal:2',
        'approved_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
