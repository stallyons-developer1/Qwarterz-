<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Support\Avatar;
use App\Support\Countries;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    /**
     * Validate and update the given user's profile information (name, email, country, avatar).
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function update(User $user, array $input): void
    {
        Validator::make($input, [
            'name' => ['required', 'string', 'min:2', 'max:40'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users')->ignore($user->id),
            ],
            'country' => ['nullable', 'string', Rule::in(Countries::codes())],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_avatar' => ['nullable', 'boolean'],
        ], [], ['name' => 'display name', 'avatar' => 'picture'])->validateWithBag('updateProfileInformation');

        $user->forceFill([
            'name' => trim($input['name']),
            'country' => ($input['country'] ?? null) ?: null,
        ]);

        if (($input['avatar'] ?? null) instanceof UploadedFile) {
            $user->avatar_path = Avatar::store($user, $input['avatar']);
        } elseif (! empty($input['remove_avatar']) && $user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
            $user->avatar_path = null;
        }

        if ($input['email'] !== $user->email && $user instanceof MustVerifyEmail) {
            $user->forceFill(['email' => $input['email'], 'email_verified_at' => null])->save();
            $user->sendEmailVerificationNotification();

            return;
        }

        $user->forceFill(['email' => $input['email']])->save();
    }
}
