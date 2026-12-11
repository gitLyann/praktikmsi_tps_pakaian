<?php

namespace App\Models;

use Database\Factories\EisExceptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EisException extends Model
{
    /** @use HasFactory<EisExceptionFactory> */
    use HasFactory;

    protected $connection = 'eis';

    protected $fillable = [
        'employee_id',
        'period',
        'type',
        'severity',
        'message',
        'resolved_at',
    ];

    protected $casts = [
        'resolved_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(DimStaff::class, 'employee_id');
    }
}
