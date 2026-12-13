<?php

namespace App\Models;

use Database\Factories\KnowledgeArticleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Artikel pengetahuan KMS.
 *
 * Artikel menyimpan SOP, panduan, aturan, dan FAQ. Visibilitas `internal`
 * hanya untuk staf/manager, sedangkan `publik` boleh tampil di Pusat Bantuan.
 * Artikel hanya dapat dilihat pengguna ketika berstatus `published`.
 */
class KnowledgeArticle extends Model
{
    /** @use HasFactory<KnowledgeArticleFactory> */
    use HasFactory;

    public const TYPES = [
        'sop' => 'SOP',
        'panduan' => 'Panduan',
        'aturan' => 'Aturan',
        'faq' => 'FAQ',
    ];

    public const VISIBILITIES = [
        'internal' => 'Internal',
        'publik' => 'Publik',
    ];

    public const STATUSES = [
        'draft' => 'Draft',
        'published' => 'Terbit',
    ];

    public const RELATED_FEATURES = [
        'transaksi' => 'Transaksi Penjualan',
        'restock' => 'Pengajuan Restock',
        'stok' => 'Monitoring Stok',
        'pemasok' => 'Master Pemasok',
        'dss' => 'Penilaian Pemasok (DSS)',
    ];

    protected $table = 'knowledge_articles';

    protected $fillable = [
        'knowledge_category_id',
        'title',
        'slug',
        'type',
        'visibility',
        'status',
        'summary',
        'body',
        'related_feature',
        'published_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'published_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $article) {
            if (blank($article->slug)) {
                $article->slug = static::uniqueSlug((string) $article->title, $article->id);
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(KnowledgeCategory::class, 'knowledge_category_id');
    }

    public function reads(): HasMany
    {
        return $this->hasMany(KnowledgeRead::class);
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(KnowledgeFeedback::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->published()->where('visibility', 'publik');
    }

    public function scopeForFeature(Builder $query, string $feature): Builder
    {
        return $query->published()->where('related_feature', $feature);
    }

    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'artikel';
        $slug = $base;
        $suffix = 2;

        while (static::query()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn (Builder $builder) => $builder->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    public function isPublic(): bool
    {
        return $this->visibility === 'publik';
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    public function visibilityLabel(): string
    {
        return self::VISIBILITIES[$this->visibility] ?? ucfirst((string) $this->visibility);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function relatedFeatureLabel(): ?string
    {
        if (blank($this->related_feature)) {
            return null;
        }

        return self::RELATED_FEATURES[$this->related_feature] ?? ucfirst((string) $this->related_feature);
    }

    /**
     * Render body Markdown dengan HTML mentah di-escape dan tautan tidak aman
     * dinonaktifkan, supaya isi artikel tidak bisa menyisipkan skrip.
     */
    public function bodyHtml(): string
    {
        return Str::markdown((string) $this->body, [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
        ]);
    }

    public function excerpt(int $limit = 160): string
    {
        if (filled($this->summary)) {
            return (string) $this->summary;
        }

        return Str::limit(trim(preg_replace('/\s+/', ' ', (string) $this->body)), $limit);
    }

    public function isReadBy(User $user): bool
    {
        return $this->reads()->where('user_id', $user->id)->exists();
    }

    /**
     * Persentase staf yang sudah membaca artikel ini (dibulatkan).
     */
    public static function readPercent(int $staffCount, int $staffReads): int
    {
        if ($staffCount <= 0) {
            return 0;
        }

        return (int) round($staffReads / $staffCount * 100);
    }
}
