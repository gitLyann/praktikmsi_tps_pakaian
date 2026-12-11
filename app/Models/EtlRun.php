<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EtlRun extends Model
{
    protected $connection = 'eis';

    protected $table = 'etl_runs';

    protected $fillable = [
        'mulai',
        'selesai',
        'status',
        'jumlah_baris',
        'error',
    ];

    protected $casts = [
        'mulai' => 'datetime',
        'selesai' => 'datetime',
        'jumlah_baris' => 'integer',
    ];
}
