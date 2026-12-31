<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Models\User;
use App\Services\GoogleAccount;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as GoogleUser;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\UnitTestCase;

uses(UnitTestCase::class);

beforeEach(function () {
    config(['services.google.client_id' => 'local-client', 'services.google.client_secret' => 'test-only']);
    $this->controller = new GoogleController;
    $this->accounts = Mockery::mock(GoogleAccount::class);
    $this->identity = (new GoogleUser)->setRaw(['exp' => time() + 120]);
    $this->jwt = str_repeat('x', 100).'.payload.signature';
});

test('an incomplete or unverified identity never reaches persistence', function ($subject, $verified, $email) {
    $identity = (new GoogleUser)->setRaw(['email_verified' => $verified])
        ->map(['id' => $subject, 'email' => $email]);
    (new GoogleAccount(new User))->resolve($identity);
})->with([
    'absent subject' => [null, true, 'nora@example.org'],
    'unverified' => ['42', false, 'nora@example.org'],
    'malformed email' => ['42', true, 'not-an-email'],
])->throws(ValidationException::class);

test('the web login redirects to the configured provider and rejects an invalid state', function () {
    Socialite::shouldReceive('driver')->with('google')->twice()->andReturnSelf();
    Socialite::shouldReceive('redirect')->once()->andReturn(redirect()->away('https://accounts.google.com/'));
    Socialite::shouldReceive('user')->once()->andThrow(new InvalidStateException);
    $this->accounts->shouldNotReceive('resolve');
    expect($this->controller->redirect()->getTargetUrl())->toBe('https://accounts.google.com/');
    $response = $this->controller->callback($this->form(), $this->accounts);
    expect($response->getTargetUrl())->toBe(route('login'))
        ->and(session('errors')->has('google'))->toBeTrue();
});

test('the callback starts a session only for the resolved account', function () {
    Socialite::shouldReceive('driver')->with('google')->once()->andReturnSelf();
    Socialite::shouldReceive('user')->once()->andReturn($this->identity);
    $user = new User;
    $this->accounts->expects('resolve')->with($this->identity)->andReturn($user);
    Auth::expects('login')->with($user);
    $request = $this->form();
    $oldSession = $request->session()->getId();
    $response = $this->controller->callback($request, $this->accounts);
    expect($response->getTargetUrl())->toBe(route('dashboard'))
        ->and($request->session()->getId())->not->toBe($oldSession);
});

test('a failed provider check returns no credentials', function () {
    Socialite::shouldReceive('driver')->with('google')->once()->andReturnSelf();
    Socialite::shouldReceive('userFromToken')->with($this->jwt)->once()->andThrow(new Exception);
    $this->accounts->shouldNotReceive('resolve');
    $response = $this->controller->token($this->form(['id_token' => $this->jwt]), $this->accounts);
    expect($response->getStatusCode())->toBe(401)
        ->and($response->getData(true))->not->toHaveKey('access_token');
});

test('an API credential lasts one day and can be individually revoked', function () {
    $this->freezeTime();
    Socialite::shouldReceive('driver')->with('google')->once()->andReturnSelf();
    Socialite::shouldReceive('userFromToken')->with($this->jwt)->once()->andReturn($this->identity);
    $user = Mockery::mock(User::class)->makePartial();
    $token = Mockery::mock(PersonalAccessToken::class);
    $this->accounts->expects('resolve')->with($this->identity)->andReturn($user);
    $user->expects('createToken')->with('chat', ['*'], Mockery::on(fn ($expiry) => $expiry->equalTo(now()->addDay())))
        ->andReturn(new NewAccessToken($token, 'test-token'));
    $response = $this->controller->token($this->form(['id_token' => $this->jwt]), $this->accounts);
    expect($response->getData()->access_token)->toBe('test-token')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
    $token->expects('delete');
    $user->withAccessToken($token);
    expect($this->controller->revoke($this->form([], $user))->getStatusCode())->toBe(204);
});

test('a session cannot be revoked as a bearer token', function () {
    $this->controller->revoke($this->form([], new User));
})->throws(HttpException::class, 'Use web logout for a browser session.');

test('the provider subject takes precedence over a changed email address', function () {
    $known = new User(['email' => 'original@example.org']);
    $identity = (new GoogleUser)->setRaw(['email_verified' => true])
        ->map(['id' => 'subject-7', 'email' => 'different@example.org']);
    $users = Mockery::mock(User::class)->makePartial();
    $lookup = Mockery::mock(Builder::class);
    $users->expects('newQuery')->andReturn($lookup);
    $lookup->expects('firstWhere')->with('google_id', 'subject-7')->andReturn($known);
    $users->shouldNotReceive('newInstance');

    expect((new GoogleAccount($users))->resolve($identity))->toBe($known)
        ->and($known->email)->toBe('original@example.org');
});

test('first sign-in creates a verified account with a fallback name inside a transaction', function () {
    $identity = (new GoogleUser)->setRaw(['email_verified' => true])
        ->map(['id' => 'subject-7', 'email' => 'nora@example.org']);
    $users = Mockery::mock(User::class)->makePartial();
    $lookup = Mockery::mock(Builder::class);
    $users->expects('newQuery')->andReturn($lookup);
    $lookup->expects('firstWhere')->with('google_id', 'subject-7')->andReturnNull();

    $new = Mockery::mock(User::class)->makePartial();
    $users->expects('newInstance')->andReturnUsing(fn ($data) => $new->fill($data));
    $connection = Mockery::mock(Connection::class);
    $connection->expects('transaction')->andReturnUsing(fn ($save) => $save());
    $new->allows('getConnection')->andReturn($connection);
    $new->setDateFormat('Y-m-d H:i:s');
    $new->expects('save')->andReturnTrue();

    $account = (new GoogleAccount($users))->resolve($identity);
    expect($account->name)->toBe('nora')
        ->and($account->email)->toBe('nora@example.org')
        ->and($account->google_id)->toBe('subject-7')
        ->and($account->hasVerifiedEmail())->toBeTrue()
        ->and($account->toArray())->not->toHaveKeys(['password', 'google_id']);
});

test('account conflicts return to login without opening a session', function () {
    Socialite::shouldReceive('driver')->with('google')->once()->andReturnSelf();
    Socialite::shouldReceive('user')->once()->andReturn($this->identity);
    $this->accounts->expects('resolve')->andThrow(ValidationException::withMessages(['google' => 'Conflict']));
    Auth::shouldReceive('login')->never();
    $result = $this->controller->callback($this->form(), $this->accounts);
    expect($result->getTargetUrl())->toBe(route('login'))
        ->and(session('errors')->first('google'))->toBe('Conflict');
});
