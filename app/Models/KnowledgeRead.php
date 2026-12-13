<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catatan bahwa seorang pengguna sudah membaca sebuah artikel KMS.
 *
 * Kombinasi artikel + pengguna bersifat unik sehingga penandaan baca aman
 * dipanggil berulang kali (idempoten).
 */
class KnowledgeRead extends Model
{
    use HasFactory;

    protected $table = 'knowledge_reads';

    protected $fillable = [
        'knowledge_article_id',
        'user_id',
        'read_at',
    ];

    protected $casts = [
        'read_at' => 'datetime',
    ];

    public function article(): BelongsTo
    {
        return $this->belongsTo(KnowledgeArticle::class, 'knowledge_article_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
