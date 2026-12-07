<?php

namespace Database\Factories;

use App\Models\PhotoEvidence;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PhotoEvidence>
 */
class PhotoEvidenceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $uploadedAt = fake()->dateTimeBetween('-2 days');
        $uploaderId = User::factory();

        return [
            'evidenceable_type' => 'App\\Models\\Expense',
            'evidenceable_id' => fake()->numberBetween(1, 1000),
            'evidence_type' => 'expense',
            'file_path' => 'expenses/'.$this->faker->uuid().'/evidence.jpg',
            'uploaded_by' => $uploaderId,
            'last_uploaded_by' => $uploaderId,
            'first_uploaded_at' => $uploadedAt,
            'uploaded_at' => $uploadedAt,
            'version' => 1,
        ];
    }
}
