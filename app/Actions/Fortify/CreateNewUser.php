<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Support\Countries;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            'name' => ['required', 'string', 'min:2', 'max:40'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class),
            ],
            'country' => ['nullable', 'string', Rule::in(Countries::codes())],
            'password' => $this->passwordRules(),
        ], [], ['name' => 'display name'])->validate();

        return User::create([
            'name' => trim($input['name']),
            'email' => $input['email'],
            'country' => ($input['country'] ?? null) ?: null,
            'password' => Hash::make($input['password']),
        ]);
    }
}
