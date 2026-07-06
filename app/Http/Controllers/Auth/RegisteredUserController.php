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
