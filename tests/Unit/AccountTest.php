<?php

use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\ProfileController;
use App\Http\Requests\ProfileUpdateRequest;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\UnitTestCase;

uses(UnitTestCase::class);

beforeEach(function () {
    $this->user = Mockery::mock(User::class)->makePartial();
    $this->user->id = 5;
    $this->user->email = 'nora@example.org';
    $this->user->syncOriginal();
});

test('a verified account does not receive another verification request', function () {
    $this->user->email_verified_at = now();
    $this->user->shouldNotReceive('sendEmailVerificationNotification');
    $request = $this->form([], $this->user);
    expect((new EmailVerificationPromptController)($request)->getTargetUrl())->toBe(route('dashboard'))
        ->and((new EmailVerificationNotificationController)->store($request)->getTargetUrl())->toBe(route('dashboard'));
});

test('accounts awaiting verification can request a new link', function () {
    $this->user->expects('sendEmailVerificationNotification');
    $request = $this->form([], $this->user);
    expect((new EmailVerificationPromptController)($request)->name())->toBe('auth.verify-email');
    (new EmailVerificationNotificationController)->store($request);
    expect(session('status'))->toBe('verification-link-sent');
});

test('the verification event fires only when the email first becomes verified', function () {
    Event::fake([Verified::class]);
    $request = new EmailVerificationRequest;
    $request->setUserResolver(fn () => $this->user);
    $this->user->expects('markEmailAsVerified')->andReturnTrue();
    $verify = new VerifyEmailController;
    $verify($request);
    $this->user->email_verified_at = now();
    expect($verify($request)->getTargetUrl())->toBe(route('dashboard').'?verified=1');
    Event::assertDispatchedTimes(Verified::class, 1);
});

test('a changed email clears verification while a name edit preserves it', function (string $email, bool $verified) {
    $this->user->email_verified_at = now();
    $this->user->expects('save')->andReturnTrue();
    $request = Mockery::mock(ProfileUpdateRequest::class)->makePartial();
    $request->setUserResolver(fn () => $this->user);
    $request->expects('validated')->andReturn(['name' => 'Nora', 'email' => $email]);
    $profile = new ProfileController;
    expect($profile->edit($request)->getData()['user'])->toBe($this->user)
        ->and($request->rules()['email'])->toContain('email')
        ->and($profile->update($request)->getTargetUrl())->toBe(route('profile.edit'))
        ->and($this->user->hasVerifiedEmail())->toBe($verified);
})->with([['new@example.org', false], ['nora@example.org', true]]);

test('the reset broker receives only the email and failures stay visible', function (string $status) {
    $body = ['email' => $this->user->email];
    Password::expects('sendResetLink')->with($body)->andReturn($status);
    (new PasswordResetLinkController)->store($this->form($body + ['ignored' => 'extra']));
    if ($status === Password::RESET_LINK_SENT) {
        expect(session('status'))->toBe(__($status));
    } else {
        expect(session('errors')->has('email'))->toBeTrue();
    }
})->with([Password::RESET_LINK_SENT, Password::INVALID_USER]);

test('resetting a password replaces both the password hash and remember token', function () {
    Event::fake([PasswordReset::class]);
    $body = [
        'email' => $this->user->email, 'token' => 'reset-fixture',
        'password' => 'a-new-password', 'password_confirmation' => 'a-new-password',
    ];
    $this->user->expects('save')->andReturnTrue();
    Password::expects('reset')->andReturnUsing(function ($credentials, $reset) use ($body) {
        $this->assertEquals($body, $credentials);
        $reset($this->user);

        return Password::PASSWORD_RESET;
    });
    $response = (new NewPasswordController)->store($this->form($body));
    expect($response->getTargetUrl())->toBe(route('login'))
        ->and(Hash::check($body['password'], $this->user->password))->toBeTrue()
        ->and($this->user->remember_token)->toHaveLength(60);
    Event::assertDispatched(PasswordReset::class);
});

test('a password change writes a hash after current password validation', function () {
    $this->user->password = Hash::make('old-password');
    Auth::setUser($this->user);
    $request = $this->form([
        'current_password' => 'old-password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ], $this->user);
    $this->user->expects('update')->with(Mockery::on(fn ($values) => Hash::check('new-password', $values['password'])))
        ->andReturnTrue();
    (new PasswordController)->update($request);
    expect(session('status'))->toBe('password-updated');
});

test('closing a local account requires the current password and ends the session', function () {
    $this->user->password = Hash::make('old-password');
    Auth::setUser($this->user);
    $request = $this->form(['password' => 'old-password'], $this->user);
    $id = $request->session()->getId();
    $this->user->expects('delete')->andReturnTrue();
    $result = (new ProfileController)->destroy($request);
    expect($result->getTargetUrl())->toBe(url('/'))
        ->and(Auth::guest())->toBeTrue()
        ->and($request->session()->getId())->not->toBe($id);
});
