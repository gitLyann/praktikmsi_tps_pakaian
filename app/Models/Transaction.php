<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'Menunggu konfirmasi',
        self::STATUS_PROCESSING => 'Diproses',
        self::STATUS_COMPLETED => 'Selesai',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    protected $table = 'transactions';

    protected $fillable = [
        'customer_id',
        'employee_id',
        'date',
        'total',
        'payment_method',
        'status',
        'confirmed_at',
        'completed_at',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
    ];

    protected $casts = [
        'date' => 'datetime',
        'total' => 'decimal:2',
        'confirmed_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function customer()
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function employee()
    {
        // employee_id menyimpan employees.id (staf yang mengonfirmasi).
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    // Relasi ke detail/barang yang dibeli pada transaksi ini
    public function details()
    {
        return $this->hasMany(TransactionDetail::class);
    }

    // Detail pembayaran (simulasi): VA, kode gerai, dll.
    public function payment()
    {
        return $this->hasOne(TransactionPayment::class);
    }

    public function cancelledByUser()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst((string) $this->status);
    }

    public static function statusLabel(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? ucfirst($status);
    }

    // Label metode pembayaran yang aman ditampilkan (mendukung nilai lama)
    public function getPaymentMethodLabelAttribute(): string
    {
        return PaymentMethod::labelFor($this->payment_method);
    }
}
