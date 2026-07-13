<?php

namespace App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Repositories;

use App\Domain\SchedulingAndLessons\Entities\Appointment;
use App\Domain\SchedulingAndLessons\Enums\AppointmentStatus;
use App\Domain\SchedulingAndLessons\Enums\AppointmentType;
use App\Domain\SchedulingAndLessons\Ports\AppointmentRepositoryInterface;
use App\Domain\SchedulingAndLessons\ValueObjects\AppointmentPeriod;
use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models\AppointmentModel;
use Carbon\Carbon;

final class EloquentAppointmentRepository implements AppointmentRepositoryInterface
{
    public function save(Appointment $appointment): Appointment
    {
        $model = AppointmentModel::create([
            'tenant_id' => $appointment->tenantId,
            'student_id' => $appointment->studentId,
            'type' => $appointment->type->value,
            'date' => $appointment->period->getDate(),
            'start_time' => $appointment->period->getStartTime(),
            'end_time' => $appointment->period->getEndTime(),
            'status' => $appointment->status->value,
        ]);

        return $this->toDomain($model);
    }

    public function findConflicting(int $tenantId, AppointmentPeriod $period, ?int $excludeId = null): array
    {
        $query = AppointmentModel::query()
            ->where('tenant_id', $tenantId)
            ->where('date', $period->getDate())
            ->lockForUpdate();

        if ($excludeId !== null) {
            $query->where('id', '!=', $excludeId);
        }

        $conflicting = [];

        foreach ($query->get() as $model) {
            $candidate = $this->toDomain($model);

            if ($candidate->period->overlaps($period)) {
                $conflicting[] = $candidate;
            }
        }

        return $conflicting;
    }

    public function findById(int $tenantId, int $id): ?Appointment
    {
        $model = AppointmentModel::query()->where('tenant_id', $tenantId)->find($id);

        return $model ? $this->toDomain($model) : null;
    }

    public function findByTenantAndMonth(int $tenantId, int $year, int $month): array
    {
        $start = Carbon::create($year, $month, 1)->startOfMonth()->toDateString();
        $end = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        $models = AppointmentModel::query()
            ->where('tenant_id', $tenantId)
            ->whereBetween('date', [$start, $end])
            ->orderBy('date')
            ->orderBy('start_time')
            ->get();

        return $models->map(fn (AppointmentModel $model) => $this->toDomain($model))->all();
    }

    private function toDomain(AppointmentModel $model): Appointment
    {
        return Appointment::reconstitute(
            $model->id,
            $model->tenant_id,
            $model->student_id,
            AppointmentType::from($model->type),
            new AppointmentPeriod($model->date, substr($model->start_time, 0, 5), substr($model->end_time, 0, 5)),
            AppointmentStatus::from($model->status),
        );
    }
}
