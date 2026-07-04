<?php

namespace Tests\Feature\SchedulingAndLessons;

use App\Domain\SchedulingAndLessons\Ports\AppointmentRepositoryInterface;
use App\Domain\SchedulingAndLessons\Ports\StudentRepositoryInterface;
use App\Domain\SchedulingAndLessons\Ports\TransactionManagerInterface;
use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Repositories\EloquentAppointmentRepository;
use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Repositories\EloquentStudentRepository;
use App\Infrastructure\SchedulingAndLessons\Transaction\LaravelTransactionManager;
use Tests\TestCase;

class DomainServiceProviderTest extends TestCase
{
    public function test_appointment_repository_interface_resolves_to_eloquent_adapter(): void
    {
        $this->assertInstanceOf(EloquentAppointmentRepository::class, $this->app->make(AppointmentRepositoryInterface::class));
    }

    public function test_student_repository_interface_resolves_to_eloquent_adapter(): void
    {
        $this->assertInstanceOf(EloquentStudentRepository::class, $this->app->make(StudentRepositoryInterface::class));
    }

    public function test_transaction_manager_interface_resolves_to_laravel_adapter(): void
    {
        $this->assertInstanceOf(LaravelTransactionManager::class, $this->app->make(TransactionManagerInterface::class));
    }
}
