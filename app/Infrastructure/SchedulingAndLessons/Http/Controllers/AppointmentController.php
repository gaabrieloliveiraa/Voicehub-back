<?php

namespace App\Infrastructure\SchedulingAndLessons\Http\Controllers;

use App\Application\SchedulingAndLessons\DTOs\CreateAppointmentDTO;
use App\Application\SchedulingAndLessons\UseCases\CreateAppointmentUseCase;
use App\Application\SchedulingAndLessons\UseCases\ListAppointmentsUseCase;
use App\Domain\SchedulingAndLessons\Entities\Appointment;
use App\Http\Controllers\Controller;
use App\Infrastructure\SchedulingAndLessons\Http\Requests\StoreAppointmentRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppointmentController extends Controller
{
    public function __construct(
        private readonly CreateAppointmentUseCase $createAppointment,
        private readonly ListAppointmentsUseCase $listAppointments,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $appointments = $this->listAppointments->execute(
            $request->user()->tenant_id,
            (int) $validated['year'],
            (int) $validated['month'],
        );

        return response()->json(['data' => array_map($this->toArray(...), $appointments)]);
    }

    public function store(StoreAppointmentRequest $request): JsonResponse
    {
        $appointment = $this->createAppointment->execute(new CreateAppointmentDTO(
            tenantId: $request->user()->tenant_id,
            studentId: (int) $request->validated('student_id'),
            type: $request->validated('type'),
            date: $request->validated('date'),
            startTime: $request->validated('start_time'),
            endTime: $request->validated('end_time'),
        ));

        return response()->json(['data' => $this->toArray($appointment)], 201);
    }

    private function toArray(Appointment $appointment): array
    {
        return [
            'id' => $appointment->id,
            'student_id' => $appointment->studentId,
            'type' => $appointment->type->value,
            'date' => $appointment->period->getDate(),
            'start_time' => $appointment->period->getStartTime(),
            'end_time' => $appointment->period->getEndTime(),
            'status' => $appointment->status->value,
        ];
    }
}
