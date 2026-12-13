<?php

namespace Database\Factories;

use App\Models\KnowledgeArticle;
use App\Models\KnowledgeFeedback;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KnowledgeFeedback>
 */
class KnowledgeFeedbackFactory extends Factory
{
    protected $model = KnowledgeFeedback::class;

    public function definition(): array
    {
        return [
            'knowledge_article_id' => KnowledgeArticle::factory(),
            'user_id' => User::factory()->state(['role' => 'staff']),
            'status' => 'pending',
            'message' => fake()->sentence(12),
            'review_note' => null,
            'reviewed_by' => null,
            'reviewed_at' => null,
        ];
    }

    public function accepted(): static
    {
        return $this->state(fn () => [
            'status' => 'accepted',
            'reviewed_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => [
            'status' => 'rejected',
            'reviewed_at' => now(),
        ]);
    }
}
