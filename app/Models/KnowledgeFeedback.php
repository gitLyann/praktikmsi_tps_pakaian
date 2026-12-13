<?php

namespace App\Models;

use Database\Factories\KnowledgeFeedbackFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Masukan atau usulan perbaikan yang dikirim staf atas sebuah artikel KMS.
 *
 * Manager meninjau masukan dengan menerima atau menolak, disertai catatan.
 * Keputusan tersebut menjadi dasar pembaruan SOP berikutnya.
 */
class KnowledgeFeedback extends Model
{
    /** @use HasFactory<KnowledgeFeedbackFactory> */
    use HasFactory;

    public const STATUSES = [
        'pending' => 'Menunggu Tinjauan',
        'accepted' => 'Diterima',
        'rejected' => 'Ditolak',
    ];

    protected $table = 'knowledge_feedback';

    protected $fillable = [
        'knowledge_article_id',
        'user_id',
        'status',
        'message',
        'review_note',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
    ];

    public function article(): BelongsTo
    {
        return $this->belongsTo(KnowledgeArticle::class, 'knowledge_article_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }
}
