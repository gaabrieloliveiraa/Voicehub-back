<?php

namespace App\Actions\Fortify;

use App\Domain\SchedulingAndLessons\Ports\TransactionManagerInterface;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    public function __construct(private readonly TransactionManagerInterface $transactions)
    {
    }

    public function create(array $input): User
    {
        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:'.User::class],
            'password' => $this->passwordRules(),
        ])->validate();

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
