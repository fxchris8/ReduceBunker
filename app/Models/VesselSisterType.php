<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VesselSisterType extends Model
{
    protected $fillable = [
        'name',
        'description',
        'is_non_sister',
        'sort_order',
    ];

    protected $casts = [
        'is_non_sister' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function vessels(): HasMany
    {
        return $this->hasMany(Vessel::class, 'sister_type_id', 'id')
            ->orderBy('vessel_name');
    }
}
