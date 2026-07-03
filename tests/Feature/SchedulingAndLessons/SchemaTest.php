<?php

namespace Tests\Feature\SchedulingAndLessons;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenants_table_exists(): void
    {
        $this->assertTrue(Schema::hasTable('tenants'));
        $this->assertTrue(Schema::hasColumns('tenants', ['id', 'name']));
    }

    public function test_users_table_has_tenant_id(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'tenant_id'));
    }

    public function test_students_table_exists(): void
    {
        $this->assertTrue(Schema::hasColumns('students', ['id', 'tenant_id', 'name', 'email', 'phone']));
    }

    public function test_appointments_table_exists(): void
    {
        $this->assertTrue(Schema::hasColumns(
            'appointments',
            ['id', 'tenant_id', 'student_id', 'type', 'date', 'start_time', 'end_time', 'status'],
        ));
    }
}
