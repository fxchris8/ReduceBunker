<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Voyage extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'departure_at' => 'datetime',
            'arrival_at' => 'datetime',
            'duration_hours' => 'decimal:2',
            'distance_nm' => 'decimal:2',
            'average_speed_knots' => 'decimal:2',
            'total_mfo' => 'decimal:2',
            'total_hsd' => 'decimal:2',
            'rob_mfo' => 'decimal:2',
            'rob_hsd' => 'decimal:2',
            'arrival_payload' => 'array',
            'departure_payload' => 'array',
        ];
    }
}
