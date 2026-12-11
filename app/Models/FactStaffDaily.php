<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FactStaffDaily extends Model
{
    protected $connection = 'eis';

    protected $table = 'fact_staff_daily';

    protected $fillable = [
        'tanggal',
        'staff_id',
        'transaksi_dilayani',
        'restock_diajukan',
        'restock_disetujui',
        'omzet_dilayani',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'staff_id' => 'integer',
        'transaksi_dilayani' => 'integer',
        'restock_diajukan' => 'integer',
        'restock_disetujui' => 'integer',
        'omzet_dilayani' => 'float',
    ];

    public function staff(): BelongsTo
    {
        return $this->belongsTo(DimStaff::class, 'staff_id');
    }
}
