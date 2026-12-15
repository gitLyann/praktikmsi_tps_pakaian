<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpertConsultation extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'answers', 'result', 'confidence', 'is_fallback'];

    protected $casts = [
        'answers' => 'array',
        'result' => 'array',
        'confidence' => 'integer',
        'is_fallback' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
