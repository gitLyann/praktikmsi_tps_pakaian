<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EsKpiTarget extends Model
{
    use HasFactory;

    protected $table = 'es_kpi_targets';

    protected $fillable = [
        'period',
        'revenue_target',
        'transaction_target',
        'avg_order_value_target',
        'max_cancellation_rate',
        'created_by',
    ];

    protected $casts = [
        'revenue_target' => 'decimal:2',
        'transaction_target' => 'integer',
        'avg_order_value_target' => 'decimal:2',
        'max_cancellation_rate' => 'decimal:2',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
