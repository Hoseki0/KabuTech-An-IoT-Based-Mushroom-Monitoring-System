<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MushroomType extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'key',
        'label',
        'incubation_temp_min',
        'incubation_temp_max',
        'incubation_hum_min',
        'incubation_hum_max',
        'temp_min',
        'temp_max',
        'hum_min',
        'hum_max',
        'incubation_days_min',
        'incubation_days_max',
        'pin_days_min',
        'pin_days_max',
        'harvest_days_min',
        'harvest_days_max',
        'is_system',
    ];

    protected $casts = [
        'incubation_temp_min' => 'float',
        'incubation_temp_max' => 'float',
        'incubation_hum_min'  => 'float',
        'incubation_hum_max'  => 'float',
        'temp_min'            => 'float',
        'temp_max'            => 'float',
        'hum_min'             => 'float',
        'hum_max'             => 'float',
        'incubation_days_min' => 'integer',
        'incubation_days_max' => 'integer',
        'pin_days_min'        => 'integer',
        'pin_days_max'        => 'integer',
        'harvest_days_min'    => 'integer',
        'harvest_days_max'    => 'integer',
        'is_system'           => 'boolean',
    ];
}
