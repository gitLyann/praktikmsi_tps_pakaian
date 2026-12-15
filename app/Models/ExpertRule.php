<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExpertRule extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'conditions', 'conclusion', 'cf', 'is_active', 'priority'];

    protected $casts = [
        'conditions' => 'array',
        'conclusion' => 'array',
        'cf' => 'float',
        'is_active' => 'boolean',
        'priority' => 'integer',
    ];
}
