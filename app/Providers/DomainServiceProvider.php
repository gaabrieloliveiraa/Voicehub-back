<?php

namespace App\Providers;

use App\Domain\SchedulingAndLessons\Ports\AppointmentRepositoryInterface;
use App\Domain\SchedulingAndLessons\Ports\StudentRepositoryInterface;
use App\Domain\SchedulingAndLessons\Ports\TransactionManagerInterface;
use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Repositories\EloquentAppointmentRepository;
use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Repositories\EloquentStudentRepository;
use App\Infrastructure\SchedulingAndLessons\Transaction\LaravelTransactionManager;
use Illuminate\Support\ServiceProvider;

class DomainServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AppointmentRepositoryInterface::class, EloquentAppointmentRepository::class);
        $this->app->bind(StudentRepositoryInterface::class, EloquentStudentRepository::class);
        $this->app->bind(TransactionManagerInterface::class, LaravelTransactionManager::class);
    }
}
