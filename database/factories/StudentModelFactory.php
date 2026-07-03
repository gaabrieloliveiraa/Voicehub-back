<?php

namespace Database\Factories;

use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models\StudentModel;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

class StudentModelFactory extends Factory
{
    protected $model = StudentModel::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->optional()->phoneNumber(),
        ];
    }
}
