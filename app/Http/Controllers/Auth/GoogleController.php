<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\GoogleAccount;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse;

class GoogleController extends Controller
{
    public function redirect(): RedirectResponse
    {
        $this->requireConfiguration();

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request, GoogleAccount $accounts): RedirectResponse
    {
        $this->requireConfiguration();
        try {
            // Keep Socialite's session state check enabled for the browser flow.
            $identity = Socialite::driver('google')->user();
        } catch (Exception $exception) {
            return redirect()->route('login')->withErrors(['google' => 'Google sign-in failed. Please try again.']);
        }

        try {
            Auth::login($accounts->resolve($identity));
        } catch (ValidationException $exception) {
            return redirect()->route('login')->withErrors($exception->errors());
        }

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function token(Request $request, GoogleAccount $accounts): JsonResponse
    {
        $this->requireConfiguration();
        // Accept only ID tokens, never an arbitrary OAuth access token or email.
        $data = $request->validate([
            'id_token' => ['bail', 'required', 'string', 'min:101', 'max:8192', 'regex:/^[\w-]+\.[\w-]+\.[\w-]+$/D'],
        ]);

        try {
            // GoogleProvider validates the signed JWT against Google's keys, issuer and client ID.
            $identity = Socialite::driver('google')->userFromToken($data['id_token']);
        } catch (Exception $exception) {
            return response()->json(['message' => 'Invalid Google ID token.'], 401);
        }

        $claims = $identity->getRaw();
        abort_unless(is_int($claims['exp'] ?? null) && $claims['exp'] > time(), 401);

        $user = $accounts->resolve($identity);
        $expires = now()->addDay();
        $token = $user->createToken('chat', ['*'], $expires);

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $token->plainTextToken,
            'expires_at' => $expires,
            'user' => $user->only('id', 'name'),
        ])->header('Cache-Control', 'no-store');
    }

    public function revoke(Request $request): Response
    {
        $token = $request->user()->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken, 403, 'Use web logout for a browser session.');
        $token->delete();

        return response()->noContent();
    }

    private function requireConfiguration(): void
    {
        abort_unless(config('services.google.client_id') && config('services.google.client_secret'),
            503, 'Google sign-in is not configured.');
    }
}
