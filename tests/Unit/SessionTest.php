<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\UnitTestCase;

uses(UnitTestCase::class);

beforeEach(function () {
    $this->credentials = ['email' => 'Nora@example.org', 'password' => 'local-password'];
    $this->login = LoginRequest::create('/login', 'POST', $this->credentials);
    $this->login->setLaravelSession(session()->driver());
});

test('login requires a valid email and a password before authentication', function () {
    $rules = $this->login->rules();
    $errors = Validator::make(['email' => 'invalid'], $rules)->errors();
    expect($this->login->authorize())->toBeTrue()
        ->and($errors->has('email'))->toBeTrue()
        ->and($errors->has('password'))->toBeTrue()
        ->and($this->login->throttleKey())->toBe('nora@example.org|127.0.0.1');
});

test('five failed attempts block further authentication for the same email and IP', function () {
    Event::fake([Lockout::class]);
    Auth::shouldReceive('attempt')->with($this->credentials, false)->times(5)->andReturnFalse();

    for ($i = 0; $i < 6; $i++) {
        expect(fn () => $this->login->authenticate())->toThrow(ValidationException::class);
    }
    Event::assertDispatchedTimes(Lockout::class, 1);
    expect(RateLimiter::attempts($this->login->throttleKey()))->toBe(5);
});

test('a successful login resets the attempt count and regenerates the session', function () {
    RateLimiter::hit($this->login->throttleKey());
    Auth::expects('attempt')->with($this->credentials, false)->andReturnTrue();
    $id = $this->login->session()->getId();
    $response = (new AuthenticatedSessionController)->store($this->login);
    expect($response->getTargetUrl())->toBe(route('dashboard'))
        ->and($this->login->session()->getId())->not->toBe($id)
        ->and(RateLimiter::attempts($this->login->throttleKey()))->toBe(0);
});

test('logout discards the old session and rotates the CSRF token', function () {
    Auth::expects('guard')->with('web')->andReturnSelf();
    Auth::expects('logout');
    $request = $this->form();
    $request->session()->put('private', 'value');
    $request->session()->regenerateToken();
    $token = $request->session()->token();
    $result = (new AuthenticatedSessionController)->destroy($request);

    expect($result->getTargetUrl())->toBe(url('/'))
        ->and($request->session()->has('private'))->toBeFalse()
        ->and($request->session()->token())->not->toBe($token);
});

test('only a matching password marks a sensitive action as confirmed', function () {
    $user = new User($this->credentials);
    $request = $this->form(['password' => $this->credentials['password']], $user);
    Auth::shouldReceive('guard')->with('web')->twice()->andReturnSelf();
    Auth::shouldReceive('validate')->with($this->credentials)->twice()->andReturn(false, true);
    $controller = new ConfirmablePasswordController;
    expect(fn () => $controller->store($request))->toThrow(ValidationException::class);
    expect(session('auth.password_confirmed_at'))->toBeNull();
    expect($controller->store($request)->getTargetUrl())->toBe(route('dashboard'))
        ->and(session('auth.password_confirmed_at'))->toBeInt();
});

test('the guest middleware lets guests through and redirects signed-in users', function () {
    $middleware = new RedirectIfAuthenticated;
    $next = fn () => 'continue';
    expect($middleware->handle($this->form(), $next))->toBe('continue');
    Auth::setUser(new User);
    expect($middleware->handle($this->form(), $next, 'web')->getTargetUrl())->toBe(route('dashboard'));
});

test('unauthenticated JSON clients do not receive a login redirect', function (string $accept, bool $redirect) {
    $request = $this->form();
    $request->headers->set('Accept', $accept);
    try {
        app(Authenticate::class)->handle($request, fn () => $this->fail('Guest was admitted'));
        $this->fail('Missing authentication exception');
    } catch (AuthenticationException $exception) {
        expect($exception->redirectTo($request))->toBe($redirect ? route('login') : null);
    }
})->with([['text/html', true], ['application/json', false]]);
