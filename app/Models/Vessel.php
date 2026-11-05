<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Vessel extends Model
{
    protected $primaryKey = 'vessel_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'vessel_id',
        'vessel_name',
        'vc_main_power',
        'sister_type_id',
    ];

    public function baseline(): HasOne
    {
        return $this->hasOne(FuelBaseline::class, 'vessel_id', 'vessel_id');
    }

    public function sisterType(): BelongsTo
    {
        return $this->belongsTo(VesselSisterType::class, 'sister_type_id');
    }
}