<?php

namespace App\Application\SchedulingAndLessons\UseCases;

use App\Domain\SchedulingAndLessons\Ports\AppointmentRepositoryInterface;

final class ListAppointmentsUseCase
{
    public function __construct(private readonly AppointmentRepositoryInterface $appointments)
    {
    }

    /** @return \App\Domain\SchedulingAndLessons\Entities\Appointment[] */
    public function execute(int $tenantId, int $year, int $month): array
    {
        return $this->appointments->findByTenantAndMonth($tenantId, $year, $month);
    }
}
