<?php

namespace App\Infrastructure\SchedulingAndLessons\Http\Controllers;

use App\Application\SchedulingAndLessons\DTOs\CreateAppointmentDTO;
use App\Application\SchedulingAndLessons\UseCases\CreateAppointmentUseCase;
use App\Http\Controllers\Controller;
use App\Infrastructure\SchedulingAndLessons\Http\Requests\StoreAppointmentRequest;
use Illuminate\Http\JsonResponse;

class AppointmentController extends Controller
{
    public function __construct(private readonly CreateAppointmentUseCase $createAppointment)
    {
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

        return response()->json([
            'data' => [
                'id' => $appointment->id,
                'student_id' => $appointment->studentId,
                'type' => $appointment->type->value,
                'date' => $appointment->period->getDate(),
                'start_time' => $appointment->period->getStartTime(),
                'end_time' => $appointment->period->getEndTime(),
                'status' => $appointment->status->value,
            ],
        ], 201);
    }
}
