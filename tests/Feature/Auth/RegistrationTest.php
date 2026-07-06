<?php

namespace Tests\Feature\Auth;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_a_tenant_and_user_for_a_new_email(): void
    {
        $response = $this->postJson('/register', [
            'name' => 'Ana Silva',
            'email' => 'ana@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseCount('tenants', 1);

        $user = User::where('email', 'ana@example.com')->first();
        $this->assertNotNull($user);

        $tenant = Tenant::first();
        $this->assertSame($tenant->id, $user->tenant_id);
    }

    public function test_registration_does_not_authenticate_the_new_user(): void
    {
        $this->postJson('/register', [
            'name' => 'Ana Silva',
            'email' => 'ana@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ]);

        $this->assertGuest();
    }

    public function test_registration_with_duplicate_email_returns_the_identical_response_and_creates_nothing(): void
    {
        $existingTenant = Tenant::factory()->create();
        User::factory()->for($existingTenant)->create(['email' => 'ana@example.com']);

        $newEmailResponse = $this->postJson('/register', [
            'name' => 'Bruna Costa',
            'email' => 'bruna@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ]);

        $duplicateEmailResponse = $this->postJson('/register', [
            'name' => 'Ana Impostor',
            'email' => 'ana@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ]);

        $newEmailResponse->assertStatus(201);
        $duplicateEmailResponse->assertStatus(201);
        $this->assertSame($newEmailResponse->getContent(), $duplicateEmailResponse->getContent());

        // Only the pre-existing tenant plus the one created for bruna@example.com — none for the duplicate attempt.
        $this->assertDatabaseCount('tenants', 2);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseMissing('users', ['name' => 'Ana Impostor']);
        $this->assertGuest();
    }

    public function test_registration_rejects_weak_password(): void
    {
        $response = $this->postJson('/register', [
            'name' => 'Ana Silva',
            'email' => 'ana@example.com',
            'password' => '123',
            'password_confirmation' => '123',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['password']);
    }

    public function test_registration_rejects_mismatched_password_confirmation(): void
    {
        $response = $this->postJson('/register', [
            'name' => 'Ana Silva',
            'email' => 'ana@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'DifferentPassw0rd!',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['password']);
    }

    public function test_registration_rejects_missing_required_fields(): void
    {
        $response = $this->postJson('/register', []);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_registration_stores_free_text_name_verbatim(): void
    {
        $response = $this->postJson('/register', [
            'name' => '<script>alert(1)</script>',
            'email' => 'ana@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('users', ['name' => '<script>alert(1)</script>']);
    }

    public function test_registration_rejects_sql_injection_payload_in_email_field(): void
    {
        $response = $this->postJson('/register', [
            'name' => 'Ana Silva',
            'email' => "not-an-email' OR 1=1 --",
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['email']);
    }

    public function test_registration_rejects_oversized_name(): void
    {
        $response = $this->postJson('/register', [
            'name' => str_repeat('a', 256),
            'email' => 'ana@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name']);
    }

    public function test_registration_is_rate_limited(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/register', [
                'name' => "User $i",
                'email' => "user{$i}@example.com",
                'password' => 'Str0ng!Passw0rd',
                'password_confirmation' => 'Str0ng!Passw0rd',
            ])->assertStatus(201);
        }

        $response = $this->postJson('/register', [
            'name' => 'One Too Many',
            'email' => 'one-too-many@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ]);

        $response->assertStatus(429);
    }
}
