<?php

namespace App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Repositories;

use App\Domain\SchedulingAndLessons\Entities\Student;
use App\Domain\SchedulingAndLessons\Ports\StudentRepositoryInterface;
use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models\StudentModel;

final class EloquentStudentRepository implements StudentRepositoryInterface
{
    public function save(Student $student): Student
    {
        $model = StudentModel::create([
            'tenant_id' => $student->tenantId,
            'name' => $student->name,
            'email' => $student->email,
            'phone' => $student->phone,
        ]);

        return $this->toDomain($model);
    }

    public function findById(int $tenantId, int $id): ?Student
    {
        $model = StudentModel::query()->where('tenant_id', $tenantId)->find($id);

        return $model ? $this->toDomain($model) : null;
    }

    public function findAll(int $tenantId): array
    {
        return StudentModel::query()
            ->where('tenant_id', $tenantId)
            ->orderBy('name')
            ->get()
            ->map(fn (StudentModel $model) => $this->toDomain($model))
            ->all();
    }

    public function update(Student $student): Student
    {
        $model = StudentModel::query()->where('tenant_id', $student->tenantId)->findOrFail($student->id);

        $model->update([
            'name' => $student->name,
            'email' => $student->email,
            'phone' => $student->phone,
        ]);

        return $this->toDomain($model->fresh());
    }

    public function delete(int $tenantId, int $id): void
    {
        StudentModel::query()->where('tenant_id', $tenantId)->where('id', $id)->delete();
    }

    private function toDomain(StudentModel $model): Student
    {
        return Student::reconstitute($model->id, $model->tenant_id, $model->name, $model->email, $model->phone);
    }
}
