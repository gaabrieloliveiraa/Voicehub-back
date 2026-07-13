<?php

namespace Tests\Support\SchedulingAndLessons;

use App\Domain\SchedulingAndLessons\Entities\Appointment;
use App\Domain\SchedulingAndLessons\Ports\AppointmentRepositoryInterface;
use App\Domain\SchedulingAndLessons\ValueObjects\AppointmentPeriod;

final class InMemoryAppointmentRepository implements AppointmentRepositoryInterface
{
    /** @var Appointment[] */
    public array $stored = [];
    private int $nextId = 1;

    public function save(Appointment $appointment): Appointment
    {
        $saved = Appointment::reconstitute(
            $this->nextId++,
            $appointment->tenantId,
            $appointment->studentId,
            $appointment->type,
            $appointment->period,
            $appointment->status,
        );
        $this->stored[] = $saved;

        return $saved;
    }

    public function findConflicting(int $tenantId, AppointmentPeriod $period, ?int $excludeId = null): array
    {
        return array_values(array_filter(
            $this->stored,
            fn (Appointment $a) => $a->tenantId === $tenantId && $a->id !== $excludeId && $a->period->overlaps($period),
        ));
    }

    public function findById(int $tenantId, int $id): ?Appointment
    {
        foreach ($this->stored as $appointment) {
            if ($appointment->tenantId === $tenantId && $appointment->id === $id) {
                return $appointment;
            }
        }

        return null;
    }

    public function findByTenantAndMonth(int $tenantId, int $year, int $month): array
    {
        $matches = array_filter(
            $this->stored,
            fn (Appointment $a) => $a->tenantId === $tenantId
                && (int) substr($a->period->getDate(), 0, 4) === $year
                && (int) substr($a->period->getDate(), 5, 2) === $month,
        );

        usort($matches, fn (Appointment $a, Appointment $b) => [$a->period->getDate(), $a->period->getStartTime()] <=> [$b->period->getDate(), $b->period->getStartTime()]);

        return array_values($matches);
    }
}
