<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class HarvestLog extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'batch_id',
        'batch_name',
        'mushroom_type',
        'incubator',
        'farmer_name',
        'user_id',
        'flush_number',
        'weight_grams',
        'substrate_weight_grams',
        'biological_efficiency',
        'temperature',
        'humidity',
        'quality',
        'notes',
        'harvested_at',
    ];

    protected $casts = [
        'flush_number'           => 'integer',
        'weight_grams'           => 'float',
        'substrate_weight_grams' => 'float',
        'biological_efficiency'  => 'float',
        'temperature'            => 'float',
        'humidity'               => 'float',
        'harvested_at'           => 'datetime',
    ];
}
