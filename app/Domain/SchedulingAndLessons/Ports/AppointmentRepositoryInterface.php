<?php

namespace App\Domain\SchedulingAndLessons\Ports;

use App\Domain\SchedulingAndLessons\Entities\Appointment;
use App\Domain\SchedulingAndLessons\ValueObjects\AppointmentPeriod;

interface AppointmentRepositoryInterface
{
    public function save(Appointment $appointment): Appointment;

    /**
     * @return Appointment[]
     */
    public function findConflicting(int $tenantId, AppointmentPeriod $period, ?int $excludeId = null): array;

    public function findById(int $tenantId, int $id): ?Appointment;

    /**
     * @return Appointment[]
     */
    public function findByTenantAndMonth(int $tenantId, int $year, int $month): array;
}
