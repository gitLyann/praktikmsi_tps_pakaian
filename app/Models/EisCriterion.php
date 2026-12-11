<?php

namespace App\Models;

use Database\Factories\EisCriterionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EisCriterion extends Model
{
    /** @use HasFactory<EisCriterionFactory> */
    use HasFactory;

    protected $connection = 'eis';

    protected $fillable = [
        'code',
        'name',
        'type',
        'weight',
    ];

    protected $casts = [
        'weight' => 'float',
    ];
}
