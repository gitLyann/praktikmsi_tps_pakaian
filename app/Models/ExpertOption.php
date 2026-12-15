<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpertOption extends Model
{
    use HasFactory;

    protected $fillable = ['expert_attribute_id', 'code', 'label', 'sort_order'];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function expertAttribute(): BelongsTo
    {
        return $this->belongsTo(ExpertAttribute::class, 'expert_attribute_id');
    }
}
