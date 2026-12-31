<?php

use App\Models\User;
use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

beforeEach(function () {
    config(['services.google.client_id' => 'chat-client', 'services.google.client_secret' => 'test-only']);
});

test('missing Google configuration does not disable normal login', function () {
    config(['services.google.client_id' => null]);
    $this->get('/login')->assertOk()->assertDontSee('Continue with Google');
    $this->get('/auth/google')->assertStatus(503);
    $this->postJson('/api/oauth/google')->assertStatus(503);
});

test('the browser flow uses Google, session state and a callback', function () {
    $response = $this->get('/auth/google')->assertRedirect()->assertSessionHas('state');
    $url = $response->headers->get('Location');
    expect(parse_url($url, PHP_URL_HOST))->toBe('accounts.google.com');
    parse_str(parse_url($url, PHP_URL_QUERY), $params);
    expect($params['state'])->toBe(session('state'))
        ->and($params['client_id'])->toBe('chat-client');
});

test('an incorrect OAuth state never signs in a user', function () {
    $this->withSession(['state' => 'original'])->get('/auth/google/callback?state=wrong&code=test')
        ->assertRedirect(route('login'))->assertSessionHasErrors('google');
    $this->assertGuest();
    $this->assertDatabaseCount('users', 0);
});

test('verified callback creates a browser session and returns to the room', function () {
    $profile = (new GoogleUser)->setRaw(['email_verified' => true])->map([
        'id' => 'google-123', 'name' => 'Alex', 'email' => 'alex@example.org',
    ]);
    Socialite::shouldReceive('driver')->with('google')->once()->andReturnSelf();
    Socialite::shouldReceive('user')->once()->andReturn($profile);
    $this->get('/auth/google/callback?code=test')->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs(User::sole());
    $this->assertDatabaseCount('personal_access_tokens', 0);
});

test('a rejected Google profile returns to login with a visible error', function () {
    $profile = (new GoogleUser)->setRaw(['email_verified' => false])->map([
        'id' => 'google-123', 'name' => 'Alex', 'email' => 'alex@example.org',
    ]);
    Socialite::shouldReceive('driver')->with('google')->once()->andReturnSelf();
    Socialite::shouldReceive('user')->once()->andReturn($profile);
    $this->get('/auth/google/callback?code=test')->assertRedirect(route('login'))->assertSessionHasErrors('google');
    $this->assertGuest();
    $this->assertDatabaseCount('users', 0);
});

test('an untrusted login payload cannot be used as an identity', function () {
    $this->postJson('/api/oauth/google', ['email' => 'alex@example.org'])->assertJsonValidationErrors('id_token');
    $this->postJson('/api/oauth/google', ['id_token' => 'not-a-token'])->assertUnprocessable();
    $this->assertDatabaseCount('users', 0);
});

// Exercise Socialite's actual ID-token verification with ephemeral test keys.
// No real user, Google account, private key file or outbound request is needed.
function googleFixture(array $overrides = []): string
{
    static $key;
    $key ??= openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
    $rsa = openssl_pkey_get_details($key)['rsa'];
    $jwks = ['keys' => [[
        'kty' => 'RSA', 'alg' => 'RS256', 'kid' => 'fixture', 'use' => 'sig',
        'n' => JWT::urlsafeB64Encode($rsa['n']), 'e' => JWT::urlsafeB64Encode($rsa['e']),
    ]]];
    $client = new Client(['handler' => new MockHandler([new Response(200, [], json_encode($jwks))])]);
    Socialite::driver('google')->setHttpClient($client);

    return JWT::encode($overrides + [
        'iss' => 'https://accounts.google.com', 'aud' => 'chat-client',
        'exp' => time() + 300, 'sub' => 'google-123', 'name' => 'Alex',
        'email' => 'alex@example.org', 'email_verified' => true,
    ], $key, 'RS256', 'fixture');
}

test('a verified Google ID token issues a revocable Sanctum token and reuses the same account', function () {
    $response = $this->postJson('/api/oauth/google', ['id_token' => googleFixture()])->assertOk()
        ->assertJsonPath('token_type', 'Bearer')->assertJsonMissingPath('user.google_id');
    $user = User::sole();
    expect($user->google_id)->toBe('google-123')->and($user->email_verified_at)->not->toBeNull();
    $this->postJson('/api/oauth/google', ['id_token' => googleFixture()])->assertOk()
        ->assertJsonPath('user.id', $user->id);
    $this->assertDatabaseCount('users', 1);
    $this->withToken($response->json('access_token'))->deleteJson('/api/token')->assertNoContent();
    $this->assertDatabaseCount('personal_access_tokens', 1);
    auth()->forgetGuards();
    $this->getJson('/api/messages')->assertUnauthorized();
});

test('incorrect Google claims do not create accounts', function (array $claims, int $status) {
    $this->postJson('/api/oauth/google', ['id_token' => googleFixture($claims)])->assertStatus($status);
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('personal_access_tokens', 0);
})->with([
    'wrong application' => [['aud' => 'different-client'], 401],
    'wrong issuer' => [['iss' => 'https://example.org'], 401],
    'expired token' => [['exp' => time() - 120], 401],
    'missing expiry' => [['exp' => null], 401],
    'unverified email' => [['email_verified' => false], 422],
    'missing subject' => [['sub' => null], 422],
]);

test('existing email by itself cannot link a Google identity to a local account', function () {
    $local = User::factory()->create(['email' => 'alex@example.org']);
    $this->postJson('/api/oauth/google', ['id_token' => googleFixture()])
        ->assertUnprocessable()->assertJsonValidationErrors('google');
    // A conflicting insert must not prevent further work in the transaction.
    expect($local->refresh()->google_id)->toBeNull();
    $this->assertDatabaseCount('personal_access_tokens', 0);
});
