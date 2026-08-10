<?php

namespace Database\Factories;

use App\Models\TrialClass;
use Illuminate\Database\Eloquent\Factories\Factory;

class TrialClassFactory extends Factory
{
    protected $model = TrialClass::class;

    public function definition(): array
    {
        return [
            'subject' => $this->faker->randomElement(['Science', 'Math', 'Physics', 'Coding']),
            'starts_at' => now()->addDays(2),
            'capacity' => 4,
        ];
    }
}