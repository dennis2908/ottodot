<?php

namespace Database\Factories;

use App\Models\ParentUser;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

class StudentFactory extends Factory
{
    protected $model = Student::class;

    public function definition(): array
    {
        return [
            'parent_id' => ParentUser::factory(),
            'name' => $this->faker->firstName(),
            'age' => $this->faker->numberBetween(6, 12),
        ];
    }
}