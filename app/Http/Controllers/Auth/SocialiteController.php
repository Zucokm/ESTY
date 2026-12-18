<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;

class SocialiteController extends Controller
{
    private const ALLOWED_PROVIDERS = ['google', 'facebook'];

    public function redirect(string $provider)
    {
        abort_unless(in_array($provider, self::ALLOWED_PROVIDERS, true), 404);

        return Socialite::driver($provider)->redirect();
    }

    public function callback(string $provider)
    {
        abort_unless(in_array($provider, self::ALLOWED_PROVIDERS, true), 404);

        try {
            $socialUser = Socialite::driver($provider)->user();
            $email = $socialUser->getEmail();

            if (empty($email)) {
                return redirect()->route('login')->with('error', 'No email address was returned by ' . ucfirst($provider) . '.');
            }

            $providerColumn = $provider . '_id';
            $user = User::where('email', $email)->first();

            if ($user) {
                $updates = [];
                if (!$user->{$providerColumn}) {
                    $updates[$providerColumn] = $socialUser->getId();
                }
                if (!$user->avatar && $socialUser->getAvatar()) {
                    $updates['avatar'] = $socialUser->getAvatar();
                }
                if (!$user->email_verified_at) {
                    $updates['email_verified_at'] = now();
                }
                if (!empty($updates)) {
                    $user->update($updates);
                }
            } else {
                $user = User::create([
                    'name' => $socialUser->getName() ?? $socialUser->getNickname() ?? 'User',
                    'email' => $email,
                    $providerColumn => $socialUser->getId(),
                    'avatar' => $socialUser->getAvatar(),
                    'email_verified_at' => now(),
                    'password' => null,
                ]);
            }

            Auth::login($user);

            $defaultRoute = $user->role === 'admin' ? route('dashboard', absolute: false) : route('home', absolute: false);

            return redirect()->intended($defaultRoute);
        } catch (\Exception $e) {
            Log::warning('Socialite login failed', [
                'provider' => $provider,
                'error' => $e->getMessage(),
            ]);

            return redirect()->route('login')->with('error', 'Unable to login using ' . ucfirst($provider) . '. Please try again.');
        }
    }
}
