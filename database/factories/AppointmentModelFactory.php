<?php

namespace Database\Factories;

use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models\AppointmentModel;
use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models\StudentModel;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

class AppointmentModelFactory extends Factory
{
    protected $model = AppointmentModel::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'student_id' => StudentModel::factory(),
            'type' => fake()->randomElement(['CANTO', 'FONO']),
            'date' => fake()->dateTimeBetween('+1 day', '+30 days')->format('Y-m-d'),
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'status' => 'SCHEDULED',
        ];
    }
}
