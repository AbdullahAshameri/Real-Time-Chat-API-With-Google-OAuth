<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Two\User as GoogleUser;

class GoogleAccount
{
    public function __construct(private readonly User $users) {}

    public function resolve(GoogleUser $identity): User
    {
        $subject = $identity->getId();
        $email = $identity->getEmail();

        if (! is_string($subject) || blank($subject) || strlen($subject) > 255 ||
            ($identity->getRaw()['email_verified'] ?? false) !== true ||
            ! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
            throw ValidationException::withMessages(['google' => 'A verified Google identity is required.']);
        }

        // A provider subject is stable. A matching email alone is not consent to link accounts.
        $account = $this->users->newQuery()->firstWhere('google_id', $subject);
        if ($account) {
            return $account;
        }

        $user = $this->users->newInstance([
            'email' => $email,
            'name' => Str::limit($identity->getName() ?: Str::before($email, '@'), 255, ''),
            'password' => Hash::make(Str::random(64)),
        ]);
        $user->google_id = $subject;
        $user->email_verified_at = now();

        try {
            $user->getConnection()->transaction(fn () => $user->save());
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages([
                'google' => 'Account already exists. Sign in with the original method.',
            ]);
        }

        return $user;
    }
}
