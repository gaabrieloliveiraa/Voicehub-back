<?php

namespace Tests\Feature\SchedulingAndLessons;

use App\Domain\SchedulingAndLessons\Entities\Appointment;
use App\Domain\SchedulingAndLessons\Enums\AppointmentType;
use App\Domain\SchedulingAndLessons\ValueObjects\AppointmentPeriod;
use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models\StudentModel;
use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Repositories\EloquentAppointmentRepository;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EloquentAppointmentRepositoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_save_persists_and_returns_domain_appointment_with_id(): void
    {
        $tenant = Tenant::factory()->create();
        $student = StudentModel::factory()->for($tenant, 'tenant')->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $repository = new EloquentAppointmentRepository();

        $appointment = Appointment::schedule(
            $tenant->id,
            $student->id,
            AppointmentType::CANTO,
            new AppointmentPeriod('2026-09-01', '10:00', '11:00'),
        );

        $saved = $repository->save($appointment);

        $this->assertNotNull($saved->id);
        $this->assertDatabaseHas('appointments', [
            'id' => $saved->id,
            'tenant_id' => $tenant->id,
            'student_id' => $student->id,
            'type' => 'CANTO',
        ]);
    }

    public function test_find_conflicting_returns_only_overlapping_same_tenant_appointments(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $student = StudentModel::factory()->for($tenant, 'tenant')->create();
        $otherStudent = StudentModel::factory()->for($otherTenant, 'tenant')->create();
        $repository = new EloquentAppointmentRepository();

        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $repository->save(Appointment::schedule($tenant->id, $student->id, AppointmentType::CANTO, new AppointmentPeriod('2026-09-01', '10:00', '11:00')));
        $repository->save(Appointment::schedule($tenant->id, $student->id, AppointmentType::CANTO, new AppointmentPeriod('2026-09-01', '14:00', '15:00')));

        Sanctum::actingAs(User::factory()->for($otherTenant)->create());
        $repository->save(Appointment::schedule($otherTenant->id, $otherStudent->id, AppointmentType::CANTO, new AppointmentPeriod('2026-09-01', '10:00', '11:00')));

        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $conflicts = $repository->findConflicting($tenant->id, new AppointmentPeriod('2026-09-01', '10:30', '11:30'));

        $this->assertCount(1, $conflicts);
        $this->assertSame('10:00', $conflicts[0]->period->getStartTime());
    }

    public function test_find_conflicting_excludes_given_id(): void
    {
        $tenant = Tenant::factory()->create();
        $student = StudentModel::factory()->for($tenant, 'tenant')->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $repository = new EloquentAppointmentRepository();

        $existing = $repository->save(Appointment::schedule($tenant->id, $student->id, AppointmentType::CANTO, new AppointmentPeriod('2026-09-01', '10:00', '11:00')));

        $conflicts = $repository->findConflicting($tenant->id, new AppointmentPeriod('2026-09-01', '10:00', '11:00'), excludeId: $existing->id);

        $this->assertCount(0, $conflicts);
    }

    public function test_find_conflicting_locks_rows_for_update(): void
    {
        $tenant = Tenant::factory()->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $repository = new EloquentAppointmentRepository();

        DB::enableQueryLog();
        DB::transaction(function () use ($repository, $tenant) {
            $repository->findConflicting($tenant->id, new AppointmentPeriod('2026-09-01', '10:00', '11:00'));
        });
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertStringContainsStringIgnoringCase('for update', $log[array_key_last($log)]['query']);
    }

    public function test_find_by_id_returns_null_for_other_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $student = StudentModel::factory()->for($tenant, 'tenant')->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $repository = new EloquentAppointmentRepository();

        $saved = $repository->save(Appointment::schedule($tenant->id, $student->id, AppointmentType::CANTO, new AppointmentPeriod('2026-09-01', '10:00', '11:00')));

        Sanctum::actingAs(User::factory()->for($otherTenant)->create());

        $this->assertNull($repository->findById($otherTenant->id, $saved->id));
    }

    public function test_find_by_tenant_and_month_returns_only_matching_month_and_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $student = StudentModel::factory()->for($tenant, 'tenant')->create();
        $otherStudent = StudentModel::factory()->for($otherTenant, 'tenant')->create();
        $repository = new EloquentAppointmentRepository();

        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $inMonth = $repository->save(Appointment::schedule($tenant->id, $student->id, AppointmentType::CANTO, new AppointmentPeriod('2026-09-15', '10:00', '11:00')));
        $repository->save(Appointment::schedule($tenant->id, $student->id, AppointmentType::CANTO, new AppointmentPeriod('2026-08-31', '10:00', '11:00')));
        $repository->save(Appointment::schedule($tenant->id, $student->id, AppointmentType::CANTO, new AppointmentPeriod('2026-10-01', '10:00', '11:00')));

        Sanctum::actingAs(User::factory()->for($otherTenant)->create());
        $repository->save(Appointment::schedule($otherTenant->id, $otherStudent->id, AppointmentType::CANTO, new AppointmentPeriod('2026-09-15', '10:00', '11:00')));

        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $results = $repository->findByTenantAndMonth($tenant->id, 2026, 9);

        $this->assertCount(1, $results);
        $this->assertSame($inMonth->id, $results[0]->id);
    }

    public function test_find_by_tenant_and_month_orders_by_date_then_start_time(): void
    {
        $tenant = Tenant::factory()->create();
        $student = StudentModel::factory()->for($tenant, 'tenant')->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $repository = new EloquentAppointmentRepository();

        $second = $repository->save(Appointment::schedule($tenant->id, $student->id, AppointmentType::CANTO, new AppointmentPeriod('2026-09-15', '14:00', '15:00')));
        $first = $repository->save(Appointment::schedule($tenant->id, $student->id, AppointmentType::FONO, new AppointmentPeriod('2026-09-10', '09:00', '10:00')));
        $third = $repository->save(Appointment::schedule($tenant->id, $student->id, AppointmentType::CANTO, new AppointmentPeriod('2026-09-15', '08:00', '09:00')));

        $results = $repository->findByTenantAndMonth($tenant->id, 2026, 9);

        $this->assertSame([$first->id, $third->id, $second->id], array_map(fn ($a) => $a->id, $results));
    }
}
