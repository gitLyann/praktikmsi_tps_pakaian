<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EsExternalFactor extends Model
{
    use HasFactory;

    protected $table = 'es_external_factors';

    protected $fillable = [
        'name',
        'category',
        'start_date',
        'end_date',
        'impact',
        'description',
        'created_by',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActiveOn(Builder $query, string $from, string $to): Builder
    {
        return $query->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from);
    }

    public function impactLabel(): string
    {
        return match ($this->impact) {
            'positive' => 'Positif',
            'negative' => 'Negatif',
            default => 'Netral',
        };
    }

    public function categoryLabel(): string
    {
        return match ($this->category) {
            'musim' => 'Musim',
            'libur' => 'Libur',
            'promo' => 'Promo',
            'tren_pasar' => 'Tren Pasar',
            default => 'Lainnya',
        };
    }
}
