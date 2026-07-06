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
