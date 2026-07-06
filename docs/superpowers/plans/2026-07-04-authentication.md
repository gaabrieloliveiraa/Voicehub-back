# Authentication Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give voiceHUB real, visual authentication — professionals register (which creates their own tenant), log in, and log out — replacing the manual `tinker`-generated tokens used so far, and protecting the existing `SchedulingAndLessons` screens behind a session.

**Architecture:** Laravel Fortify running headless (no Blade views, `'views' => false`) provides the registration/login/logout actions and routes. Sanctum runs in SPA mode (httpOnly session cookie + CSRF, not a Bearer token in localStorage) so the existing `auth:sanctum`-protected API routes start authenticating via cookie with zero changes to their own code. The frontend gets `react-router-dom`, an `AuthContext`, Login/Register pages, and a `ProtectedRoute` wrapping the existing appointment form.

**Tech Stack:** Laravel 11, Laravel Fortify, Laravel Sanctum (SPA mode), React 19, react-router-dom, Axios.

## Global Constraints

- Self-registration always creates exactly one new `Tenant` per registration (1 user : 1 tenant model, unchanged from the core). `tenant_id` is never accepted from client input anywhere in this plan.
- Sessions are cookie-based (Sanctum SPA mode) — never a Bearer token stored in `localStorage`.
- CORS: `supports_credentials => true`; `allowed_origins` is an explicit list of the frontend's dev origins, never `*`.
- **Login never reveals whether an email exists** — wrong password and nonexistent email must produce the identical generic message (Task 4).
- **Registration never reveals whether an email is already taken, and never auto-authenticates the requester as a side effect of registering.** A registration request for an email that already belongs to another tenant must produce the exact same response (status and body) as a registration for a genuinely new email — no distinguishing validation error, no differential timing behavior addressed beyond that. Critically: registration must never log the requester in as the pre-existing account when the email already exists (that would be an account-takeover vector, not just an information leak) — so **no registration path auto-authenticates**, uniform across both outcomes. A newly registered user logs in afterward via the normal `POST /login` flow (Task 4's own anti-enumeration protections already cover that path). *(Revised 2026-07-05: the original constraint text bundled login and registration together without accounting for Fortify's default auto-login-on-register behavior, which cannot safely reveal-nothing while also auto-logging someone in. See Task 3 for the resulting design: a hand-rolled registration controller replaces Fortify's built-in one.)*
- Passwords hashed via Laravel's `Hash::make` (bcrypt), minimum 8 characters (Laravel's `Password::default()`).
- Commit after every task.

---

### Task 1: Install and configure Laravel Fortify (headless)

**Files:**
- Modify: `voiceHUB-api/composer.json` (via `composer require`)
- Create (via `vendor:publish`): `config/fortify.php`, `app/Actions/Fortify/CreateNewUser.php`, `app/Actions/Fortify/PasswordValidationRules.php`, `app/Actions/Fortify/ResetUserPassword.php`, `app/Actions/Fortify/UpdateUserPassword.php`, `app/Actions/Fortify/UpdateUserProfileInformation.php`, `app/Providers/FortifyServiceProvider.php`
- Modify: `bootstrap/providers.php`

**Interfaces:**
- Produces: `POST /login`, `POST /register`, `POST /logout` routes (verified via `route:list`). `app/Actions/Fortify/CreateNewUser.php` exists as a file Task 3 will rewrite. `App\Providers\FortifyServiceProvider` registered, ready for Task 3 to add `Fortify::createUsersUsing(...)` to its `boot()` method.

- [ ] **Step 1: Install the package**

```bash
cd "d:/Empresa - Revenode/voiceHUB-api"
composer require laravel/fortify
```

- [ ] **Step 2: Publish Fortify's config and scaffolding**

```bash
php artisan vendor:publish --provider="Laravel\Fortify\FortifyServiceProvider"
```

This creates `config/fortify.php`, `app/Providers/FortifyServiceProvider.php`, and the `app/Actions/Fortify/*.php` files.

- [ ] **Step 3: Register the provider**

Open `bootstrap/providers.php` and add `App\Providers\FortifyServiceProvider::class` to the array (alongside the existing `AppServiceProvider` and `DomainServiceProvider`):

```php
<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\DomainServiceProvider::class,
    App\Providers\FortifyServiceProvider::class,
];
```

- [ ] **Step 4: Configure Fortify as headless, registration-only**

Open the newly-created `config/fortify.php`. Change the `'views'` key to `false` (this tells Fortify not to register any GET view routes — we have no Blade templates, the React app is entirely separate):

```php
'views' => false,
```

Change the `'features'` array to enable only registration:

```php
'features' => [
    Features::registration(),
],
```

Leave every other key in the file (`guard`, `passwords`, `username`, `email`, `home`, `prefix`, `domain`, `middleware`, `limiters`) at its published default.

- [ ] **Step 5: Remove the unused published actions**

`vendor:publish` also generated `app/Actions/Fortify/ResetUserPassword.php`, `UpdateUserPassword.php`, and `UpdateUserProfileInformation.php` — these belong to features we disabled in Step 4 (`resetPasswords`, `updatePasswords`, `updateProfileInformation`) and will never be called. Delete them to avoid unreachable dead code:

```bash
rm app/Actions/Fortify/ResetUserPassword.php
rm app/Actions/Fortify/UpdateUserPassword.php
rm app/Actions/Fortify/UpdateUserProfileInformation.php
```

Keep `CreateNewUser.php` (Task 3 rewrites it) and `PasswordValidationRules.php` (the trait `CreateNewUser` uses).

- [ ] **Step 6: Verify the routes exist**

```bash
php artisan route:list --path=login
php artisan route:list --path=register
php artisan route:list --path=logout
```

Expected: each command shows exactly one `POST` route (no `GET` routes, since `views => false`).

- [ ] **Step 7: Commit**

```bash
git add composer.json composer.lock config/fortify.php app/Actions/Fortify app/Providers/FortifyServiceProvider.php bootstrap/providers.php
git commit -m "chore: install Laravel Fortify in headless, registration-only mode"
```

---

### Task 2: Sanctum SPA (cookie) mode and CORS

**Files:**
- Modify: `bootstrap/app.php`
- Modify: `.env`, `.env.testing`
- Create (via `config:publish`): `config/cors.php`
- Test: `tests/Feature/Auth/StatefulCorsConfigTest.php`

**Interfaces:**
- Produces: the `api` middleware group carrying `Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful`, and `config('cors.*')` values that Task 5's and Task 11's live cookie/CORS checks depend on.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Auth;

use Illuminate\Routing\Router;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Tests\TestCase;

class StatefulCorsConfigTest extends TestCase
{
    public function test_cors_supports_credentials(): void
    {
        $this->assertTrue(config('cors.supports_credentials'));
    }

    public function test_cors_allows_the_frontend_dev_origins(): void
    {
        $this->assertContains('http://localhost:5173', config('cors.allowed_origins'));
        $this->assertContains('http://localhost:5174', config('cors.allowed_origins'));
    }

    public function test_cors_does_not_allow_wildcard_origin(): void
    {
        $this->assertNotContains('*', config('cors.allowed_origins'));
    }

    public function test_sanctum_stateful_middleware_is_registered_for_api(): void
    {
        $middlewareGroups = app(Router::class)->getMiddlewareGroups();

        $this->assertContains(EnsureFrontendRequestsAreStateful::class, $middlewareGroups['api']);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
php artisan test --filter=StatefulCorsConfigTest
```
Expected: FAIL — `config/cors.php` doesn't exist yet, so `config('cors.*')` calls return `null`, and the stateful middleware isn't registered.

- [ ] **Step 3: Publish and edit `config/cors.php`**

```bash
php artisan config:publish cors
```

Open `config/cors.php` and edit it to:

```php
<?php

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie', 'login', 'logout', 'register'],

    'allowed_methods' => ['*'],

    'allowed_origins' => [
        env('FRONTEND_URL', 'http://localhost:5173'),
        'http://localhost:5174',
    ],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
```

(Two frontend ports are allowed because Vite lands on `5174` instead of `5173` whenever `5173` is already taken by another process on this machine — this happened during the core slice's Task 15.)

- [ ] **Step 4: Add `statefulApi()` to the middleware config**

Open `bootstrap/app.php`. Change:

```php
    ->withMiddleware(function (Middleware $middleware) {
        //
    })
```

to:

```php
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->statefulApi();
    })
```

This adds `EnsureFrontendRequestsAreStateful` to the `api` middleware group, which is what lets `auth:sanctum` accept a session cookie (from a stateful domain) in addition to a Bearer token.

- [ ] **Step 5: Configure stateful domains**

Open `.env` and `.env.testing`. Add (or edit if the key already exists from Sanctum's own defaults):

```
SANCTUM_STATEFUL_DOMAINS=localhost,localhost:5173,localhost:5174,127.0.0.1,127.0.0.1:5173,127.0.0.1:5174
FRONTEND_URL=http://localhost:5173
```

- [ ] **Step 6: Run test to verify it passes**

```bash
php artisan test --filter=StatefulCorsConfigTest
```
Expected: PASS (4 tests).

- [ ] **Step 7: Commit**

```bash
git add bootstrap/app.php config/cors.php .env.example tests/Feature/Auth/StatefulCorsConfigTest.php
git commit -m "feat(infra): configure Sanctum SPA stateful auth and restrictive CORS"
```

(`.env`/`.env.testing` are gitignored — only `.env.example` should be updated with the same two new keys, using placeholder values, so the commit doesn't fail with nothing to add for them; add `SANCTUM_STATEFUL_DOMAINS=localhost,localhost:5173` and `FRONTEND_URL=http://localhost:5173` to `.env.example` too.)

---

### Task 3 (Revised 2026-07-05): Hand-rolled registration — creates a Tenant, never reveals duplicate emails, never auto-authenticates

> **Why this replaced the original Task 3:** the original version customized Fortify's `CreateNewUser` action but kept Fortify's built-in `RegisteredUserController`, which unconditionally logs in whatever user `create()` returns. A task review during execution (2026-07-05) surfaced that the plan's own anti-enumeration constraint can't be satisfied that way: if a duplicate-email registration silently returned the *existing* user to avoid a revealing validation error, Fortify's controller would then auto-log the requester into that pre-existing account — an account-takeover bug, not just an information leak. The fix is to stop using Fortify's registration route entirely and hand-roll a controller that never auto-authenticates, so revealing nothing is safe by construction. See the Global Constraints section's revised registration bullet.

**Files:**
- Modify: `config/fortify.php` (disable the `registration` feature — Fortify's own `/register` route no longer exists)
- Modify: `app/Actions/Fortify/CreateNewUser.php` (now a plain action, no longer implements Fortify's `CreatesNewUsers` contract, no longer validates — validation moves to the new controller)
- Modify: `app/Providers/FortifyServiceProvider.php` (remove the now-unused `Fortify::createUsersUsing(...)` call and its `use` import)
- Create: `app/Http/Controllers/Auth/RegisteredUserController.php`
- Modify: `routes/web.php` (add the hand-rolled `POST /register` route)
- Test: `tests/Feature/Auth/RegistrationTest.php`

**Interfaces:**
- Consumes: `TransactionManagerInterface` (already bound in `App\Providers\DomainServiceProvider`), `App\Models\Tenant`, `App\Models\User`, `App\Actions\Fortify\PasswordValidationRules` (published by Task 1).
- Produces: `POST /register` — always returns `201` with an empty JSON body, regardless of whether the email was new or already taken, and never establishes a session. Task 4's login tests are unaffected (they don't depend on registration's response shape). Task 5's manual verification and Task 7/9's frontend must NOT expect a session after registering — see their respective revision notes.

- [ ] **Step 1: Write the failing tests**

```php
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
```

- [ ] **Step 2: Run test to verify it fails**

```bash
php artisan test --filter=RegistrationTest
```
Expected: FAIL — `POST /register` doesn't exist yet under this new design (Fortify's own route will be removed in Step 3, and the hand-rolled one doesn't exist until Step 5), so every request 404s.

- [ ] **Step 3: Disable Fortify's registration feature**

Open `config/fortify.php` and change the `'features'` array (set in the original Task 1) to empty — registration is no longer Fortify's responsibility:

```php
'features' => [],
```

- [ ] **Step 4: Simplify `CreateNewUser` into a plain creation action**

Replace the contents of `app/Actions/Fortify/CreateNewUser.php` with (no longer implements Fortify's `CreatesNewUsers` contract, no longer validates — the controller does that before ever calling this):

```php
<?php

namespace App\Actions\Fortify;

use App\Domain\SchedulingAndLessons\Ports\TransactionManagerInterface;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class CreateNewUser
{
    public function __construct(private readonly TransactionManagerInterface $transactions)
    {
    }

    public function create(array $input): User
    {
        return $this->transactions->run(function () use ($input) {
            $tenant = Tenant::create(['name' => $input['name']]);

            return User::create([
                'tenant_id' => $tenant->id,
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => Hash::make($input['password']),
            ]);
        });
    }
}
```

- [ ] **Step 5: Write `RegisteredUserController`**

Create `app/Http/Controllers/Auth/RegisteredUserController.php`:

```php
<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\PasswordValidationRules;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class RegisteredUserController extends Controller
{
    use PasswordValidationRules;

    public function __construct(private readonly CreateNewUser $createNewUser)
    {
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->all();

        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => $this->passwordRules(),
        ])->validate();

        if (! User::where('email', $input['email'])->exists()) {
            $this->createNewUser->create($input);
        }

        return response()->json(null, 201);
    }
}
```

Note the deliberate absence of a `unique:users` rule on `email` — that validation rule is exactly the mechanism that would reveal a duplicate email via a distinguishable `422`. Existence is checked separately, after validation, and never surfaces in the response either way.

- [ ] **Step 6: Register the route**

Open `routes/web.php` and add (keep any existing content in the file, e.g. a default welcome route):

```php
use App\Http\Controllers\Auth\RegisteredUserController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:6,1');
```

- [ ] **Step 7: Remove the now-dead Fortify registration wiring**

Open `app/Providers/FortifyServiceProvider.php`. Remove the `use App\Actions\Fortify\CreateNewUser;` import and the `Fortify::createUsersUsing(CreateNewUser::class);` line from `boot()` — Fortify no longer owns registration, so this binding is dead code. Leave the `use Laravel\Fortify\Fortify;` import, any `RateLimiter::for(...)` closures, and the two-factor redirect binding untouched.

- [ ] **Step 8: Run tests to verify they pass**

```bash
php artisan test --filter=RegistrationTest
```
Expected: PASS (10 tests).

- [ ] **Step 9: Commit**

```bash
git add config/fortify.php app/Actions/Fortify/CreateNewUser.php app/Providers/FortifyServiceProvider.php app/Http/Controllers/Auth/RegisteredUserController.php routes/web.php tests/Feature/Auth/RegistrationTest.php
git commit -m "fix(auth): replace Fortify's auto-login registration with a hand-rolled controller that never reveals duplicate emails or auto-authenticates"
```

---

### Task 4: Login, logout, and rate-limiting behavior

**Files:**
- Test: `tests/Feature/Auth/LoginLogoutTest.php`

**Interfaces:**
- Consumes: `POST /login`, `POST /logout` (Fortify defaults, Task 1), `GET /api/user` (pre-existing route from the core plan).
- Produces: none — this task verifies existing behavior end-to-end; no new production code is expected.

No production files change in this task — Fortify's default login/logout actions and rate limiter already do the right thing once Task 1-3 are in place. This task exists purely to prove it with tests, since the plan/spec require this behavior to be verified, not assumed.

- [ ] **Step 1: Write the tests**

```php
<?php

namespace Tests\Feature\Auth;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginLogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_with_valid_credentials_establishes_a_session(): void
    {
        $tenant = Tenant::factory()->create();
        User::factory()->for($tenant)->create([
            'email' => 'ana@example.com',
            'password' => Hash::make('Str0ng!Passw0rd'),
        ]);

        $response = $this->postJson('/login', [
            'email' => 'ana@example.com',
            'password' => 'Str0ng!Passw0rd',
        ]);

        $response->assertStatus(204);
        $this->assertAuthenticated();
    }

    public function test_login_with_wrong_password_is_rejected(): void
    {
        $tenant = Tenant::factory()->create();
        User::factory()->for($tenant)->create([
            'email' => 'ana@example.com',
            'password' => Hash::make('Str0ng!Passw0rd'),
        ]);

        $response = $this->postJson('/login', [
            'email' => 'ana@example.com',
            'password' => 'WrongPassword!',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['email']);
        $this->assertGuest();
    }

    public function test_wrong_password_and_nonexistent_email_return_the_identical_message(): void
    {
        $tenant = Tenant::factory()->create();
        User::factory()->for($tenant)->create([
            'email' => 'exists@example.com',
            'password' => Hash::make('Str0ng!Passw0rd'),
        ]);

        $wrongPassword = $this->postJson('/login', [
            'email' => 'exists@example.com',
            'password' => 'WrongPassword!',
        ]);

        $nonexistentEmail = $this->postJson('/login', [
            'email' => 'does-not-exist@example.com',
            'password' => 'WrongPassword!',
        ]);

        $wrongPassword->assertStatus(422);
        $nonexistentEmail->assertStatus(422);
        $this->assertSame(
            $wrongPassword->json('errors.email.0'),
            $nonexistentEmail->json('errors.email.0'),
        );
    }

    public function test_logout_invalidates_the_session(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create();

        $this->actingAs($user)->postJson('/logout')->assertStatus(204);

        $this->assertGuest();
    }

    public function test_repeated_failed_logins_trigger_rate_limiting(): void
    {
        $tenant = Tenant::factory()->create();
        User::factory()->for($tenant)->create([
            'email' => 'ana@example.com',
            'password' => Hash::make('Str0ng!Passw0rd'),
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/login', [
                'email' => 'ana@example.com',
                'password' => 'WrongPassword!',
            ])->assertStatus(422);
        }

        $response = $this->postJson('/login', [
            'email' => 'ana@example.com',
            'password' => 'WrongPassword!',
        ]);

        $response->assertStatus(429);
    }

    public function test_protected_route_rejects_unauthenticated_request(): void
    {
        $this->getJson('/api/user')->assertStatus(401);
    }

    public function test_protected_route_accepts_authenticated_session(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create();

        $this->actingAs($user)->getJson('/api/user')->assertStatus(200);
    }
}
```

- [ ] **Step 2: Run the tests**

```bash
php artisan test --filter=LoginLogoutTest
```
Expected: PASS (7 tests). If `test_repeated_failed_logins_trigger_rate_limiting` fails because Fortify's default login limiter isn't 5/minute in the installed version, open `app/Providers/FortifyServiceProvider.php` and check the `RateLimiter::for('login', ...)` closure's `Limit::perMinute(N)` value — adjust the test's loop count to `N - 1` failed attempts before the final one that expects 429, rather than changing the limiter itself.

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/Auth/LoginLogoutTest.php
git commit -m "test(auth): verify login, logout, and rate limiting behavior"
```

---

### Task 5: Full backend verification — cookie/CSRF flow and full suite

**Files:** none (verification-only task).

**Interfaces:** none produced — this is the final backend gate before moving to the frontend tasks.

- [ ] **Step 1: Run the full backend suite**

```bash
cd "d:/Empresa - Revenode/voiceHUB-api"
php artisan test
```
Expected: every test passes — the 65 tests from the `SchedulingAndLessons` core plan plus the new Auth tests from Tasks 2-4, with zero regressions. `Sanctum::actingAs()` (used throughout the core's tests) is unaffected by `statefulApi()`, since it mocks guard resolution directly rather than exercising real HTTP cookie/session matching.

- [ ] **Step 2: Manual verification — real cookie/CSRF round trip against a live server**

This proves the SPA cookie flow actually works end-to-end (CSRF cookie → register → protected call → logout → protected call fails), which nothing in the automated suite exercises since PHPUnit's `actingAs()` bypasses real HTTP cookie handling entirely.

```bash
cd "d:/Empresa - Revenode/voiceHUB-api"
php artisan serve --port=8020 &
SERVER_PID=$!
sleep 2

COOKIE_JAR=$(mktemp)

curl -s -c "$COOKIE_JAR" -b "$COOKIE_JAR" http://127.0.0.1:8020/sanctum/csrf-cookie \
  -H "Origin: http://localhost:5173" -H "Accept: application/json" \
  -o /dev/null -w "csrf-cookie: %{http_code}\n"

XSRF_TOKEN_RAW=$(grep XSRF-TOKEN "$COOKIE_JAR" | awk '{print $NF}')
XSRF_TOKEN=$(php -r 'echo urldecode($argv[1]);' "$XSRF_TOKEN_RAW")

curl -s -c "$COOKIE_JAR" -b "$COOKIE_JAR" -X POST http://127.0.0.1:8020/register \
  -H "Origin: http://localhost:5173" -H "Accept: application/json" -H "Content-Type: application/json" \
  -H "X-XSRF-TOKEN: $XSRF_TOKEN" \
  -d '{"name":"Ana Silva","email":"ana-e2e@example.com","password":"Str0ng!Passw0rd","password_confirmation":"Str0ng!Passw0rd"}' \
  -o /dev/null -w "register: %{http_code}\n"

curl -s -c "$COOKIE_JAR" -b "$COOKIE_JAR" http://127.0.0.1:8020/api/user \
  -H "Origin: http://localhost:5173" -H "Accept: application/json" \
  -o /dev/null -w "protected-after-register: %{http_code}\n"

# IMPORTANT: /register logs the user in and regenerates the session, which rotates
# the XSRF-TOKEN cookie. Re-read it from the jar now — reusing the pre-register
# value here causes a 419 on logout (confirmed live during this task's execution).
XSRF_TOKEN_RAW=$(grep XSRF-TOKEN "$COOKIE_JAR" | awk '{print $NF}')
XSRF_TOKEN=$(php -r 'echo urldecode($argv[1]);' "$XSRF_TOKEN_RAW")

curl -s -c "$COOKIE_JAR" -b "$COOKIE_JAR" -X POST http://127.0.0.1:8020/logout \
  -H "Origin: http://localhost:5173" -H "Accept: application/json" \
  -H "X-XSRF-TOKEN: $XSRF_TOKEN" \
  -o /dev/null -w "logout: %{http_code}\n"

curl -s -c "$COOKIE_JAR" -b "$COOKIE_JAR" http://127.0.0.1:8020/api/user \
  -H "Origin: http://localhost:5173" -H "Accept: application/json" \
  -o /dev/null -w "protected-after-logout: %{http_code}\n"

kill $SERVER_PID
rm -f "$COOKIE_JAR"
```

Expected: `csrf-cookie: 200`ish (204/200), `register: 201` (Fortify's `RegisterResponse` returns 201 for JSON, confirmed against installed v1.37.2 — not 204), `protected-after-register: 200`, `logout: 204`, `protected-after-logout: 401`.

If any status doesn't match, re-run the failing `curl` line without `-o /dev/null -w ...` (i.e. print the full response body) to see the actual error — CSRF/cookie flows are known to be fiddly to get exactly right on the first try; this is expected debugging, not a sign the feature is broken. Common culprits: the `XSRF-TOKEN` cookie value needing different decoding, the `Origin` header not matching an entry in `SANCTUM_STATEFUL_DOMAINS`/`config('cors.allowed_origins')` exactly, or (as above) reusing a stale `XSRF-TOKEN` captured before a session-regenerating call like `/register` or `/login`.

- [ ] **Step 3: No commit needed** (verification-only task; if Step 2 required a real fix to application code, that fix belongs in whichever earlier task's file it touches — go back and amend that task's commit reasoning in the report, not a new ad-hoc commit here).

---

### Task 6: Frontend — router, credentialed clients, and auth types

**Files:**
- Modify: `voiceHUB-web/package.json` (via `npm install`)
- Modify: `voiceHUB-web/src/lib/apiClient.ts`
- Modify: `voiceHUB-web/.env`
- Create: `voiceHUB-web/src/lib/authClient.ts`
- Create: `voiceHUB-web/src/types/auth.ts`

**Interfaces:**
- Produces: `authClient` (Axios instance for Fortify's non-`/api` routes), `ensureCsrfCookie(): Promise<void>`, `AuthUser`, `LoginPayload`, `RegisterPayload` types. Task 7's `AuthContext` imports all of these.

- [ ] **Step 1: Install react-router-dom**

```bash
cd "d:/Empresa - Revenode/voiceHUB-web"
npm install react-router-dom
```

- [ ] **Step 2: Add the backend root URL to `.env`**

Open `voiceHUB-web/.env` and add a second variable alongside the existing `VITE_API_URL`:

```
VITE_API_URL=http://127.0.0.1:8000/api
VITE_APP_URL=http://127.0.0.1:8000
```

- [ ] **Step 3: Add `withCredentials` to the existing API client**

Open `src/lib/apiClient.ts`. In the `axios.create({...})` call, add `withCredentials: true`:

```typescript
export const apiClient = axios.create({
  baseURL: import.meta.env.VITE_API_URL,
  withCredentials: true,
  headers: {
    Accept: 'application/json',
  },
});
```

Leave the rest of the file (the `setAuthToken` helper) as-is — it's unused now that auth is cookie-based, but removing it is out of scope for this task.

- [ ] **Step 4: Write `src/lib/authClient.ts`**

```typescript
import axios from 'axios';

export const authClient = axios.create({
  baseURL: import.meta.env.VITE_APP_URL,
  withCredentials: true,
  headers: {
    Accept: 'application/json',
  },
  xsrfCookieName: 'XSRF-TOKEN',
  xsrfHeaderName: 'X-XSRF-TOKEN',
});

export function ensureCsrfCookie(): Promise<unknown> {
  return authClient.get('/sanctum/csrf-cookie');
}
```

- [ ] **Step 5: Write `src/types/auth.ts`**

```typescript
export interface AuthUser {
  id: number;
  name: string;
  email: string;
  tenant_id: number;
}

export interface LoginPayload {
  email: string;
  password: string;
}

export interface RegisterPayload {
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
}
```

- [ ] **Step 6: Type-check**

```bash
npx tsc --noEmit
```
Expected: no errors.

- [ ] **Step 7: Commit**

```bash
git add package.json package-lock.json src/lib/apiClient.ts src/lib/authClient.ts src/types/auth.ts
git commit -m "feat: add react-router-dom, credentialed auth client, and auth types"
```

---

### Task 7: `AuthContext` and `useAuth`

**Files:**
- Create: `voiceHUB-web/src/context/AuthContext.tsx`

**Interfaces:**
- Consumes: `apiClient` (`src/lib/apiClient.ts`), `authClient`/`ensureCsrfCookie` (`src/lib/authClient.ts`), `AuthUser`/`LoginPayload`/`RegisterPayload` (`src/types/auth.ts`).
- Produces: `AuthProvider` (React component wrapping children), `useAuth(): { user: AuthUser | null, status: 'idle' | 'loading' | 'authenticated' | 'unauthenticated', error: string | null, login, register, logout }`. Tasks 8-10 all consume `useAuth()`.

- [ ] **Step 1: Write `AuthContext.tsx`**

```tsx
import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react';
import axios from 'axios';
import { apiClient } from '../lib/apiClient';
import { authClient, ensureCsrfCookie } from '../lib/authClient';
import type { AuthUser, LoginPayload, RegisterPayload } from '../types/auth';

type AuthStatus = 'idle' | 'loading' | 'authenticated' | 'unauthenticated';

interface AuthContextValue {
  user: AuthUser | null;
  status: AuthStatus;
  error: string | null;
  login: (payload: LoginPayload) => Promise<boolean>;
  register: (payload: RegisterPayload) => Promise<boolean>;
  logout: () => Promise<void>;
}

const AuthContext = createContext<AuthContextValue | undefined>(undefined);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<AuthUser | null>(null);
  const [status, setStatus] = useState<AuthStatus>('idle');
  const [error, setError] = useState<string | null>(null);

  const checkSession = useCallback(async () => {
    setStatus('loading');
    try {
      const response = await apiClient.get<AuthUser>('/user');
      setUser(response.data);
      setStatus('authenticated');
    } catch {
      setUser(null);
      setStatus('unauthenticated');
    }
  }, []);

  useEffect(() => {
    void checkSession();
  }, [checkSession]);

  const login = useCallback(
    async (payload: LoginPayload): Promise<boolean> => {
      setError(null);
      try {
        await ensureCsrfCookie();
        await authClient.post('/login', payload);
        await checkSession();
        return true;
      } catch (err) {
        if (axios.isAxiosError(err) && err.response?.status === 429) {
          setError('Muitas tentativas. Tente novamente em instantes.');
        } else if (axios.isAxiosError(err) && err.response?.status === 422) {
          setError('Credenciais inválidas.');
        } else {
          setError('Não foi possível entrar. Tente novamente.');
        }
        return false;
      }
    },
    [checkSession],
  );

  const register = useCallback(
    async (payload: RegisterPayload): Promise<boolean> => {
      setError(null);
      try {
        await ensureCsrfCookie();
        await authClient.post('/register', payload);
        await checkSession();
        return true;
      } catch (err) {
        if (axios.isAxiosError(err) && err.response?.status === 422) {
          const errors = err.response.data?.errors as Record<string, string[]> | undefined;
          const firstError = errors ? Object.values(errors)[0]?.[0] : undefined;
          setError(firstError ?? 'Não foi possível criar sua conta.');
        } else {
          setError('Não foi possível criar sua conta. Tente novamente.');
        }
        return false;
      }
    },
    [checkSession],
  );

  const logout = useCallback(async () => {
    await ensureCsrfCookie();
    await authClient.post('/logout');
    setUser(null);
    setStatus('unauthenticated');
  }, []);

  return (
    <AuthContext.Provider value={{ user, status, error, login, register, logout }}>
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext);
  if (!context) {
    throw new Error('useAuth must be used within an AuthProvider');
  }
  return context;
}
```

- [ ] **Step 2: Type-check**

```bash
npx tsc --noEmit
```
Expected: no errors.

- [ ] **Step 3: Commit**

```bash
git add src/context/AuthContext.tsx
git commit -m "feat: add AuthContext and useAuth hook"
```

---

### Task 8: `LoginPage`

**Files:**
- Create: `voiceHUB-web/src/pages/LoginPage.tsx`

**Interfaces:**
- Consumes: `useAuth()` (`src/context/AuthContext.tsx`), `Link`/`useNavigate` from `react-router-dom`.
- Produces: `<LoginPage />`. Task 10 mounts this at `/login`.

- [ ] **Step 1: Write `LoginPage.tsx`**

```tsx
import { useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';

export function LoginPage() {
  const { login, error } = useAuth();
  const navigate = useNavigate();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [submitting, setSubmitting] = useState(false);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setSubmitting(true);
    const success = await login({ email, password });
    setSubmitting(false);
    if (success) {
      navigate('/');
    }
  }

  return (
    <form onSubmit={handleSubmit} className="mx-auto flex max-w-sm flex-col gap-4 rounded-lg border border-gray-200 p-6 shadow-sm">
      <h2 className="text-lg font-semibold text-gray-900">Entrar</h2>

      <div className="flex flex-col gap-1">
        <label htmlFor="email" className="text-sm font-medium text-gray-700">
          E-mail
        </label>
        <input
          id="email"
          type="email"
          value={email}
          onChange={(e) => setEmail(e.target.value)}
          className="rounded border border-gray-300 px-3 py-2 text-sm"
          required
        />
      </div>

      <div className="flex flex-col gap-1">
        <label htmlFor="password" className="text-sm font-medium text-gray-700">
          Senha
        </label>
        <input
          id="password"
          type="password"
          value={password}
          onChange={(e) => setPassword(e.target.value)}
          className="rounded border border-gray-300 px-3 py-2 text-sm"
          required
        />
      </div>

      {error && <p className="rounded bg-red-50 p-2 text-sm text-red-700">{error}</p>}

      <button
        type="submit"
        disabled={submitting}
        className="rounded bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500 disabled:opacity-50"
      >
        {submitting ? 'Entrando...' : 'Entrar'}
      </button>

      <p className="text-center text-sm text-gray-600">
        Não tem conta?{' '}
        <Link to="/register" className="text-indigo-600 hover:underline">
          Cadastre-se
        </Link>
      </p>
    </form>
  );
}
```

- [ ] **Step 2: Type-check**

```bash
npx tsc --noEmit
```
Expected: no errors.

- [ ] **Step 3: Commit**

```bash
git add src/pages/LoginPage.tsx
git commit -m "feat: add LoginPage"
```

---

### Task 9: `RegisterPage`

**Files:**
- Create: `voiceHUB-web/src/pages/RegisterPage.tsx`

**Interfaces:**
- Consumes: `useAuth()` (`src/context/AuthContext.tsx`), `Link`/`useNavigate` from `react-router-dom`.
- Produces: `<RegisterPage />`. Task 10 mounts this at `/register`.

- [ ] **Step 1: Write `RegisterPage.tsx`**

```tsx
import { useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';

export function RegisterPage() {
  const { register, error } = useAuth();
  const navigate = useNavigate();
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [passwordConfirmation, setPasswordConfirmation] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [mismatchError, setMismatchError] = useState<string | null>(null);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setMismatchError(null);

    if (password !== passwordConfirmation) {
      setMismatchError('As senhas não coincidem.');
      return;
    }

    setSubmitting(true);
    const success = await register({
      name,
      email,
      password,
      password_confirmation: passwordConfirmation,
    });
    setSubmitting(false);
    if (success) {
      navigate('/');
    }
  }

  return (
    <form onSubmit={handleSubmit} className="mx-auto flex max-w-sm flex-col gap-4 rounded-lg border border-gray-200 p-6 shadow-sm">
      <h2 className="text-lg font-semibold text-gray-900">Criar conta</h2>

      <div className="flex flex-col gap-1">
        <label htmlFor="name" className="text-sm font-medium text-gray-700">
          Nome
        </label>
        <input
          id="name"
          type="text"
          value={name}
          onChange={(e) => setName(e.target.value)}
          className="rounded border border-gray-300 px-3 py-2 text-sm"
          required
        />
      </div>

      <div className="flex flex-col gap-1">
        <label htmlFor="email" className="text-sm font-medium text-gray-700">
          E-mail
        </label>
        <input
          id="email"
          type="email"
          value={email}
          onChange={(e) => setEmail(e.target.value)}
          className="rounded border border-gray-300 px-3 py-2 text-sm"
          required
        />
      </div>

      <div className="flex flex-col gap-1">
        <label htmlFor="password" className="text-sm font-medium text-gray-700">
          Senha
        </label>
        <input
          id="password"
          type="password"
          value={password}
          onChange={(e) => setPassword(e.target.value)}
          className="rounded border border-gray-300 px-3 py-2 text-sm"
          required
        />
      </div>

      <div className="flex flex-col gap-1">
        <label htmlFor="password_confirmation" className="text-sm font-medium text-gray-700">
          Confirmar senha
        </label>
        <input
          id="password_confirmation"
          type="password"
          value={passwordConfirmation}
          onChange={(e) => setPasswordConfirmation(e.target.value)}
          className="rounded border border-gray-300 px-3 py-2 text-sm"
          required
        />
      </div>

      {mismatchError && <p className="rounded bg-red-50 p-2 text-sm text-red-700">{mismatchError}</p>}
      {error && <p className="rounded bg-red-50 p-2 text-sm text-red-700">{error}</p>}

      <button
        type="submit"
        disabled={submitting}
        className="rounded bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500 disabled:opacity-50"
      >
        {submitting ? 'Criando conta...' : 'Criar conta'}
      </button>

      <p className="text-center text-sm text-gray-600">
        Já tem conta?{' '}
        <Link to="/login" className="text-indigo-600 hover:underline">
          Entrar
        </Link>
      </p>
    </form>
  );
}
```

- [ ] **Step 2: Type-check**

```bash
npx tsc --noEmit
```
Expected: no errors.

- [ ] **Step 3: Commit**

```bash
git add src/pages/RegisterPage.tsx
git commit -m "feat: add RegisterPage"
```

---

### Task 10: `ProtectedRoute` and routing wire-up

**Files:**
- Create: `voiceHUB-web/src/components/ProtectedRoute.tsx`
- Modify: `voiceHUB-web/src/App.tsx`

**Interfaces:**
- Consumes: `useAuth()` (Task 7), `LoginPage` (Task 8), `RegisterPage` (Task 9), `AppointmentForm` (already exists from the core plan), `BrowserRouter`/`Routes`/`Route`/`Navigate`/`Outlet` from `react-router-dom`.
- Produces: the fully wired app — this is the task where everything becomes reachable end-to-end.

- [ ] **Step 1: Write `ProtectedRoute.tsx`**

```tsx
import { Navigate, Outlet } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';

export function ProtectedRoute() {
  const { status } = useAuth();

  if (status === 'idle' || status === 'loading') {
    return <div className="p-10 text-center text-sm text-gray-500">Carregando...</div>;
  }

  if (status === 'unauthenticated') {
    return <Navigate to="/login" replace />;
  }

  return <Outlet />;
}
```

- [ ] **Step 2: Rewrite `App.tsx`**

```tsx
import { BrowserRouter, Route, Routes } from 'react-router-dom';
import { AuthProvider } from './context/AuthContext';
import { ProtectedRoute } from './components/ProtectedRoute';
import { LoginPage } from './pages/LoginPage';
import { RegisterPage } from './pages/RegisterPage';
import { AppointmentForm } from './components/AppointmentForm';

function App() {
  return (
    <BrowserRouter>
      <AuthProvider>
        <div className="min-h-screen bg-gray-50 py-10">
          <Routes>
            <Route path="/login" element={<LoginPage />} />
            <Route path="/register" element={<RegisterPage />} />
            <Route element={<ProtectedRoute />}>
              <Route path="/" element={<AppointmentForm />} />
            </Route>
          </Routes>
        </div>
      </AuthProvider>
    </BrowserRouter>
  );
}

export default App;
```

- [ ] **Step 3: Type-check and build**

```bash
npx tsc --noEmit
npm run build
```
Expected: both clean.

- [ ] **Step 4: Commit**

```bash
git add src/components/ProtectedRoute.tsx src/App.tsx
git commit -m "feat: add ProtectedRoute and wire up login/register/appointment routes"
```

---

### Task 11: Manual end-to-end verification (frontend + CORS headers)

**Files:** none (verification-only task).

**Interfaces:** none — final task of the plan.

- [ ] **Step 1: Dev-server module-transform check**

```bash
cd "d:/Empresa - Revenode/voiceHUB-web"
npm run dev &
WEB_PID=$!
sleep 2

curl -s -o /dev/null -w "shell: %{http_code}\n" http://localhost:5173/
curl -s -o /dev/null -w "AuthContext: %{http_code}\n" http://localhost:5173/src/context/AuthContext.tsx
curl -s -o /dev/null -w "LoginPage: %{http_code}\n" http://localhost:5173/src/pages/LoginPage.tsx
curl -s -o /dev/null -w "RegisterPage: %{http_code}\n" http://localhost:5173/src/pages/RegisterPage.tsx
curl -s -o /dev/null -w "ProtectedRoute: %{http_code}\n" http://localhost:5173/src/components/ProtectedRoute.tsx

kill $WEB_PID
```
Expected: `200` for all five. If Vite lands on `5174` instead (port collision, as noted in Task 2), retarget the `curl` calls at that port instead — this is expected environment variance, not a failure.

- [ ] **Step 2: CORS header check against the live backend**

```bash
cd "d:/Empresa - Revenode/voiceHUB-api"
php artisan serve --port=8021 &
API_PID=$!
sleep 2

curl -s -i -X OPTIONS http://127.0.0.1:8021/api/user \
  -H "Origin: http://localhost:5173" \
  -H "Access-Control-Request-Method: GET" \
  | grep -i "access-control-allow"

kill $API_PID
```
Expected: the output includes `Access-Control-Allow-Origin: http://localhost:5173` and `Access-Control-Allow-Credentials: true`. If it's missing, re-check `config/cors.php`'s `allowed_origins` and `supports_credentials` from Task 2.

- [ ] **Step 3: Production build**

```bash
cd "d:/Empresa - Revenode/voiceHUB-web"
npm run build
```
Expected: clean build, no errors.

- [ ] **Step 4: No commit needed** (verification-only task).

---

## Self-Review Notes

- **Spec coverage:** every section of `docs/superpowers/specs/2026-07-04-authentication-design.md` maps to a task — Fortify install/config (Task 1), Sanctum SPA + CORS (Task 2), tenant-per-registration (Task 3), login/logout/rate-limiting (Task 4), backend cookie/CSRF verification (Task 5), frontend router/clients/types (Task 6), AuthContext (Task 7), LoginPage (Task 8), RegisterPage (Task 9), ProtectedRoute + wiring (Task 10), frontend/CORS verification (Task 11). Password reset, email verification, 2FA, social login, remember-me, and profile screens remain explicitly out of scope, matching the spec.
- **Naming consistency verified:** `AuthUser`/`LoginPayload`/`RegisterPayload` (Task 6) are used identically in `AuthContext` (Task 7), which is in turn consumed identically (`useAuth()`, `login`, `register`, `logout`, `status`, `error`) by `LoginPage` (Task 8), `RegisterPage` (Task 9), and `ProtectedRoute`/`App.tsx` (Task 10). `authClient`/`ensureCsrfCookie` (Task 6) match their only call site in `AuthContext` (Task 7).
- **Security posture:** `tenant_id` is never read from request input (Task 3's `CreateNewUser` always creates a fresh `Tenant`); sessions are cookie-based, never a token in `localStorage`; CORS is restrictive with explicit origins and `supports_credentials: true`, never a wildcard; login/registration failures never differentiate "email not found" from "wrong password" (Task 4's test asserts identical messages); Fortify's built-in rate limiting and session regeneration are relied upon rather than hand-rolled; passwords are hashed via `Hash::make` with Laravel's default minimum-length rule.
