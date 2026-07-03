# SchedulingAndLessons Core Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the first vertical slice of voiceHUB — the `SchedulingAndLessons` bounded context (Appointments + Students) — as a hexagonal/DDD Laravel 11 API (`voiceHUB-api`) plus a React 19 + TS + Tailwind form (`voiceHUB-web`) that creates appointments end-to-end.

**Architecture:** Laravel 11 API-only backend organized as Domain (framework-free PHP) → Application (use cases depending only on Domain ports) → Infrastructure (Eloquent adapters, Sanctum-protected controllers). Single-database multi-tenancy via a fail-closed Eloquent Global Scope keyed on the authenticated user's `tenant_id`. React frontend consumes the API over Axios/Sanctum.

**Tech Stack:** PHP 8.3, Laravel 11, Sanctum, MySQL 8, PHPUnit. React 19, TypeScript, Vite, Tailwind CSS, Axios.

## Global Constraints

- Domain layer (`app/Domain/...`) must not import any `Illuminate\*` class — plain PHP only.
- `tenant_id` is never read from request input — always from `auth()->user()->tenant_id`.
- Every Eloquent model under this context applies `TenantScope`, which is fail-closed: unauthenticated context filters to a tenant_id that matches no row (`-1`), never returns unfiltered data.
- Every write endpoint validates via a `FormRequest` with explicit `max` lengths and format rules; no endpoint trusts client-supplied type/format.
- Every domain/application exception maps to a JSON response with a generic message — never a stack trace or internal detail.
- Conflict detection for appointments runs inside a DB transaction with `lockForUpdate()` — check-then-act is atomic.
- Commit after every task.

---

### Task 1: Scaffold the Laravel API project

**Files:**
- Create: entire `voiceHUB-api` Laravel skeleton (via Composer), merged into the existing repo (which already has `docs/superpowers/`)
- Modify: `voiceHUB-api/.env`

**Interfaces:**
- Produces: a working Laravel 11 skeleton with `routes/api.php`, Sanctum installed, `App\Models\User` at `app/Models/User.php`, MySQL connection configured and reachable.

- [ ] **Step 1: Scaffold Laravel into a temp dir, then merge**

```bash
cd "d:/Empresa - Revenode"
composer create-project laravel/laravel:^11.0 voiceHUB-api-scaffold-tmp
cp -a voiceHUB-api-scaffold-tmp/. voiceHUB-api/
rm -rf voiceHUB-api-scaffold-tmp
```

- [ ] **Step 2: Configure `.env` for MySQL**

Edit `voiceHUB-api/.env`, set:

```
APP_NAME=voiceHUB
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=voicehub
DB_USERNAME=root
DB_PASSWORD=
```

Adjust `DB_USERNAME`/`DB_PASSWORD` to match your local MySQL if different.

- [ ] **Step 3: Create the database**

```bash
mysql -u root -e "CREATE DATABASE IF NOT EXISTS voicehub CHARACTER SET utf8mb4;"
mysql -u root -e "CREATE DATABASE IF NOT EXISTS voicehub_testing CHARACTER SET utf8mb4;"
```

- [ ] **Step 4: Install Sanctum + API scaffolding, run migrations**

```bash
cd "d:/Empresa - Revenode/voiceHUB-api"
php artisan install:api
```
Answer `yes` when asked to run pending migrations.

- [ ] **Step 5: Configure the testing environment**

Create `voiceHUB-api/.env.testing` (copy of `.env` with `DB_DATABASE=voicehub_testing` and `APP_ENV=testing`).

- [ ] **Step 6: Verify**

```bash
php artisan route:list --path=api
composer show laravel/sanctum
```
Expected: `routes/api.php` registered, `laravel/sanctum` listed as installed.

- [ ] **Step 7: Commit**

```bash
cd "d:/Empresa - Revenode/voiceHUB-api"
git add -A
git commit -m "chore: scaffold Laravel 11 API with Sanctum and MySQL"
```

---

### Task 2: `AppointmentPeriod` value object

**Files:**
- Create: `app/Domain/SchedulingAndLessons/Exceptions/InvalidPeriodException.php`
- Create: `app/Domain/SchedulingAndLessons/ValueObjects/AppointmentPeriod.php`
- Test: `tests/Unit/Domain/SchedulingAndLessons/AppointmentPeriodTest.php`

**Interfaces:**
- Produces: `AppointmentPeriod::__construct(string $date, string $startTime, string $endTime)`, `getDate(): string`, `getStartTime(): string`, `getEndTime(): string`, `overlaps(AppointmentPeriod $other): bool`. Throws `InvalidPeriodException` when `endTime <= startTime`.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Domain\SchedulingAndLessons;

use App\Domain\SchedulingAndLessons\Exceptions\InvalidPeriodException;
use App\Domain\SchedulingAndLessons\ValueObjects\AppointmentPeriod;
use PHPUnit\Framework\TestCase;

class AppointmentPeriodTest extends TestCase
{
    public function test_rejects_end_time_before_start_time(): void
    {
        $this->expectException(InvalidPeriodException::class);

        new AppointmentPeriod('2026-08-10', '11:00', '10:00');
    }

    public function test_rejects_equal_start_and_end_time(): void
    {
        $this->expectException(InvalidPeriodException::class);

        new AppointmentPeriod('2026-08-10', '10:00', '10:00');
    }

    public function test_exposes_date_and_times(): void
    {
        $period = new AppointmentPeriod('2026-08-10', '10:00', '11:00');

        $this->assertSame('2026-08-10', $period->getDate());
        $this->assertSame('10:00', $period->getStartTime());
        $this->assertSame('11:00', $period->getEndTime());
    }

    public function test_does_not_overlap_on_different_dates(): void
    {
        $a = new AppointmentPeriod('2026-08-10', '10:00', '11:00');
        $b = new AppointmentPeriod('2026-08-11', '10:00', '11:00');

        $this->assertFalse($a->overlaps($b));
    }

    public function test_does_not_overlap_when_adjacent(): void
    {
        $a = new AppointmentPeriod('2026-08-10', '10:00', '11:00');
        $b = new AppointmentPeriod('2026-08-10', '11:00', '12:00');

        $this->assertFalse($a->overlaps($b));
    }

    public function test_overlaps_when_partially_intersecting(): void
    {
        $a = new AppointmentPeriod('2026-08-10', '10:00', '11:00');
        $b = new AppointmentPeriod('2026-08-10', '10:30', '11:30');

        $this->assertTrue($a->overlaps($b));
    }

    public function test_overlaps_when_one_contains_the_other(): void
    {
        $a = new AppointmentPeriod('2026-08-10', '09:00', '12:00');
        $b = new AppointmentPeriod('2026-08-10', '10:00', '11:00');

        $this->assertTrue($a->overlaps($b));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
php artisan test --filter=AppointmentPeriodTest
```
Expected: FAIL — class `AppointmentPeriod` not found.

- [ ] **Step 3: Write `InvalidPeriodException`**

```php
<?php

namespace App\Domain\SchedulingAndLessons\Exceptions;

final class InvalidPeriodException extends \DomainException
{
}
```

- [ ] **Step 4: Write `AppointmentPeriod`**

```php
<?php

namespace App\Domain\SchedulingAndLessons\ValueObjects;

use App\Domain\SchedulingAndLessons\Exceptions\InvalidPeriodException;
use DateTimeImmutable;

final class AppointmentPeriod
{
    private readonly DateTimeImmutable $date;
    private readonly DateTimeImmutable $startsAt;
    private readonly DateTimeImmutable $endsAt;
    private readonly string $startTime;
    private readonly string $endTime;

    public function __construct(string $date, string $startTime, string $endTime)
    {
        $this->date = new DateTimeImmutable($date);
        $this->startsAt = new DateTimeImmutable("{$date} {$startTime}");
        $this->endsAt = new DateTimeImmutable("{$date} {$endTime}");
        $this->startTime = $startTime;
        $this->endTime = $endTime;

        if ($this->endsAt <= $this->startsAt) {
            throw new InvalidPeriodException('End time must be after start time.');
        }
    }

    public function getDate(): string
    {
        return $this->date->format('Y-m-d');
    }

    public function getStartTime(): string
    {
        return $this->startTime;
    }

    public function getEndTime(): string
    {
        return $this->endTime;
    }

    public function overlaps(self $other): bool
    {
        if ($this->getDate() !== $other->getDate()) {
            return false;
        }

        return $this->startsAt < $other->endsAt && $other->startsAt < $this->endsAt;
    }
}
```

- [ ] **Step 5: Run test to verify it passes**

```bash
php artisan test --filter=AppointmentPeriodTest
```
Expected: PASS (7 tests).

- [ ] **Step 6: Commit**

```bash
git add app/Domain/SchedulingAndLessons/ValueObjects/AppointmentPeriod.php app/Domain/SchedulingAndLessons/Exceptions/InvalidPeriodException.php tests/Unit/Domain/SchedulingAndLessons/AppointmentPeriodTest.php
git commit -m "feat(domain): add AppointmentPeriod value object"
```

---

### Task 3: `AppointmentType`, `AppointmentStatus` enums and `Appointment` entity

**Files:**
- Create: `app/Domain/SchedulingAndLessons/Enums/AppointmentType.php`
- Create: `app/Domain/SchedulingAndLessons/Enums/AppointmentStatus.php`
- Create: `app/Domain/SchedulingAndLessons/Entities/Appointment.php`
- Test: `tests/Unit/Domain/SchedulingAndLessons/AppointmentTest.php`

**Interfaces:**
- Consumes: `AppointmentPeriod` (Task 2).
- Produces: `Appointment::schedule(int $tenantId, int $studentId, AppointmentType $type, AppointmentPeriod $period): self`, `Appointment::reconstitute(int $id, int $tenantId, int $studentId, AppointmentType $type, AppointmentPeriod $period, AppointmentStatus $status): self`, readonly properties `id`, `tenantId`, `studentId`, `type`, `period`, `status`.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Domain\SchedulingAndLessons;

use App\Domain\SchedulingAndLessons\Entities\Appointment;
use App\Domain\SchedulingAndLessons\Enums\AppointmentStatus;
use App\Domain\SchedulingAndLessons\Enums\AppointmentType;
use App\Domain\SchedulingAndLessons\ValueObjects\AppointmentPeriod;
use PHPUnit\Framework\TestCase;

class AppointmentTest extends TestCase
{
    public function test_schedule_creates_appointment_with_scheduled_status(): void
    {
        $period = new AppointmentPeriod('2026-08-10', '10:00', '11:00');

        $appointment = Appointment::schedule(1, 2, AppointmentType::CANTO, $period);

        $this->assertNull($appointment->id);
        $this->assertSame(1, $appointment->tenantId);
        $this->assertSame(2, $appointment->studentId);
        $this->assertSame(AppointmentType::CANTO, $appointment->type);
        $this->assertSame(AppointmentStatus::SCHEDULED, $appointment->status);
        $this->assertSame($period, $appointment->period);
    }

    public function test_reconstitute_preserves_id_and_status(): void
    {
        $period = new AppointmentPeriod('2026-08-10', '10:00', '11:00');

        $appointment = Appointment::reconstitute(99, 1, 2, AppointmentType::FONO, $period, AppointmentStatus::COMPLETED);

        $this->assertSame(99, $appointment->id);
        $this->assertSame(AppointmentType::FONO, $appointment->type);
        $this->assertSame(AppointmentStatus::COMPLETED, $appointment->status);
    }

    public function test_appointment_type_only_accepts_canto_or_fono(): void
    {
        $this->expectException(\ValueError::class);

        AppointmentType::from('BALLET');
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
php artisan test --filter=AppointmentTest
```
Expected: FAIL — classes not found.

- [ ] **Step 3: Write the enums**

```php
<?php

namespace App\Domain\SchedulingAndLessons\Enums;

enum AppointmentType: string
{
    case CANTO = 'CANTO';
    case FONO = 'FONO';
}
```

```php
<?php

namespace App\Domain\SchedulingAndLessons\Enums;

enum AppointmentStatus: string
{
    case SCHEDULED = 'SCHEDULED';
    case COMPLETED = 'COMPLETED';
    case CANCELED = 'CANCELED';
}
```

- [ ] **Step 4: Write the `Appointment` entity**

```php
<?php

namespace App\Domain\SchedulingAndLessons\Entities;

use App\Domain\SchedulingAndLessons\Enums\AppointmentStatus;
use App\Domain\SchedulingAndLessons\Enums\AppointmentType;
use App\Domain\SchedulingAndLessons\ValueObjects\AppointmentPeriod;

final class Appointment
{
    private function __construct(
        public readonly ?int $id,
        public readonly int $tenantId,
        public readonly int $studentId,
        public readonly AppointmentType $type,
        public readonly AppointmentPeriod $period,
        public readonly AppointmentStatus $status,
    ) {
    }

    public static function schedule(
        int $tenantId,
        int $studentId,
        AppointmentType $type,
        AppointmentPeriod $period,
    ): self {
        return new self(null, $tenantId, $studentId, $type, $period, AppointmentStatus::SCHEDULED);
    }

    public static function reconstitute(
        int $id,
        int $tenantId,
        int $studentId,
        AppointmentType $type,
        AppointmentPeriod $period,
        AppointmentStatus $status,
    ): self {
        return new self($id, $tenantId, $studentId, $type, $period, $status);
    }
}
```

- [ ] **Step 5: Run test to verify it passes**

```bash
php artisan test --filter=AppointmentTest
```
Expected: PASS (3 tests).

- [ ] **Step 6: Commit**

```bash
git add app/Domain/SchedulingAndLessons/Enums app/Domain/SchedulingAndLessons/Entities/Appointment.php tests/Unit/Domain/SchedulingAndLessons/AppointmentTest.php
git commit -m "feat(domain): add AppointmentType/AppointmentStatus enums and Appointment entity"
```

---

### Task 4: `Student` entity

**Files:**
- Create: `app/Domain/SchedulingAndLessons/Exceptions/InvalidStudentDataException.php`
- Create: `app/Domain/SchedulingAndLessons/Entities/Student.php`
- Test: `tests/Unit/Domain/SchedulingAndLessons/StudentTest.php`

**Interfaces:**
- Produces: `Student::register(int $tenantId, string $name, string $email, ?string $phone = null): self`, `Student::reconstitute(int $id, int $tenantId, string $name, string $email, ?string $phone): self`, `withUpdatedDetails(string $name, string $email, ?string $phone): self`, readonly properties `id`, `tenantId`, `name`, `email`, `phone`.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Domain\SchedulingAndLessons;

use App\Domain\SchedulingAndLessons\Entities\Student;
use App\Domain\SchedulingAndLessons\Exceptions\InvalidStudentDataException;
use PHPUnit\Framework\TestCase;

class StudentTest extends TestCase
{
    public function test_register_creates_student_without_id(): void
    {
        $student = Student::register(1, 'Ana Silva', 'ana@example.com', '11999990000');

        $this->assertNull($student->id);
        $this->assertSame(1, $student->tenantId);
        $this->assertSame('Ana Silva', $student->name);
        $this->assertSame('ana@example.com', $student->email);
        $this->assertSame('11999990000', $student->phone);
    }

    public function test_register_allows_null_phone(): void
    {
        $student = Student::register(1, 'Ana Silva', 'ana@example.com');

        $this->assertNull($student->phone);
    }

    public function test_register_rejects_empty_name(): void
    {
        $this->expectException(InvalidStudentDataException::class);

        Student::register(1, '   ', 'ana@example.com');
    }

    public function test_register_rejects_empty_email(): void
    {
        $this->expectException(InvalidStudentDataException::class);

        Student::register(1, 'Ana Silva', '   ');
    }

    public function test_with_updated_details_preserves_id_and_tenant(): void
    {
        $student = Student::reconstitute(5, 1, 'Ana Silva', 'ana@example.com', null);

        $updated = $student->withUpdatedDetails('Ana S. Silva', 'ana2@example.com', '11988887777');

        $this->assertSame(5, $updated->id);
        $this->assertSame(1, $updated->tenantId);
        $this->assertSame('Ana S. Silva', $updated->name);
        $this->assertSame('ana2@example.com', $updated->email);
        $this->assertSame('11988887777', $updated->phone);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
php artisan test --filter=StudentTest
```
Expected: FAIL — classes not found.

- [ ] **Step 3: Write `InvalidStudentDataException`**

```php
<?php

namespace App\Domain\SchedulingAndLessons\Exceptions;

final class InvalidStudentDataException extends \DomainException
{
}
```

- [ ] **Step 4: Write the `Student` entity**

```php
<?php

namespace App\Domain\SchedulingAndLessons\Entities;

use App\Domain\SchedulingAndLessons\Exceptions\InvalidStudentDataException;

final class Student
{
    private function __construct(
        public readonly ?int $id,
        public readonly int $tenantId,
        public readonly string $name,
        public readonly string $email,
        public readonly ?string $phone,
    ) {
    }

    public static function register(int $tenantId, string $name, string $email, ?string $phone = null): self
    {
        $name = trim($name);
        $email = trim($email);

        if ($name === '') {
            throw new InvalidStudentDataException('Name is required.');
        }

        if ($email === '') {
            throw new InvalidStudentDataException('Email is required.');
        }

        return new self(null, $tenantId, $name, $email, $phone);
    }

    public static function reconstitute(int $id, int $tenantId, string $name, string $email, ?string $phone): self
    {
        return new self($id, $tenantId, $name, $email, $phone);
    }

    public function withUpdatedDetails(string $name, string $email, ?string $phone): self
    {
        $draft = self::register($this->tenantId, $name, $email, $phone);

        return new self($this->id, $this->tenantId, $draft->name, $draft->email, $phone);
    }
}
```

- [ ] **Step 5: Run test to verify it passes**

```bash
php artisan test --filter=StudentTest
```
Expected: PASS (5 tests).

- [ ] **Step 6: Commit**

```bash
git add app/Domain/SchedulingAndLessons/Entities/Student.php app/Domain/SchedulingAndLessons/Exceptions/InvalidStudentDataException.php tests/Unit/Domain/SchedulingAndLessons/StudentTest.php
git commit -m "feat(domain): add Student entity"
```

---

### Task 5: Domain exceptions and ports (repository/transaction interfaces)

**Files:**
- Create: `app/Domain/SchedulingAndLessons/Exceptions/AppointmentConflictException.php`
- Create: `app/Domain/SchedulingAndLessons/Exceptions/StudentNotFoundException.php`
- Create: `app/Domain/SchedulingAndLessons/Exceptions/InvalidStudentReferenceException.php`
- Create: `app/Domain/SchedulingAndLessons/Exceptions/AppointmentNotFoundException.php`
- Create: `app/Domain/SchedulingAndLessons/Ports/AppointmentRepositoryInterface.php`
- Create: `app/Domain/SchedulingAndLessons/Ports/StudentRepositoryInterface.php`
- Create: `app/Domain/SchedulingAndLessons/Ports/TransactionManagerInterface.php`

**Interfaces:**
- Consumes: `Appointment` (Task 3), `Student` (Task 4), `AppointmentPeriod` (Task 2).
- Produces: `AppointmentRepositoryInterface::save/findConflicting/findById`, `StudentRepositoryInterface::save/findById/findAll/update/delete`, `TransactionManagerInterface::run(callable $work): mixed`. These are the seams Task 8–12 implement/consume.

Two distinct "not found" exceptions exist on purpose: `StudentNotFoundException` is for **direct** access to a student resource (`GET/PUT/DELETE /api/students/{id}`) and maps to HTTP 404. `InvalidStudentReferenceException` is for when a student is referenced **indirectly** as a foreign key on another write (creating an appointment with a `student_id` that doesn't belong to the tenant) and maps to HTTP 422 — it reads like an ordinary validation failure, so it never signals "this ID exists but isn't yours" the way a 404/403 split would.

- [ ] **Step 1: Write the exceptions**

```php
<?php

namespace App\Domain\SchedulingAndLessons\Exceptions;

final class AppointmentConflictException extends \DomainException
{
}
```

```php
<?php

namespace App\Domain\SchedulingAndLessons\Exceptions;

final class StudentNotFoundException extends \DomainException
{
}
```

```php
<?php

namespace App\Domain\SchedulingAndLessons\Exceptions;

final class InvalidStudentReferenceException extends \DomainException
{
}
```

```php
<?php

namespace App\Domain\SchedulingAndLessons\Exceptions;

final class AppointmentNotFoundException extends \DomainException
{
}
```

- [ ] **Step 2: Write `AppointmentRepositoryInterface`**

```php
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
}
```

- [ ] **Step 3: Write `StudentRepositoryInterface`**

```php
<?php

namespace App\Domain\SchedulingAndLessons\Ports;

use App\Domain\SchedulingAndLessons\Entities\Student;

interface StudentRepositoryInterface
{
    public function save(Student $student): Student;

    public function findById(int $tenantId, int $id): ?Student;

    /**
     * @return Student[]
     */
    public function findAll(int $tenantId): array;

    public function update(Student $student): Student;

    public function delete(int $tenantId, int $id): void;
}
```

- [ ] **Step 4: Write `TransactionManagerInterface`**

```php
<?php

namespace App\Domain\SchedulingAndLessons\Ports;

interface TransactionManagerInterface
{
    public function run(callable $work): mixed;
}
```

- [ ] **Step 5: Verify syntax**

```bash
php -l app/Domain/SchedulingAndLessons/Exceptions/AppointmentConflictException.php
php -l app/Domain/SchedulingAndLessons/Exceptions/StudentNotFoundException.php
php -l app/Domain/SchedulingAndLessons/Exceptions/InvalidStudentReferenceException.php
php -l app/Domain/SchedulingAndLessons/Exceptions/AppointmentNotFoundException.php
php -l app/Domain/SchedulingAndLessons/Ports/AppointmentRepositoryInterface.php
php -l app/Domain/SchedulingAndLessons/Ports/StudentRepositoryInterface.php
php -l app/Domain/SchedulingAndLessons/Ports/TransactionManagerInterface.php
```
Expected: `No syntax errors detected` for each.

- [ ] **Step 6: Commit**

```bash
git add app/Domain/SchedulingAndLessons/Exceptions app/Domain/SchedulingAndLessons/Ports
git commit -m "feat(domain): add domain exceptions and repository/transaction ports"
```

---

### Task 6: Migrations and factories (tenants, users, students, appointments)

**Files:**
- Create: `database/migrations/xxxx_create_tenants_table.php`
- Create: `database/migrations/xxxx_add_tenant_id_to_users_table.php`
- Create: `database/migrations/xxxx_create_students_table.php`
- Create: `database/migrations/xxxx_create_appointments_table.php`
- Create: `app/Models/Tenant.php`
- Modify: `app/Models/User.php`
- Modify: `database/factories/UserFactory.php`
- Create: `database/factories/TenantFactory.php`
- Test: `tests/Feature/SchedulingAndLessons/SchemaTest.php`

**Interfaces:**
- Produces: `tenants` table, `users.tenant_id`, `students` table, `appointments` table, `App\Models\Tenant`, `Tenant::factory()`, `User::factory()` (now tenant-aware).

Use `php artisan make:migration <name>` for each so Laravel timestamps the filenames correctly and in the right order (tenants → add_tenant_id_to_users → students → appointments).

- [ ] **Step 1: Write the failing schema test**

```php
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
```

- [ ] **Step 2: Run test to verify it fails**

```bash
php artisan test --filter=SchemaTest
```
Expected: FAIL — tables don't exist yet.

- [ ] **Step 3: Create the migrations**

```bash
php artisan make:migration create_tenants_table
php artisan make:migration add_tenant_id_to_users_table
php artisan make:migration create_students_table
php artisan make:migration create_appointments_table
```

`create_tenants_table`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
```

`add_tenant_id_to_users_table`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('tenant_id')->after('id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tenant_id');
        });
    }
};
```

`create_students_table`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
```

`create_appointments_table`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('status', 20)->default('SCHEDULED');
            $table->timestamps();

            $table->index(['tenant_id', 'date']);
        });

        DB::statement('ALTER TABLE appointments ADD CONSTRAINT chk_appointment_period CHECK (end_time > start_time)');
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
```

- [ ] **Step 4: Create the `Tenant` model**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Tenant extends Model
{
    use HasFactory;

    protected $fillable = ['name'];
}
```

- [ ] **Step 5: Add `tenant_id` to `User`**

Open `app/Models/User.php` and add `'tenant_id'` to the `$fillable` array, and add:

```php
public function tenant(): \Illuminate\Database\Eloquent\Relations\BelongsTo
{
    return $this->belongsTo(Tenant::class);
}
```

- [ ] **Step 6: Create `TenantFactory`**

```php
<?php

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    public function definition(): array
    {
        return [
            'name' => fake()->company(),
        ];
    }
}
```

- [ ] **Step 7: Update `UserFactory` to be tenant-aware**

Open `database/factories/UserFactory.php`, add to the `definition()` array:

```php
'tenant_id' => \App\Models\Tenant::factory(),
```

- [ ] **Step 8: Run migrations and test**

```bash
php artisan migrate:fresh --env=testing
php artisan test --filter=SchemaTest
```
Expected: PASS (4 tests).

- [ ] **Step 9: Commit**

```bash
git add database/migrations database/factories/TenantFactory.php database/factories/UserFactory.php app/Models/Tenant.php app/Models/User.php tests/Feature/SchedulingAndLessons/SchemaTest.php
git commit -m "feat(infra): add tenants/students/appointments schema and factories"
```

---

### Task 7: `TenantScope`, `AppointmentModel`, `StudentModel`

**Files:**
- Create: `app/Infrastructure/SchedulingAndLessons/Persistence/Eloquent/Scopes/TenantScope.php`
- Create: `app/Infrastructure/SchedulingAndLessons/Persistence/Eloquent/Models/AppointmentModel.php`
- Create: `app/Infrastructure/SchedulingAndLessons/Persistence/Eloquent/Models/StudentModel.php`
- Create: `database/factories/AppointmentModelFactory.php`
- Create: `database/factories/StudentModelFactory.php`
- Test: `tests/Feature/SchedulingAndLessons/TenantScopeTest.php`

**Interfaces:**
- Consumes: `students`/`appointments` tables (Task 6).
- Produces: `AppointmentModel` (table `appointments`), `StudentModel` (table `students`), both tenant-scoped and auto-filling `tenant_id` on create. Task 8/9 build repositories on top of these.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\SchedulingAndLessons;

use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models\StudentModel;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TenantScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_model_auto_fills_tenant_id_from_authenticated_user(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create();
        Sanctum::actingAs($user);

        $student = StudentModel::create(['name' => 'Ana', 'email' => 'ana@example.com']);

        $this->assertSame($tenant->id, $student->tenant_id);
    }

    public function test_query_only_returns_rows_of_the_authenticated_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        StudentModel::factory()->for($tenantA, 'tenant')->create(['name' => 'From A']);
        StudentModel::factory()->for($tenantB, 'tenant')->create(['name' => 'From B']);

        $userA = User::factory()->for($tenantA)->create();
        Sanctum::actingAs($userA);

        $names = StudentModel::all()->pluck('name')->all();

        $this->assertSame(['From A'], $names);
    }

    public function test_query_returns_nothing_when_unauthenticated(): void
    {
        $tenant = Tenant::factory()->create();
        StudentModel::factory()->for($tenant, 'tenant')->create();

        $this->assertCount(0, StudentModel::all());
    }
}
```

Note: `StudentModel` doesn't have a `tenant` relation defined in the model itself required for `for($tenant, 'tenant')` — Step 4 below defines `belongsTo(Tenant::class, 'tenant_id')` named `tenant` to satisfy this.

- [ ] **Step 2: Run test to verify it fails**

```bash
php artisan test --filter=TenantScopeTest
```
Expected: FAIL — classes not found.

- [ ] **Step 3: Write `TenantScope`**

```php
<?php

namespace App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

final class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tenantId = auth()->check() ? auth()->user()->tenant_id : -1;

        $builder->where($model->getTable() . '.tenant_id', $tenantId);
    }
}
```

- [ ] **Step 4: Write `StudentModel`**

```php
<?php

namespace App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models;

use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Scopes\TenantScope;
use App\Models\Tenant;
use Database\Factories\StudentModelFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentModel extends Model
{
    use HasFactory;

    protected $table = 'students';

    protected $fillable = ['tenant_id', 'name', 'email', 'phone'];

    protected static function newFactory(): StudentModelFactory
    {
        return StudentModelFactory::new();
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (self $model) {
            if (empty($model->tenant_id) && auth()->check()) {
                $model->tenant_id = auth()->user()->tenant_id;
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
```

- [ ] **Step 5: Write `AppointmentModel`**

```php
<?php

namespace App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models;

use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Scopes\TenantScope;
use App\Models\Tenant;
use Database\Factories\AppointmentModelFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentModel extends Model
{
    use HasFactory;

    protected $table = 'appointments';

    protected $fillable = ['tenant_id', 'student_id', 'type', 'date', 'start_time', 'end_time', 'status'];

    protected static function newFactory(): AppointmentModelFactory
    {
        return AppointmentModelFactory::new();
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (self $model) {
            if (empty($model->tenant_id) && auth()->check()) {
                $model->tenant_id = auth()->user()->tenant_id;
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudentModel::class, 'student_id');
    }
}
```

- [ ] **Step 6: Write the factories**

```php
<?php

namespace Database\Factories;

use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models\StudentModel;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

class StudentModelFactory extends Factory
{
    protected $model = StudentModel::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->optional()->phoneNumber(),
        ];
    }
}
```

```php
<?php

namespace Database\Factories;

use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models\AppointmentModel;
use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models\StudentModel;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

class AppointmentModelFactory extends Factory
{
    protected $model = AppointmentModel::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'student_id' => StudentModel::factory(),
            'type' => fake()->randomElement(['CANTO', 'FONO']),
            'date' => fake()->dateTimeBetween('+1 day', '+30 days')->format('Y-m-d'),
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'status' => 'SCHEDULED',
        ];
    }
}
```

- [ ] **Step 7: Run test to verify it passes**

```bash
php artisan test --filter=TenantScopeTest
```
Expected: PASS (3 tests).

- [ ] **Step 8: Commit**

```bash
git add app/Infrastructure/SchedulingAndLessons/Persistence database/factories/AppointmentModelFactory.php database/factories/StudentModelFactory.php tests/Feature/SchedulingAndLessons/TenantScopeTest.php
git commit -m "feat(infra): add fail-closed TenantScope and tenant-aware Eloquent models"
```

---

---

### Task 8: `EloquentAppointmentRepository`

**Files:**
- Create: `app/Infrastructure/SchedulingAndLessons/Persistence/Eloquent/Repositories/EloquentAppointmentRepository.php`
- Test: `tests/Feature/SchedulingAndLessons/EloquentAppointmentRepositoryTest.php`

**Interfaces:**
- Consumes: `AppointmentRepositoryInterface` (Task 5), `AppointmentModel` (Task 7), `Appointment`/`AppointmentPeriod`/enums (Tasks 2–3).
- Produces: `EloquentAppointmentRepository` implementing `AppointmentRepositoryInterface`, consumed by Task 10's service bindings and Task 11's use case.

Note: because `AppointmentModel` carries `TenantScope`, every repository query is filtered twice — once explicitly by the `tenantId` argument, once implicitly by the authenticated user's tenant. In production these always agree (the controller always derives `tenantId` from `auth()->user()->tenant_id`). In these tests, always `Sanctum::actingAs()` a user of the tenant you're querying as, or the global scope silently returns nothing.

- [ ] **Step 1: Write the failing test**

```php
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
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
php artisan test --filter=EloquentAppointmentRepositoryTest
```
Expected: FAIL — class not found.

- [ ] **Step 3: Write `EloquentAppointmentRepository`**

```php
<?php

namespace App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Repositories;

use App\Domain\SchedulingAndLessons\Entities\Appointment;
use App\Domain\SchedulingAndLessons\Enums\AppointmentStatus;
use App\Domain\SchedulingAndLessons\Enums\AppointmentType;
use App\Domain\SchedulingAndLessons\Ports\AppointmentRepositoryInterface;
use App\Domain\SchedulingAndLessons\ValueObjects\AppointmentPeriod;
use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models\AppointmentModel;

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
```

- [ ] **Step 4: Run test to verify it passes**

```bash
php artisan test --filter=EloquentAppointmentRepositoryTest
```
Expected: PASS (5 tests).

- [ ] **Step 5: Commit**

```bash
git add app/Infrastructure/SchedulingAndLessons/Persistence/Eloquent/Repositories/EloquentAppointmentRepository.php tests/Feature/SchedulingAndLessons/EloquentAppointmentRepositoryTest.php
git commit -m "feat(infra): add EloquentAppointmentRepository with locked conflict detection"
```

---

### Task 9: `EloquentStudentRepository`

**Files:**
- Create: `app/Infrastructure/SchedulingAndLessons/Persistence/Eloquent/Repositories/EloquentStudentRepository.php`
- Test: `tests/Feature/SchedulingAndLessons/EloquentStudentRepositoryTest.php`

**Interfaces:**
- Consumes: `StudentRepositoryInterface` (Task 5), `StudentModel` (Task 7), `Student` (Task 4).
- Produces: `EloquentStudentRepository` implementing `StudentRepositoryInterface`, consumed by Task 10's bindings and Task 12's use cases.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\SchedulingAndLessons;

use App\Domain\SchedulingAndLessons\Entities\Student;
use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Repositories\EloquentStudentRepository;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EloquentStudentRepositoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_save_persists_and_returns_domain_student_with_id(): void
    {
        $tenant = Tenant::factory()->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $repository = new EloquentStudentRepository();

        $saved = $repository->save(Student::register($tenant->id, 'Ana Silva', 'ana@example.com', '11999990000'));

        $this->assertNotNull($saved->id);
        $this->assertDatabaseHas('students', ['id' => $saved->id, 'tenant_id' => $tenant->id, 'email' => 'ana@example.com']);
    }

    public function test_find_all_returns_only_the_tenants_students(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $repository = new EloquentStudentRepository();

        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $repository->save(Student::register($tenant->id, 'From A', 'a@example.com'));

        Sanctum::actingAs(User::factory()->for($otherTenant)->create());
        $repository->save(Student::register($otherTenant->id, 'From B', 'b@example.com'));

        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $students = $repository->findAll($tenant->id);

        $this->assertCount(1, $students);
        $this->assertSame('From A', $students[0]->name);
    }

    public function test_update_persists_new_values(): void
    {
        $tenant = Tenant::factory()->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $repository = new EloquentStudentRepository();

        $saved = $repository->save(Student::register($tenant->id, 'Ana Silva', 'ana@example.com'));
        $updated = $repository->update($saved->withUpdatedDetails('Ana S.', 'ana2@example.com', '11988887777'));

        $this->assertSame('Ana S.', $updated->name);
        $this->assertDatabaseHas('students', ['id' => $saved->id, 'name' => 'Ana S.', 'email' => 'ana2@example.com']);
    }

    public function test_delete_removes_the_row(): void
    {
        $tenant = Tenant::factory()->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $repository = new EloquentStudentRepository();

        $saved = $repository->save(Student::register($tenant->id, 'Ana Silva', 'ana@example.com'));
        $repository->delete($tenant->id, $saved->id);

        $this->assertDatabaseMissing('students', ['id' => $saved->id]);
    }

    public function test_find_by_id_returns_null_for_another_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $repository = new EloquentStudentRepository();
        $saved = $repository->save(Student::register($tenant->id, 'Ana Silva', 'ana@example.com'));

        Sanctum::actingAs(User::factory()->for($otherTenant)->create());

        $this->assertNull($repository->findById($otherTenant->id, $saved->id));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
php artisan test --filter=EloquentStudentRepositoryTest
```
Expected: FAIL — class not found.

- [ ] **Step 3: Write `EloquentStudentRepository`**

```php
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
```

- [ ] **Step 4: Run test to verify it passes**

```bash
php artisan test --filter=EloquentStudentRepositoryTest
```
Expected: PASS (5 tests).

- [ ] **Step 5: Commit**

```bash
git add app/Infrastructure/SchedulingAndLessons/Persistence/Eloquent/Repositories/EloquentStudentRepository.php tests/Feature/SchedulingAndLessons/EloquentStudentRepositoryTest.php
git commit -m "feat(infra): add EloquentStudentRepository"
```

---

### Task 10: `LaravelTransactionManager` and `DomainServiceProvider` bindings

**Files:**
- Create: `app/Infrastructure/SchedulingAndLessons/Transaction/LaravelTransactionManager.php`
- Create: `app/Providers/DomainServiceProvider.php`
- Modify: `bootstrap/providers.php`
- Test: `tests/Feature/SchedulingAndLessons/DomainServiceProviderTest.php`

**Interfaces:**
- Consumes: `TransactionManagerInterface`, `AppointmentRepositoryInterface`, `StudentRepositoryInterface` (Task 5); `EloquentAppointmentRepository` (Task 8); `EloquentStudentRepository` (Task 9).
- Produces: container bindings so `app(AppointmentRepositoryInterface::class)`, `app(StudentRepositoryInterface::class)`, `app(TransactionManagerInterface::class)` resolve to the Eloquent/Laravel adapters. Task 13/14 controllers rely on this for constructor injection of use cases.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\SchedulingAndLessons;

use App\Domain\SchedulingAndLessons\Ports\AppointmentRepositoryInterface;
use App\Domain\SchedulingAndLessons\Ports\StudentRepositoryInterface;
use App\Domain\SchedulingAndLessons\Ports\TransactionManagerInterface;
use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Repositories\EloquentAppointmentRepository;
use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Repositories\EloquentStudentRepository;
use App\Infrastructure\SchedulingAndLessons\Transaction\LaravelTransactionManager;
use Tests\TestCase;

class DomainServiceProviderTest extends TestCase
{
    public function test_appointment_repository_interface_resolves_to_eloquent_adapter(): void
    {
        $this->assertInstanceOf(EloquentAppointmentRepository::class, $this->app->make(AppointmentRepositoryInterface::class));
    }

    public function test_student_repository_interface_resolves_to_eloquent_adapter(): void
    {
        $this->assertInstanceOf(EloquentStudentRepository::class, $this->app->make(StudentRepositoryInterface::class));
    }

    public function test_transaction_manager_interface_resolves_to_laravel_adapter(): void
    {
        $this->assertInstanceOf(LaravelTransactionManager::class, $this->app->make(TransactionManagerInterface::class));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
php artisan test --filter=DomainServiceProviderTest
```
Expected: FAIL — bindings not registered (container throws or resolves the interface itself, which is not instantiable).

- [ ] **Step 3: Write `LaravelTransactionManager`**

```php
<?php

namespace App\Infrastructure\SchedulingAndLessons\Transaction;

use App\Domain\SchedulingAndLessons\Ports\TransactionManagerInterface;
use Illuminate\Support\Facades\DB;

final class LaravelTransactionManager implements TransactionManagerInterface
{
    public function run(callable $work): mixed
    {
        return DB::transaction($work);
    }
}
```

- [ ] **Step 4: Write `DomainServiceProvider`**

```php
<?php

namespace App\Providers;

use App\Domain\SchedulingAndLessons\Ports\AppointmentRepositoryInterface;
use App\Domain\SchedulingAndLessons\Ports\StudentRepositoryInterface;
use App\Domain\SchedulingAndLessons\Ports\TransactionManagerInterface;
use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Repositories\EloquentAppointmentRepository;
use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Repositories\EloquentStudentRepository;
use App\Infrastructure\SchedulingAndLessons\Transaction\LaravelTransactionManager;
use Illuminate\Support\ServiceProvider;

class DomainServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AppointmentRepositoryInterface::class, EloquentAppointmentRepository::class);
        $this->app->bind(StudentRepositoryInterface::class, EloquentStudentRepository::class);
        $this->app->bind(TransactionManagerInterface::class, LaravelTransactionManager::class);
    }
}
```

- [ ] **Step 5: Register the provider**

Open `bootstrap/providers.php` and add the new provider to the returned array:

```php
<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\DomainServiceProvider::class,
];
```

- [ ] **Step 6: Run test to verify it passes**

```bash
php artisan test --filter=DomainServiceProviderTest
```
Expected: PASS (3 tests).

- [ ] **Step 7: Commit**

```bash
git add app/Infrastructure/SchedulingAndLessons/Transaction/LaravelTransactionManager.php app/Providers/DomainServiceProvider.php bootstrap/providers.php tests/Feature/SchedulingAndLessons/DomainServiceProviderTest.php
git commit -m "feat(infra): bind domain ports to Eloquent/Laravel adapters"
```

---

### Task 11: `CreateAppointmentUseCase`

**Files:**
- Create: `app/Application/SchedulingAndLessons/DTOs/CreateAppointmentDTO.php`
- Create: `app/Application/SchedulingAndLessons/UseCases/CreateAppointmentUseCase.php`
- Create: `tests/Support/SchedulingAndLessons/InMemoryAppointmentRepository.php`
- Create: `tests/Support/SchedulingAndLessons/InMemoryStudentRepository.php`
- Create: `tests/Support/SchedulingAndLessons/PassthroughTransactionManager.php`
- Test: `tests/Unit/Application/SchedulingAndLessons/CreateAppointmentUseCaseTest.php`

**Interfaces:**
- Consumes: `AppointmentRepositoryInterface`, `StudentRepositoryInterface`, `TransactionManagerInterface`, `InvalidStudentReferenceException`, `AppointmentConflictException` (Task 5); `Appointment`, `AppointmentType`, `AppointmentPeriod` (Tasks 2–3).
- Produces: `CreateAppointmentDTO(int $tenantId, int $studentId, string $type, string $date, string $startTime, string $endTime)`, `CreateAppointmentUseCase::execute(CreateAppointmentDTO): Appointment`. Task 13's `AppointmentController` calls this. The three `tests/Support/SchedulingAndLessons/*` fakes are reused by Task 12's use case tests — do not redeclare them elsewhere.

- [ ] **Step 1: Write the test support fakes**

```php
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
}
```

```php
<?php

namespace Tests\Support\SchedulingAndLessons;

use App\Domain\SchedulingAndLessons\Entities\Student;
use App\Domain\SchedulingAndLessons\Ports\StudentRepositoryInterface;

final class InMemoryStudentRepository implements StudentRepositoryInterface
{
    /** @var Student[] */
    public array $stored = [];

    public function save(Student $student): Student
    {
        $this->stored[] = $student;

        return $student;
    }

    public function findById(int $tenantId, int $id): ?Student
    {
        foreach ($this->stored as $student) {
            if ($student->tenantId === $tenantId && $student->id === $id) {
                return $student;
            }
        }

        return null;
    }

    public function findAll(int $tenantId): array
    {
        return array_values(array_filter($this->stored, fn (Student $s) => $s->tenantId === $tenantId));
    }

    public function update(Student $student): Student
    {
        foreach ($this->stored as $key => $existing) {
            if ($existing->id === $student->id) {
                $this->stored[$key] = $student;
            }
        }

        return $student;
    }

    public function delete(int $tenantId, int $id): void
    {
        $this->stored = array_values(array_filter(
            $this->stored,
            fn (Student $s) => !($s->tenantId === $tenantId && $s->id === $id),
        ));
    }
}
```

```php
<?php

namespace Tests\Support\SchedulingAndLessons;

use App\Domain\SchedulingAndLessons\Ports\TransactionManagerInterface;

final class PassthroughTransactionManager implements TransactionManagerInterface
{
    public function run(callable $work): mixed
    {
        return $work();
    }
}
```

- [ ] **Step 2: Write the failing test**

```php
<?php

namespace Tests\Unit\Application\SchedulingAndLessons;

use App\Application\SchedulingAndLessons\DTOs\CreateAppointmentDTO;
use App\Application\SchedulingAndLessons\UseCases\CreateAppointmentUseCase;
use App\Domain\SchedulingAndLessons\Entities\Appointment;
use App\Domain\SchedulingAndLessons\Entities\Student;
use App\Domain\SchedulingAndLessons\Enums\AppointmentStatus;
use App\Domain\SchedulingAndLessons\Enums\AppointmentType;
use App\Domain\SchedulingAndLessons\Exceptions\AppointmentConflictException;
use App\Domain\SchedulingAndLessons\Exceptions\InvalidStudentReferenceException;
use App\Domain\SchedulingAndLessons\ValueObjects\AppointmentPeriod;
use PHPUnit\Framework\TestCase;
use Tests\Support\SchedulingAndLessons\InMemoryAppointmentRepository;
use Tests\Support\SchedulingAndLessons\InMemoryStudentRepository;
use Tests\Support\SchedulingAndLessons\PassthroughTransactionManager;

class CreateAppointmentUseCaseTest extends TestCase
{
    private function makeUseCase(InMemoryAppointmentRepository $appointments, InMemoryStudentRepository $students): CreateAppointmentUseCase
    {
        return new CreateAppointmentUseCase($appointments, $students, new PassthroughTransactionManager());
    }

    public function test_creates_appointment_when_no_conflict(): void
    {
        $students = new InMemoryStudentRepository();
        $students->stored[] = Student::reconstitute(5, 1, 'Ana', 'ana@example.com', null);
        $appointments = new InMemoryAppointmentRepository();
        $useCase = $this->makeUseCase($appointments, $students);

        $result = $useCase->execute(new CreateAppointmentDTO(1, 5, 'CANTO', '2026-09-01', '10:00', '11:00'));

        $this->assertSame(1, $result->id);
        $this->assertCount(1, $appointments->stored);
    }

    public function test_throws_when_student_does_not_belong_to_tenant(): void
    {
        $this->expectException(InvalidStudentReferenceException::class);

        $useCase = $this->makeUseCase(new InMemoryAppointmentRepository(), new InMemoryStudentRepository());

        $useCase->execute(new CreateAppointmentDTO(1, 999, 'CANTO', '2026-09-01', '10:00', '11:00'));
    }

    public function test_throws_when_time_slot_conflicts(): void
    {
        $students = new InMemoryStudentRepository();
        $students->stored[] = Student::reconstitute(5, 1, 'Ana', 'ana@example.com', null);
        $appointments = new InMemoryAppointmentRepository();
        $appointments->stored[] = Appointment::reconstitute(
            10,
            1,
            5,
            AppointmentType::CANTO,
            new AppointmentPeriod('2026-09-01', '10:00', '11:00'),
            AppointmentStatus::SCHEDULED,
        );
        $useCase = $this->makeUseCase($appointments, $students);

        $this->expectException(AppointmentConflictException::class);

        $useCase->execute(new CreateAppointmentDTO(1, 5, 'CANTO', '2026-09-01', '10:30', '11:30'));
    }

    public function test_does_not_conflict_with_other_tenants_appointments(): void
    {
        $students = new InMemoryStudentRepository();
        $students->stored[] = Student::reconstitute(5, 1, 'Ana', 'ana@example.com', null);
        $appointments = new InMemoryAppointmentRepository();
        $appointments->stored[] = Appointment::reconstitute(
            10,
            2,
            5,
            AppointmentType::CANTO,
            new AppointmentPeriod('2026-09-01', '10:00', '11:00'),
            AppointmentStatus::SCHEDULED,
        );
        $useCase = $this->makeUseCase($appointments, $students);

        $result = $useCase->execute(new CreateAppointmentDTO(1, 5, 'CANTO', '2026-09-01', '10:00', '11:00'));

        $this->assertNotNull($result->id);
    }
}
```

- [ ] **Step 3: Run test to verify it fails**

```bash
php artisan test --filter=CreateAppointmentUseCaseTest
```
Expected: FAIL — `CreateAppointmentDTO`/`CreateAppointmentUseCase` not found.

- [ ] **Step 4: Write `CreateAppointmentDTO`**

```php
<?php

namespace App\Application\SchedulingAndLessons\DTOs;

final class CreateAppointmentDTO
{
    public function __construct(
        public readonly int $tenantId,
        public readonly int $studentId,
        public readonly string $type,
        public readonly string $date,
        public readonly string $startTime,
        public readonly string $endTime,
    ) {
    }
}
```

- [ ] **Step 5: Write `CreateAppointmentUseCase`**

```php
<?php

namespace App\Application\SchedulingAndLessons\UseCases;

use App\Application\SchedulingAndLessons\DTOs\CreateAppointmentDTO;
use App\Domain\SchedulingAndLessons\Entities\Appointment;
use App\Domain\SchedulingAndLessons\Enums\AppointmentType;
use App\Domain\SchedulingAndLessons\Exceptions\AppointmentConflictException;
use App\Domain\SchedulingAndLessons\Exceptions\InvalidStudentReferenceException;
use App\Domain\SchedulingAndLessons\Ports\AppointmentRepositoryInterface;
use App\Domain\SchedulingAndLessons\Ports\StudentRepositoryInterface;
use App\Domain\SchedulingAndLessons\Ports\TransactionManagerInterface;
use App\Domain\SchedulingAndLessons\ValueObjects\AppointmentPeriod;

final class CreateAppointmentUseCase
{
    public function __construct(
        private readonly AppointmentRepositoryInterface $appointments,
        private readonly StudentRepositoryInterface $students,
        private readonly TransactionManagerInterface $transactions,
    ) {
    }

    public function execute(CreateAppointmentDTO $dto): Appointment
    {
        return $this->transactions->run(function () use ($dto) {
            $student = $this->students->findById($dto->tenantId, $dto->studentId);

            if ($student === null) {
                throw new InvalidStudentReferenceException("Student {$dto->studentId} does not belong to this tenant.");
            }

            $type = AppointmentType::from($dto->type);
            $period = new AppointmentPeriod($dto->date, $dto->startTime, $dto->endTime);

            $conflicts = $this->appointments->findConflicting($dto->tenantId, $period);

            if (count($conflicts) > 0) {
                throw new AppointmentConflictException('This time slot conflicts with an existing appointment.');
            }

            $appointment = Appointment::schedule($dto->tenantId, $dto->studentId, $type, $period);

            return $this->appointments->save($appointment);
        });
    }
}
```

- [ ] **Step 6: Run test to verify it passes**

```bash
php artisan test --filter=CreateAppointmentUseCaseTest
```
Expected: PASS (4 tests).

- [ ] **Step 7: Commit**

```bash
git add app/Application/SchedulingAndLessons/DTOs/CreateAppointmentDTO.php app/Application/SchedulingAndLessons/UseCases/CreateAppointmentUseCase.php tests/Support/SchedulingAndLessons tests/Unit/Application/SchedulingAndLessons/CreateAppointmentUseCaseTest.php
git commit -m "feat(application): add CreateAppointmentUseCase"
```

---

### Task 12: Student CRUD use cases

**Files:**
- Create: `app/Application/SchedulingAndLessons/DTOs/CreateStudentDTO.php`
- Create: `app/Application/SchedulingAndLessons/DTOs/UpdateStudentDTO.php`
- Create: `app/Application/SchedulingAndLessons/UseCases/CreateStudentUseCase.php`
- Create: `app/Application/SchedulingAndLessons/UseCases/UpdateStudentUseCase.php`
- Create: `app/Application/SchedulingAndLessons/UseCases/ListStudentsUseCase.php`
- Create: `app/Application/SchedulingAndLessons/UseCases/GetStudentUseCase.php`
- Create: `app/Application/SchedulingAndLessons/UseCases/DeleteStudentUseCase.php`
- Test: `tests/Unit/Application/SchedulingAndLessons/StudentUseCasesTest.php`

**Interfaces:**
- Consumes: `StudentRepositoryInterface`, `StudentNotFoundException` (Task 5); `Student` (Task 4); `Tests\Support\SchedulingAndLessons\InMemoryStudentRepository` (Task 11 — reused, not redeclared).
- Produces: `CreateStudentDTO(int $tenantId, string $name, string $email, ?string $phone)`, `UpdateStudentDTO(int $tenantId, int $studentId, string $name, string $email, ?string $phone)`, and five use cases each with `execute(...)`. Task 14's `StudentController` calls these directly.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Application\SchedulingAndLessons;

use App\Application\SchedulingAndLessons\DTOs\CreateStudentDTO;
use App\Application\SchedulingAndLessons\DTOs\UpdateStudentDTO;
use App\Application\SchedulingAndLessons\UseCases\CreateStudentUseCase;
use App\Application\SchedulingAndLessons\UseCases\DeleteStudentUseCase;
use App\Application\SchedulingAndLessons\UseCases\GetStudentUseCase;
use App\Application\SchedulingAndLessons\UseCases\ListStudentsUseCase;
use App\Application\SchedulingAndLessons\UseCases\UpdateStudentUseCase;
use App\Domain\SchedulingAndLessons\Exceptions\StudentNotFoundException;
use PHPUnit\Framework\TestCase;
use Tests\Support\SchedulingAndLessons\InMemoryStudentRepository;

class StudentUseCasesTest extends TestCase
{
    public function test_create_student_use_case_registers_and_saves(): void
    {
        $repository = new InMemoryStudentRepository();
        $useCase = new CreateStudentUseCase($repository);

        $student = $useCase->execute(new CreateStudentDTO(1, 'Ana Silva', 'ana@example.com', null));

        $this->assertSame('Ana Silva', $student->name);
        $this->assertCount(1, $repository->stored);
    }

    public function test_list_students_use_case_filters_by_tenant(): void
    {
        $repository = new InMemoryStudentRepository();
        $create = new CreateStudentUseCase($repository);
        $create->execute(new CreateStudentDTO(1, 'From Tenant 1', 'a@example.com', null));
        $create->execute(new CreateStudentDTO(2, 'From Tenant 2', 'b@example.com', null));

        $students = (new ListStudentsUseCase($repository))->execute(1);

        $this->assertCount(1, $students);
        $this->assertSame('From Tenant 1', $students[0]->name);
    }

    public function test_get_student_use_case_throws_when_not_found(): void
    {
        $this->expectException(StudentNotFoundException::class);

        (new GetStudentUseCase(new InMemoryStudentRepository()))->execute(1, 999);
    }

    public function test_update_student_use_case_updates_existing_student(): void
    {
        $repository = new InMemoryStudentRepository();
        $created = (new CreateStudentUseCase($repository))->execute(new CreateStudentDTO(1, 'Ana Silva', 'ana@example.com', null));
        $repository->stored[0] = \App\Domain\SchedulingAndLessons\Entities\Student::reconstitute(5, 1, 'Ana Silva', 'ana@example.com', null);

        $updated = (new UpdateStudentUseCase($repository))->execute(new UpdateStudentDTO(1, 5, 'Ana S.', 'ana2@example.com', null));

        $this->assertSame('Ana S.', $updated->name);
    }

    public function test_update_student_use_case_throws_when_not_found(): void
    {
        $this->expectException(StudentNotFoundException::class);

        (new UpdateStudentUseCase(new InMemoryStudentRepository()))->execute(new UpdateStudentDTO(1, 999, 'X', 'x@example.com', null));
    }

    public function test_delete_student_use_case_removes_existing_student(): void
    {
        $repository = new InMemoryStudentRepository();
        $repository->stored[] = \App\Domain\SchedulingAndLessons\Entities\Student::reconstitute(5, 1, 'Ana Silva', 'ana@example.com', null);

        (new DeleteStudentUseCase($repository))->execute(1, 5);

        $this->assertCount(0, $repository->stored);
    }

    public function test_delete_student_use_case_throws_when_not_found(): void
    {
        $this->expectException(StudentNotFoundException::class);

        (new DeleteStudentUseCase(new InMemoryStudentRepository()))->execute(1, 999);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
php artisan test --filter=StudentUseCasesTest
```
Expected: FAIL — classes not found.

- [ ] **Step 3: Write the DTOs**

```php
<?php

namespace App\Application\SchedulingAndLessons\DTOs;

final class CreateStudentDTO
{
    public function __construct(
        public readonly int $tenantId,
        public readonly string $name,
        public readonly string $email,
        public readonly ?string $phone,
    ) {
    }
}
```

```php
<?php

namespace App\Application\SchedulingAndLessons\DTOs;

final class UpdateStudentDTO
{
    public function __construct(
        public readonly int $tenantId,
        public readonly int $studentId,
        public readonly string $name,
        public readonly string $email,
        public readonly ?string $phone,
    ) {
    }
}
```

- [ ] **Step 4: Write the use cases**

```php
<?php

namespace App\Application\SchedulingAndLessons\UseCases;

use App\Application\SchedulingAndLessons\DTOs\CreateStudentDTO;
use App\Domain\SchedulingAndLessons\Entities\Student;
use App\Domain\SchedulingAndLessons\Ports\StudentRepositoryInterface;

final class CreateStudentUseCase
{
    public function __construct(private readonly StudentRepositoryInterface $students)
    {
    }

    public function execute(CreateStudentDTO $dto): Student
    {
        return $this->students->save(Student::register($dto->tenantId, $dto->name, $dto->email, $dto->phone));
    }
}
```

```php
<?php

namespace App\Application\SchedulingAndLessons\UseCases;

use App\Application\SchedulingAndLessons\DTOs\UpdateStudentDTO;
use App\Domain\SchedulingAndLessons\Entities\Student;
use App\Domain\SchedulingAndLessons\Exceptions\StudentNotFoundException;
use App\Domain\SchedulingAndLessons\Ports\StudentRepositoryInterface;

final class UpdateStudentUseCase
{
    public function __construct(private readonly StudentRepositoryInterface $students)
    {
    }

    public function execute(UpdateStudentDTO $dto): Student
    {
        $existing = $this->students->findById($dto->tenantId, $dto->studentId);

        if ($existing === null) {
            throw new StudentNotFoundException("Student {$dto->studentId} not found.");
        }

        return $this->students->update($existing->withUpdatedDetails($dto->name, $dto->email, $dto->phone));
    }
}
```

```php
<?php

namespace App\Application\SchedulingAndLessons\UseCases;

use App\Domain\SchedulingAndLessons\Ports\StudentRepositoryInterface;

final class ListStudentsUseCase
{
    public function __construct(private readonly StudentRepositoryInterface $students)
    {
    }

    /** @return \App\Domain\SchedulingAndLessons\Entities\Student[] */
    public function execute(int $tenantId): array
    {
        return $this->students->findAll($tenantId);
    }
}
```

```php
<?php

namespace App\Application\SchedulingAndLessons\UseCases;

use App\Domain\SchedulingAndLessons\Entities\Student;
use App\Domain\SchedulingAndLessons\Exceptions\StudentNotFoundException;
use App\Domain\SchedulingAndLessons\Ports\StudentRepositoryInterface;

final class GetStudentUseCase
{
    public function __construct(private readonly StudentRepositoryInterface $students)
    {
    }

    public function execute(int $tenantId, int $studentId): Student
    {
        $student = $this->students->findById($tenantId, $studentId);

        if ($student === null) {
            throw new StudentNotFoundException("Student {$studentId} not found.");
        }

        return $student;
    }
}
```

```php
<?php

namespace App\Application\SchedulingAndLessons\UseCases;

use App\Domain\SchedulingAndLessons\Exceptions\StudentNotFoundException;
use App\Domain\SchedulingAndLessons\Ports\StudentRepositoryInterface;

final class DeleteStudentUseCase
{
    public function __construct(private readonly StudentRepositoryInterface $students)
    {
    }

    public function execute(int $tenantId, int $studentId): void
    {
        if ($this->students->findById($tenantId, $studentId) === null) {
            throw new StudentNotFoundException("Student {$studentId} not found.");
        }

        $this->students->delete($tenantId, $studentId);
    }
}
```

- [ ] **Step 5: Run test to verify it passes**

```bash
php artisan test --filter=StudentUseCasesTest
```
Expected: PASS (7 tests).

- [ ] **Step 6: Commit**

```bash
git add app/Application/SchedulingAndLessons/DTOs/CreateStudentDTO.php app/Application/SchedulingAndLessons/DTOs/UpdateStudentDTO.php app/Application/SchedulingAndLessons/UseCases/CreateStudentUseCase.php app/Application/SchedulingAndLessons/UseCases/UpdateStudentUseCase.php app/Application/SchedulingAndLessons/UseCases/ListStudentsUseCase.php app/Application/SchedulingAndLessons/UseCases/GetStudentUseCase.php app/Application/SchedulingAndLessons/UseCases/DeleteStudentUseCase.php tests/Unit/Application/SchedulingAndLessons/StudentUseCasesTest.php
git commit -m "feat(application): add Student CRUD use cases"
```

---

### Task 13: `AppointmentController`, routes, and exception-to-JSON mapping

**Files:**
- Create: `app/Infrastructure/SchedulingAndLessons/Http/Requests/StoreAppointmentRequest.php`
- Create: `app/Infrastructure/SchedulingAndLessons/Http/Controllers/AppointmentController.php`
- Modify: `bootstrap/app.php`
- Modify: `routes/api.php`
- Test: `tests/Feature/SchedulingAndLessons/AppointmentControllerTest.php`

**Interfaces:**
- Consumes: `CreateAppointmentUseCase`, `CreateAppointmentDTO` (Task 11); domain exceptions (Task 5).
- Produces: `POST /api/appointments` — the endpoint the frontend's `useCreateAppointment` hook (Task 18) calls.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\SchedulingAndLessons;

use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models\StudentModel;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AppointmentControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_appointment_successfully(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create();
        $student = StudentModel::factory()->for($tenant, 'tenant')->create();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/appointments', [
            'student_id' => $student->id,
            'type' => 'CANTO',
            'date' => '2026-09-01',
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.type', 'CANTO');
        $this->assertDatabaseHas('appointments', ['tenant_id' => $tenant->id, 'student_id' => $student->id]);
    }

    public function test_rejects_conflicting_time_slot(): void
    {
        $tenant = Tenant::factory()->create();
        $student = StudentModel::factory()->for($tenant, 'tenant')->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());

        $this->postJson('/api/appointments', [
            'student_id' => $student->id,
            'type' => 'CANTO',
            'date' => '2026-09-01',
            'start_time' => '10:00',
            'end_time' => '11:00',
        ])->assertStatus(201);

        $response = $this->postJson('/api/appointments', [
            'student_id' => $student->id,
            'type' => 'FONO',
            'date' => '2026-09-01',
            'start_time' => '10:30',
            'end_time' => '11:30',
        ]);

        $response->assertStatus(409);
    }

    public function test_rejects_invalid_type(): void
    {
        $tenant = Tenant::factory()->create();
        $student = StudentModel::factory()->for($tenant, 'tenant')->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());

        $response = $this->postJson('/api/appointments', [
            'student_id' => $student->id,
            'type' => '<script>alert(1)</script>',
            'date' => '2026-09-01',
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['type']);
    }

    public function test_rejects_missing_required_fields(): void
    {
        Sanctum::actingAs(User::factory()->for(Tenant::factory()->create())->create());

        $response = $this->postJson('/api/appointments', []);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['student_id', 'type', 'date', 'start_time', 'end_time']);
    }

    public function test_rejects_end_time_before_start_time(): void
    {
        $tenant = Tenant::factory()->create();
        $student = StudentModel::factory()->for($tenant, 'tenant')->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());

        $response = $this->postJson('/api/appointments', [
            'student_id' => $student->id,
            'type' => 'CANTO',
            'date' => '2026-09-01',
            'start_time' => '11:00',
            'end_time' => '10:00',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['end_time']);
    }

    public function test_rejects_unauthenticated_request(): void
    {
        $response = $this->postJson('/api/appointments', [
            'student_id' => 1,
            'type' => 'CANTO',
            'date' => '2026-09-01',
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $response->assertStatus(401);
    }

    public function test_rejects_student_id_from_another_tenant(): void
    {
        $otherTenant = Tenant::factory()->create();
        $otherStudent = StudentModel::factory()->for($otherTenant, 'tenant')->create();
        Sanctum::actingAs(User::factory()->for(Tenant::factory()->create())->create());

        $response = $this->postJson('/api/appointments', [
            'student_id' => $otherStudent->id,
            'type' => 'CANTO',
            'date' => '2026-09-01',
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $response->assertStatus(422);
        $this->assertDatabaseMissing('appointments', ['student_id' => $otherStudent->id]);
    }

    public function test_rejects_sql_injection_payload_in_date_field(): void
    {
        $tenant = Tenant::factory()->create();
        $student = StudentModel::factory()->for($tenant, 'tenant')->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());

        $response = $this->postJson('/api/appointments', [
            'student_id' => $student->id,
            'type' => 'CANTO',
            'date' => "2026-09-01' OR 1=1 --",
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $response->assertStatus(422);
        $this->assertDatabaseCount('appointments', 0);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
php artisan test --filter=AppointmentControllerTest
```
Expected: FAIL — route `/api/appointments` doesn't exist (404s across the board).

- [ ] **Step 3: Write `StoreAppointmentRequest`**

```php
<?php

namespace App\Infrastructure\SchedulingAndLessons\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'student_id' => ['required', 'integer', 'min:1'],
            'type' => ['required', 'string', Rule::in(['CANTO', 'FONO'])],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        ];
    }
}
```

- [ ] **Step 4: Write `AppointmentController`**

```php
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
```

- [ ] **Step 5: Map domain exceptions to JSON in `bootstrap/app.php`**

Open `bootstrap/app.php` and add render callbacks inside `->withExceptions(function (Exceptions $exceptions) { ... })`:

```php
->withExceptions(function (Exceptions $exceptions) {
    $exceptions->render(function (\App\Domain\SchedulingAndLessons\Exceptions\AppointmentConflictException $e, $request) {
        return response()->json(['message' => $e->getMessage()], 409);
    });

    $exceptions->render(function (\App\Domain\SchedulingAndLessons\Exceptions\InvalidStudentReferenceException $e, $request) {
        return response()->json(['message' => 'The selected student is invalid.'], 422);
    });

    $exceptions->render(function (\App\Domain\SchedulingAndLessons\Exceptions\StudentNotFoundException $e, $request) {
        return response()->json(['message' => 'Student not found.'], 404);
    });

    $exceptions->render(function (\App\Domain\SchedulingAndLessons\Exceptions\AppointmentNotFoundException $e, $request) {
        return response()->json(['message' => 'Appointment not found.'], 404);
    });

    $exceptions->render(function (\App\Domain\SchedulingAndLessons\Exceptions\InvalidPeriodException|\App\Domain\SchedulingAndLessons\Exceptions\InvalidStudentDataException $e, $request) {
        return response()->json(['message' => $e->getMessage()], 422);
    });
})
```

- [ ] **Step 6: Register the route**

Open `routes/api.php` and add:

```php
use App\Infrastructure\SchedulingAndLessons\Http\Controllers\AppointmentController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::post('/appointments', [AppointmentController::class, 'store']);
});
```

- [ ] **Step 7: Run test to verify it passes**

```bash
php artisan test --filter=AppointmentControllerTest
```
Expected: PASS (8 tests).

- [ ] **Step 8: Manual verification — concurrent requests to the same slot**

This is a real end-to-end race-condition check against a live server; it is not part of the automated PHPUnit suite because true concurrency isn't observable within a single synchronous test process.

```bash
cd "d:/Empresa - Revenode/voiceHUB-api"
php artisan serve --port=8001 &
SERVER_PID=$!
sleep 2

php artisan tinker --execute="
\$tenant = App\Models\Tenant::factory()->create();
\$user = App\Models\User::factory()->for(\$tenant)->create();
\$student = App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models\StudentModel::factory()->for(\$tenant, 'tenant')->create();
echo 'TOKEN=' . \$user->createToken('race-test')->plainTextToken . PHP_EOL;
echo 'STUDENT_ID=' . \$student->id . PHP_EOL;
"
```

Copy the printed `TOKEN` and `STUDENT_ID` into the next commands, then fire two identical requests in parallel:

```bash
TOKEN="paste-token-here"
STUDENT_ID=paste-id-here

curl -s -o /tmp/r1.json -w "r1=%{http_code}\n" -X POST "http://127.0.0.1:8001/api/appointments" \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" -H "Content-Type: application/json" \
  -d "{\"student_id\":$STUDENT_ID,\"type\":\"CANTO\",\"date\":\"2026-09-01\",\"start_time\":\"10:00\",\"end_time\":\"11:00\"}" &

curl -s -o /tmp/r2.json -w "r2=%{http_code}\n" -X POST "http://127.0.0.1:8001/api/appointments" \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" -H "Content-Type: application/json" \
  -d "{\"student_id\":$STUDENT_ID,\"type\":\"CANTO\",\"date\":\"2026-09-01\",\"start_time\":\"10:00\",\"end_time\":\"11:00\"}" &

wait
kill $SERVER_PID
```

Expected: one response is `201`, the other is `409`. Never both `201`.

- [ ] **Step 9: Commit**

```bash
git add app/Infrastructure/SchedulingAndLessons/Http/Requests/StoreAppointmentRequest.php app/Infrastructure/SchedulingAndLessons/Http/Controllers/AppointmentController.php bootstrap/app.php routes/api.php tests/Feature/SchedulingAndLessons/AppointmentControllerTest.php
git commit -m "feat(infra): add AppointmentController, route, and domain exception mapping"
```

---

### Task 14: `StudentController`, requests, and routes

**Files:**
- Create: `app/Infrastructure/SchedulingAndLessons/Http/Requests/StoreStudentRequest.php`
- Create: `app/Infrastructure/SchedulingAndLessons/Http/Requests/UpdateStudentRequest.php`
- Create: `app/Infrastructure/SchedulingAndLessons/Http/Controllers/StudentController.php`
- Modify: `routes/api.php`
- Test: `tests/Feature/SchedulingAndLessons/StudentControllerTest.php`

**Interfaces:**
- Consumes: `CreateStudentUseCase`, `UpdateStudentUseCase`, `ListStudentsUseCase`, `GetStudentUseCase`, `DeleteStudentUseCase` (Task 12); `StudentNotFoundException` → 404 mapping (Task 13).
- Produces: `GET/POST /api/students`, `GET/PUT/DELETE /api/students/{student}` — `GET /api/students` is what the frontend's `useStudents` hook (Task 17) calls to populate the appointment form's student picker.

The API returns free-text fields (`name`, `email`) exactly as stored — it does not strip or escape HTML. That is correct: escaping belongs at the point where a value is rendered into HTML, not at the point where it's stored (stripping tags would silently corrupt legitimate names). The frontend (Task 19) must only render these values through normal JSX text interpolation, never `dangerouslySetInnerHTML`.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\SchedulingAndLessons;

use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models\StudentModel;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_a_student(): void
    {
        $tenant = Tenant::factory()->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());

        $response = $this->postJson('/api/students', [
            'name' => 'Ana Silva',
            'email' => 'ana@example.com',
            'phone' => '11999990000',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.name', 'Ana Silva');
        $this->assertDatabaseHas('students', ['tenant_id' => $tenant->id, 'email' => 'ana@example.com']);
    }

    public function test_rejects_missing_required_fields(): void
    {
        Sanctum::actingAs(User::factory()->for(Tenant::factory()->create())->create());

        $response = $this->postJson('/api/students', []);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name', 'email']);
    }

    public function test_rejects_oversized_name(): void
    {
        Sanctum::actingAs(User::factory()->for(Tenant::factory()->create())->create());

        $response = $this->postJson('/api/students', [
            'name' => str_repeat('a', 10001),
            'email' => 'ana@example.com',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name']);
    }

    public function test_stores_and_returns_free_text_fields_verbatim(): void
    {
        Sanctum::actingAs(User::factory()->for(Tenant::factory()->create())->create());

        $response = $this->postJson('/api/students', [
            'name' => '<script>alert(1)</script>',
            'email' => 'ana@example.com',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.name', '<script>alert(1)</script>');
    }

    public function test_lists_only_students_of_the_authenticated_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        StudentModel::factory()->for($tenant, 'tenant')->create(['name' => 'From A']);
        StudentModel::factory()->for($otherTenant, 'tenant')->create(['name' => 'From B']);

        Sanctum::actingAs(User::factory()->for($tenant)->create());

        $response = $this->getJson('/api/students');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.name', 'From A');
    }

    public function test_returns_404_for_student_of_another_tenant(): void
    {
        $otherTenant = Tenant::factory()->create();
        $otherStudent = StudentModel::factory()->for($otherTenant, 'tenant')->create();
        Sanctum::actingAs(User::factory()->for(Tenant::factory()->create())->create());

        $response = $this->getJson("/api/students/{$otherStudent->id}");

        $response->assertStatus(404);
    }

    public function test_prevents_updating_a_student_of_another_tenant(): void
    {
        $otherTenant = Tenant::factory()->create();
        $otherStudent = StudentModel::factory()->for($otherTenant, 'tenant')->create(['name' => 'Original']);
        Sanctum::actingAs(User::factory()->for(Tenant::factory()->create())->create());

        $response = $this->putJson("/api/students/{$otherStudent->id}", [
            'name' => 'Hacked',
            'email' => 'hacked@example.com',
        ]);

        $response->assertStatus(404);
        $this->assertDatabaseHas('students', ['id' => $otherStudent->id, 'name' => 'Original']);
    }

    public function test_prevents_deleting_a_student_of_another_tenant(): void
    {
        $otherTenant = Tenant::factory()->create();
        $otherStudent = StudentModel::factory()->for($otherTenant, 'tenant')->create();
        Sanctum::actingAs(User::factory()->for(Tenant::factory()->create())->create());

        $response = $this->deleteJson("/api/students/{$otherStudent->id}");

        $response->assertStatus(404);
        $this->assertDatabaseHas('students', ['id' => $otherStudent->id]);
    }

    public function test_rejects_unauthenticated_requests(): void
    {
        $this->getJson('/api/students')->assertStatus(401);
        $this->postJson('/api/students', ['name' => 'Ana', 'email' => 'a@example.com'])->assertStatus(401);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
php artisan test --filter=StudentControllerTest
```
Expected: FAIL — routes don't exist.

- [ ] **Step 3: Write `StoreStudentRequest` and `UpdateStudentRequest`**

```php
<?php

namespace App\Infrastructure\SchedulingAndLessons\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
        ];
    }
}
```

```php
<?php

namespace App\Infrastructure\SchedulingAndLessons\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
        ];
    }
}
```

- [ ] **Step 4: Write `StudentController`**

```php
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
```

- [ ] **Step 5: Register the routes**

Open `routes/api.php` and modify the existing group from Task 13:

```php
use App\Infrastructure\SchedulingAndLessons\Http\Controllers\AppointmentController;
use App\Infrastructure\SchedulingAndLessons\Http\Controllers\StudentController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::post('/appointments', [AppointmentController::class, 'store']);
    Route::apiResource('students', StudentController::class)->except(['create', 'edit']);
});
```

- [ ] **Step 6: Run test to verify it passes**

```bash
php artisan test --filter=StudentControllerTest
```
Expected: PASS (8 tests).

- [ ] **Step 7: Run the full backend suite**

```bash
php artisan test
```
Expected: all tests pass (this is every test written in Tasks 2–14).

- [ ] **Step 8: Commit**

```bash
git add app/Infrastructure/SchedulingAndLessons/Http/Requests/StoreStudentRequest.php app/Infrastructure/SchedulingAndLessons/Http/Requests/UpdateStudentRequest.php app/Infrastructure/SchedulingAndLessons/Http/Controllers/StudentController.php routes/api.php tests/Feature/SchedulingAndLessons/StudentControllerTest.php
git commit -m "feat(infra): add StudentController CRUD with tenant-isolated routes"
```

---

### Task 15: Scaffold the React frontend

**Files:**
- Create: entire `voiceHUB-web` Vite + React 19 + TypeScript skeleton
- Create: `voiceHUB-web/.env`
- Modify: `voiceHUB-web/tailwind.config.js`, `voiceHUB-web/src/index.css`

**Interfaces:**
- Produces: a working Vite dev server, Tailwind wired into `src/index.css`, `VITE_API_URL` env var. Task 16's `apiClient.ts` reads `VITE_API_URL`.

- [ ] **Step 1: Scaffold Vite with the React + TypeScript template**

```bash
cd "d:/Empresa - Revenode"
npm create vite@latest voiceHUB-web -- --template react-ts
cd voiceHUB-web
npm install
```

- [ ] **Step 2: Ensure React 19**

```bash
npm install react@^19 react-dom@^19
npm install -D @types/react@^19 @types/react-dom@^19
```

- [ ] **Step 3: Install Tailwind CSS and Axios**

```bash
npm install -D tailwindcss @tailwindcss/vite
npm install axios
```

- [ ] **Step 4: Wire Tailwind into Vite**

Edit `voiceHUB-web/vite.config.ts`:

```typescript
import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

export default defineConfig({
  plugins: [react(), tailwindcss()],
})
```

Replace the contents of `voiceHUB-web/src/index.css` with:

```css
@import "tailwindcss";
```

- [ ] **Step 5: Configure the API URL**

Create `voiceHUB-web/.env`:

```
VITE_API_URL=http://127.0.0.1:8000/api
```

- [ ] **Step 6: Verify the dev server boots**

```bash
npm run dev -- --port=5173 &
sleep 3
curl -s -o /dev/null -w "%{http_code}\n" http://127.0.0.1:5173
kill %1
```
Expected: `200`.

- [ ] **Step 7: Commit**

```bash
cd "d:/Empresa - Revenode/voiceHUB-web"
git init -q
git add -A
git commit -m "chore: scaffold Vite + React 19 + TypeScript + Tailwind"
```

---

### Task 16: Domain types and Axios client

**Files:**
- Create: `voiceHUB-web/src/types/scheduling.ts`
- Create: `voiceHUB-web/src/lib/apiClient.ts`

**Interfaces:**
- Produces: `Student`, `Appointment`, `AppointmentType`, `CreateAppointmentPayload`, `ApiValidationError` types; `apiClient` (configured Axios instance). Task 17's `useStudents` and Task 18's `useCreateAppointment` both import from here.

- [ ] **Step 1: Write `src/types/scheduling.ts`**

```typescript
export type AppointmentType = 'CANTO' | 'FONO';

export interface Student {
  id: number;
  name: string;
  email: string;
  phone: string | null;
}

export interface Appointment {
  id: number;
  student_id: number;
  type: AppointmentType;
  date: string;
  start_time: string;
  end_time: string;
  status: 'SCHEDULED' | 'COMPLETED' | 'CANCELED';
}

export interface CreateAppointmentPayload {
  student_id: number;
  type: AppointmentType;
  date: string;
  start_time: string;
  end_time: string;
}

export interface ApiValidationError {
  message: string;
  errors: Record<string, string[]>;
}
```

- [ ] **Step 2: Write `src/lib/apiClient.ts`**

```typescript
import axios from 'axios';

export const apiClient = axios.create({
  baseURL: import.meta.env.VITE_API_URL,
  headers: {
    Accept: 'application/json',
  },
});

export function setAuthToken(token: string | null): void {
  if (token) {
    apiClient.defaults.headers.common.Authorization = `Bearer ${token}`;
  } else {
    delete apiClient.defaults.headers.common.Authorization;
  }
}
```

- [ ] **Step 3: Type-check**

```bash
cd "d:/Empresa - Revenode/voiceHUB-web"
npx tsc --noEmit
```
Expected: no errors.

- [ ] **Step 4: Commit**

```bash
git add src/types/scheduling.ts src/lib/apiClient.ts
git commit -m "feat: add scheduling types and Axios API client"
```

---

### Task 17: `useStudents` hook

**Files:**
- Create: `voiceHUB-web/src/hooks/useStudents.ts`

**Interfaces:**
- Consumes: `apiClient` (Task 16), `Student` type (Task 16).
- Produces: `useStudents(): { students: Student[], status: 'idle' | 'loading' | 'success' | 'error', error: string | null }`. Task 19's `AppointmentForm` uses this to populate the student `<select>`.

- [ ] **Step 1: Write the hook**

```typescript
import { useEffect, useState } from 'react';
import { apiClient } from '../lib/apiClient';
import type { Student } from '../types/scheduling';

type Status = 'idle' | 'loading' | 'success' | 'error';

interface UseStudentsResult {
  students: Student[];
  status: Status;
  error: string | null;
}

export function useStudents(): UseStudentsResult {
  const [students, setStudents] = useState<Student[]>([]);
  const [status, setStatus] = useState<Status>('idle');
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let cancelled = false;

    async function load() {
      setStatus('loading');
      setError(null);

      try {
        const response = await apiClient.get<{ data: Student[] }>('/students');
        if (!cancelled) {
          setStudents(response.data.data);
          setStatus('success');
        }
      } catch {
        if (!cancelled) {
          setError('Não foi possível carregar a lista de alunos.');
          setStatus('error');
        }
      }
    }

    void load();

    return () => {
      cancelled = true;
    };
  }, []);

  return { students, status, error };
}
```

- [ ] **Step 2: Type-check**

```bash
cd "d:/Empresa - Revenode/voiceHUB-web"
npx tsc --noEmit
```
Expected: no errors.

- [ ] **Step 3: Commit**

```bash
git add src/hooks/useStudents.ts
git commit -m "feat: add useStudents hook"
```

---

### Task 18: `useCreateAppointment` hook

**Files:**
- Create: `voiceHUB-web/src/hooks/useCreateAppointment.ts`

**Interfaces:**
- Consumes: `apiClient` (Task 16), `CreateAppointmentPayload`, `Appointment`, `ApiValidationError` types (Task 16).
- Produces: `useCreateAppointment(): { createAppointment: (payload: CreateAppointmentPayload) => Promise<Appointment | null>, status: 'idle' | 'loading' | 'success' | 'error', fieldErrors: Record<string, string[]>, conflictError: string | null, generalError: string | null }`. Task 19's `AppointmentForm` calls `createAppointment` on submit.

- [ ] **Step 1: Write the hook**

```typescript
import { useState } from 'react';
import axios from 'axios';
import { apiClient } from '../lib/apiClient';
import type { Appointment, ApiValidationError, CreateAppointmentPayload } from '../types/scheduling';

type Status = 'idle' | 'loading' | 'success' | 'error';

interface UseCreateAppointmentResult {
  createAppointment: (payload: CreateAppointmentPayload) => Promise<Appointment | null>;
  status: Status;
  fieldErrors: Record<string, string[]>;
  conflictError: string | null;
  generalError: string | null;
}

export function useCreateAppointment(): UseCreateAppointmentResult {
  const [status, setStatus] = useState<Status>('idle');
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});
  const [conflictError, setConflictError] = useState<string | null>(null);
  const [generalError, setGeneralError] = useState<string | null>(null);

  async function createAppointment(payload: CreateAppointmentPayload): Promise<Appointment | null> {
    setStatus('loading');
    setFieldErrors({});
    setConflictError(null);
    setGeneralError(null);

    try {
      const response = await apiClient.post<{ data: Appointment }>('/appointments', payload);
      setStatus('success');
      return response.data.data;
    } catch (err) {
      setStatus('error');

      if (axios.isAxiosError<ApiValidationError>(err)) {
        if (err.response?.status === 422) {
          setFieldErrors(err.response.data.errors ?? {});
        } else if (err.response?.status === 409) {
          setConflictError(err.response.data.message ?? 'Este horário já está ocupado.');
        } else {
          setGeneralError('Não foi possível criar o agendamento. Tente novamente.');
        }
      } else {
        setGeneralError('Não foi possível criar o agendamento. Tente novamente.');
      }

      return null;
    }
  }

  return { createAppointment, status, fieldErrors, conflictError, generalError };
}
```

- [ ] **Step 2: Type-check**

```bash
cd "d:/Empresa - Revenode/voiceHUB-web"
npx tsc --noEmit
```
Expected: no errors.

- [ ] **Step 3: Commit**

```bash
git add src/hooks/useCreateAppointment.ts
git commit -m "feat: add useCreateAppointment hook"
```

---

### Task 19: `AppointmentForm` component and manual browser verification

**Files:**
- Create: `voiceHUB-web/src/components/AppointmentForm.tsx`
- Modify: `voiceHUB-web/src/App.tsx`

**Interfaces:**
- Consumes: `useStudents` (Task 17), `useCreateAppointment` (Task 18), `AppointmentType`, `CreateAppointmentPayload` types (Task 16).
- Produces: `<AppointmentForm />`, mounted in `App.tsx` — this is the end-user-visible deliverable of the whole plan.

- [ ] **Step 1: Write `AppointmentForm.tsx`**

```tsx
import { useState, type FormEvent } from 'react';
import { useStudents } from '../hooks/useStudents';
import { useCreateAppointment } from '../hooks/useCreateAppointment';
import type { AppointmentType } from '../types/scheduling';

export function AppointmentForm() {
  const { students, status: studentsStatus } = useStudents();
  const { createAppointment, status, fieldErrors, conflictError, generalError } = useCreateAppointment();

  const [studentId, setStudentId] = useState('');
  const [date, setDate] = useState('');
  const [startTime, setStartTime] = useState('');
  const [endTime, setEndTime] = useState('');
  const [type, setType] = useState<AppointmentType>('CANTO');
  const [successMessage, setSuccessMessage] = useState<string | null>(null);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setSuccessMessage(null);

    if (!studentId || !date || !startTime || !endTime) {
      return;
    }

    const result = await createAppointment({
      student_id: Number(studentId),
      type,
      date,
      start_time: startTime,
      end_time: endTime,
    });

    if (result) {
      setSuccessMessage('Agendamento criado com sucesso.');
      setStudentId('');
      setDate('');
      setStartTime('');
      setEndTime('');
      setType('CANTO');
    }
  }

  return (
    <form onSubmit={handleSubmit} className="mx-auto flex max-w-md flex-col gap-4 rounded-lg border border-gray-200 p-6 shadow-sm">
      <h2 className="text-lg font-semibold text-gray-900">Novo agendamento</h2>

      <div className="flex flex-col gap-1">
        <label htmlFor="student" className="text-sm font-medium text-gray-700">
          Aluno
        </label>
        <select
          id="student"
          value={studentId}
          onChange={(e) => setStudentId(e.target.value)}
          className="rounded border border-gray-300 px-3 py-2 text-sm"
          disabled={studentsStatus === 'loading'}
        >
          <option value="">Selecione um aluno</option>
          {students.map((student) => (
            <option key={student.id} value={student.id}>
              {student.name}
            </option>
          ))}
        </select>
        {fieldErrors.student_id && <p className="text-sm text-red-600">{fieldErrors.student_id[0]}</p>}
      </div>

      <div className="flex flex-col gap-1">
        <label htmlFor="date" className="text-sm font-medium text-gray-700">
          Data
        </label>
        <input
          id="date"
          type="date"
          value={date}
          onChange={(e) => setDate(e.target.value)}
          className="rounded border border-gray-300 px-3 py-2 text-sm"
        />
        {fieldErrors.date && <p className="text-sm text-red-600">{fieldErrors.date[0]}</p>}
      </div>

      <div className="flex gap-4">
        <div className="flex flex-1 flex-col gap-1">
          <label htmlFor="start_time" className="text-sm font-medium text-gray-700">
            Hora início
          </label>
          <input
            id="start_time"
            type="time"
            value={startTime}
            onChange={(e) => setStartTime(e.target.value)}
            className="rounded border border-gray-300 px-3 py-2 text-sm"
          />
          {fieldErrors.start_time && <p className="text-sm text-red-600">{fieldErrors.start_time[0]}</p>}
        </div>

        <div className="flex flex-1 flex-col gap-1">
          <label htmlFor="end_time" className="text-sm font-medium text-gray-700">
            Hora fim
          </label>
          <input
            id="end_time"
            type="time"
            value={endTime}
            onChange={(e) => setEndTime(e.target.value)}
            className="rounded border border-gray-300 px-3 py-2 text-sm"
          />
          {fieldErrors.end_time && <p className="text-sm text-red-600">{fieldErrors.end_time[0]}</p>}
        </div>
      </div>

      <div className="flex flex-col gap-1">
        <span className="text-sm font-medium text-gray-700">Tipo</span>
        <div className="flex gap-4">
          <label className="flex items-center gap-2 text-sm">
            <input
              type="radio"
              name="type"
              value="CANTO"
              checked={type === 'CANTO'}
              onChange={() => setType('CANTO')}
            />
            Canto
          </label>
          <label className="flex items-center gap-2 text-sm">
            <input
              type="radio"
              name="type"
              value="FONO"
              checked={type === 'FONO'}
              onChange={() => setType('FONO')}
            />
            Fono
          </label>
        </div>
        {fieldErrors.type && <p className="text-sm text-red-600">{fieldErrors.type[0]}</p>}
      </div>

      {conflictError && <p className="rounded bg-red-50 p-2 text-sm text-red-700">{conflictError}</p>}
      {generalError && <p className="rounded bg-red-50 p-2 text-sm text-red-700">{generalError}</p>}
      {successMessage && <p className="rounded bg-green-50 p-2 text-sm text-green-700">{successMessage}</p>}

      <button
        type="submit"
        disabled={status === 'loading'}
        className="rounded bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500 disabled:opacity-50"
      >
        {status === 'loading' ? 'Salvando...' : 'Criar agendamento'}
      </button>
    </form>
  );
}
```

- [ ] **Step 2: Mount it in `App.tsx`**

Replace the contents of `voiceHUB-web/src/App.tsx`:

```tsx
import { AppointmentForm } from './components/AppointmentForm';

function App() {
  return (
    <div className="min-h-screen bg-gray-50 py-10">
      <AppointmentForm />
    </div>
  );
}

export default App;
```

- [ ] **Step 3: Type-check**

```bash
cd "d:/Empresa - Revenode/voiceHUB-web"
npx tsc --noEmit
```
Expected: no errors.

- [ ] **Step 4: Manual browser verification — golden path and conflict**

This step requires both servers running and cannot be automated by a unit test; it is the final proof the vertical slice works end-to-end.

```bash
cd "d:/Empresa - Revenode/voiceHUB-api"
php artisan serve &
API_PID=$!

php artisan tinker --execute="
\$tenant = App\Models\Tenant::factory()->create();
\$user = App\Models\User::factory()->for(\$tenant)->create(['email' => 'demo@voicehub.test', 'password' => bcrypt('password')]);
App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models\StudentModel::factory()->for(\$tenant, 'tenant')->create(['name' => 'Ana Silva']);
echo 'demo@voicehub.test / password created for tenant ' . \$tenant->id . PHP_EOL;
"

cd "d:/Empresa - Revenode/voiceHUB-web"
npm run dev &
WEB_PID=$!
```

Since this vertical slice has no login screen yet, obtain a Sanctum token from `tinker` (`$user->createToken('manual-check')->plainTextToken`) and set it once in the browser console after loading the page:

```javascript
localStorage.setItem('manual-token', 'paste-token-here')
```

then temporarily call `setAuthToken(localStorage.getItem('manual-token'))` from the browser devtools console (imported module is available via the Vite dev bundle's module graph in devtools, or add a one-line temporary call in `main.tsx` for this manual check and remove it afterward).

Open `http://localhost:5173`, confirm:
1. The "Aluno" select is populated with "Ana Silva".
2. Filling the form with a valid future date/time and submitting shows "Agendamento criado com sucesso."
3. Submitting the exact same slot again shows the conflict message from `conflictError`.
4. Submitting with an empty student shows no crash (client-side guard prevents the request).

```bash
kill $API_PID $WEB_PID
```

- [ ] **Step 5: Commit**

```bash
git add src/components/AppointmentForm.tsx src/App.tsx
git commit -m "feat: add AppointmentForm and wire it into the app shell"
```

---

## Self-Review Notes

- **Spec coverage:** every section of `docs/superpowers/specs/2026-07-03-scheduling-and-lessons-core-design.md` maps to a task — Domain (Tasks 2–5), Infrastructure persistence (Tasks 6–10), Application (Tasks 11–12), HTTP (Tasks 13–14), Frontend (Tasks 15–19). `LessonMaterial` and status transitions remain explicitly out of scope, matching the spec.
- **Naming consistency verified:** `AppointmentRepositoryInterface`/`StudentRepositoryInterface`/`TransactionManagerInterface` (Task 5) are implemented identically in Tasks 8–10 and consumed identically in Tasks 11–12; `CreateAppointmentDTO`/`CreateAppointmentUseCase` (Task 11) match what Task 13's controller calls; the `tests/Support/SchedulingAndLessons` fakes are defined once (Task 11) and reused, not redeclared (Task 12).
- **Security posture:** every write endpoint has a `FormRequest` with `max` bounds; `tenant_id` is never read from client input anywhere; `TenantScope` fails closed; conflict detection is transactional with `lockForUpdate()` plus a manual concurrent-request check (Task 13, Step 8); cross-tenant access returns 404/422 (never a stack trace or a differentiated "exists but not yours" signal); XSS/SQLi payloads are covered in feature tests via the framework's parameterized queries and JSX auto-escaping (frontend never uses `dangerouslySetInnerHTML`).
