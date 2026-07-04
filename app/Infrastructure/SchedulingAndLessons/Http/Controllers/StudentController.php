<?php

namespace App\Infrastructure\SchedulingAndLessons\Http\Controllers;

use App\Application\SchedulingAndLessons\DTOs\CreateStudentDTO;
use App\Application\SchedulingAndLessons\DTOs\UpdateStudentDTO;
use App\Application\SchedulingAndLessons\UseCases\CreateStudentUseCase;
use App\Application\SchedulingAndLessons\UseCases\DeleteStudentUseCase;
use App\Application\SchedulingAndLessons\UseCases\GetStudentUseCase;
use App\Application\SchedulingAndLessons\UseCases\ListStudentsUseCase;
use App\Application\SchedulingAndLessons\UseCases\UpdateStudentUseCase;
use App\Domain\SchedulingAndLessons\Entities\Student;
use App\Http\Controllers\Controller;
use App\Infrastructure\SchedulingAndLessons\Http\Requests\StoreStudentRequest;
use App\Infrastructure\SchedulingAndLessons\Http\Requests\UpdateStudentRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentController extends Controller
{
    public function __construct(
        private readonly CreateStudentUseCase $createStudent,
        private readonly UpdateStudentUseCase $updateStudent,
        private readonly ListStudentsUseCase $listStudents,
        private readonly GetStudentUseCase $getStudent,
        private readonly DeleteStudentUseCase $deleteStudent,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $students = $this->listStudents->execute($request->user()->tenant_id);

        return response()->json(['data' => array_map($this->toArray(...), $students)]);
    }

    public function store(StoreStudentRequest $request): JsonResponse
    {
        $student = $this->createStudent->execute(new CreateStudentDTO(
            tenantId: $request->user()->tenant_id,
            name: $request->validated('name'),
            email: $request->validated('email'),
            phone: $request->validated('phone'),
        ));

        return response()->json(['data' => $this->toArray($student)], 201);
    }

    public function show(Request $request, int $student): JsonResponse
    {
        $found = $this->getStudent->execute($request->user()->tenant_id, $student);

        return response()->json(['data' => $this->toArray($found)]);
    }

    public function update(UpdateStudentRequest $request, int $student): JsonResponse
    {
        $updated = $this->updateStudent->execute(new UpdateStudentDTO(
            tenantId: $request->user()->tenant_id,
            studentId: $student,
            name: $request->validated('name'),
            email: $request->validated('email'),
            phone: $request->validated('phone'),
        ));

        return response()->json(['data' => $this->toArray($updated)]);
    }

    public function destroy(Request $request, int $student): JsonResponse
    {
        $this->deleteStudent->execute($request->user()->tenant_id, $student);

        return response()->json(null, 204);
    }

    private function toArray(Student $student): array
    {
        return [
            'id' => $student->id,
            'name' => $student->name,
            'email' => $student->email,
            'phone' => $student->phone,
        ];
    }
}
