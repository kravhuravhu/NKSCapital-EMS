<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PublicHoliday extends Model
{
    protected $fillable = ['holiday_date', 'name', 'kind', 'is_active', 'created_by'];

    protected $casts = [
        'holiday_date' => 'date:Y-m-d',
        'is_active' => 'boolean',
    ];
}