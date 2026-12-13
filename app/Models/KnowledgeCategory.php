<?php

namespace App\Models;

use Database\Factories\KnowledgeCategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Kategori pengetahuan pada Knowledge Management System (KMS).
 *
 * Kategori dipakai untuk mengelompokkan SOP, panduan, aturan, dan FAQ di
 * halaman Pusat Pengetahuan (staf) maupun Pusat Bantuan (pelanggan).
 */
class KnowledgeCategory extends Model
{
    /** @use HasFactory<KnowledgeCategoryFactory> */
    use HasFactory;

    protected $table = 'knowledge_categories';

    protected $fillable = [
        'name',
        'slug',
        'description',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $category) {
            if (blank($category->slug)) {
                $category->slug = static::uniqueSlug((string) $category->name, $category->id);
            }
        });
    }

    public function articles(): HasMany
    {
        return $this->hasMany(KnowledgeArticle::class);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'kategori';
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
}
