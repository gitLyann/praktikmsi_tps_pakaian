<?php

namespace Database\Factories;

use App\Models\KnowledgeArticle;
use App\Models\KnowledgeCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<KnowledgeArticle>
 */
class KnowledgeArticleFactory extends Factory
{
    protected $model = KnowledgeArticle::class;

    public function definition(): array
    {
        $title = ucfirst(fake()->unique()->sentence(4));

        return [
            'knowledge_category_id' => KnowledgeCategory::factory(),
            'title' => $title,
            'slug' => Str::slug($title).'-'.fake()->unique()->numberBetween(1000, 9999),
            'type' => 'sop',
            'visibility' => 'internal',
            'status' => 'draft',
            'summary' => fake()->sentence(),
            'body' => "# Tujuan\n\n".fake()->paragraph()."\n\n## Langkah\n\n1. ".fake()->sentence()."\n2. ".fake()->sentence(),
            'related_feature' => null,
            'published_at' => null,
            'created_by' => User::factory(),
            'updated_by' => null,
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => [
            'status' => 'published',
            'published_at' => now(),
        ]);
    }

    public function visibleToPublic(): static
    {
        return $this->state(fn () => [
            'visibility' => 'publik',
        ]);
    }

    public function forFeature(string $feature): static
    {
        return $this->state(fn () => [
            'related_feature' => $feature,
        ]);
    }
}
