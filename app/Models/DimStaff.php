<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DimStaff extends Model
{
    protected $connection = 'eis';

    protected $table = 'dim_staff';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = [
        'id',
        'user_id',
        'name',
        'jabatan',
    ];

    protected $casts = [
        'id' => 'integer',
        'user_id' => 'integer',
    ];

    public function user(): BelongsTo
    {
        // Relasi lintas koneksi (eis -> utama) memakai query terpisah Eloquent (tanpa JOIN).
        return $this->belongsTo(User::class);
    }

    public function getPositionAttribute(): ?string
    {
        return $this->jabatan;
    }
}
