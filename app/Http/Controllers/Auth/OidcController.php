<?php

namespace App\Http\Controllers\Auth;

use App\Auth\OidcAccount;
use App\Auth\OidcLogin;
use App\Auth\OidcLoginException;
use App\Filament\Pages\User\Profile;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\AbstractUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;
use UnexpectedValueException;

/**
 * OpenID Connect sign-in for both panels. Both use the "web" guard, so one sign-in covers both;
 * "?panel=admin" (the admin login's button) only decides where the user lands afterwards.
 * A URL stored by the auth middleware (url.intended, e.g. /oauth/authorize of an AI client)
 * wins over the panel.
 */
class OidcController
{
    private const INTENT = 'oidc.intent';

    private const PANEL = 'oidc.panel';

    /**
     * "?link=1" links the signed-in user (profile, after confirming the password), "?confirm=1"
     * confirms a linked user's sign-in before unlinking; otherwise a normal sign-in.
     */
    public function redirect(Request $request, OidcAccount $accounts): SymfonyRedirectResponse
    {
        abort_unless(config('login.oidc.enabled'), 404);

        $request->session()->forget([self::INTENT, self::PANEL]);

        /** @var User|null $user */
        $user = Auth::user();
        $intent = 'login';

        if ($user && $request->boolean('link')) {
            // Linking removes the password, so a session alone (e.g. an unlocked device) is not enough.
            if (! $accounts->pullPasswordConfirmation($user)) {
                return $this->failed(__('Please confirm your password first.'), 'link');
            }

            $intent = 'link';
        } elseif ($user && $request->boolean('confirm')) {
            $intent = 'confirm';
        }

        $request->session()->put(self::INTENT, $intent);
        $request->session()->put(self::PANEL, $request->query('panel') === 'admin' ? 'admin' : 'user');

        return $this->provider()->redirect();
    }

    public function callback(Request $request, OidcLogin $login, OidcAccount $accounts): RedirectResponse
    {
        abort_unless(config('login.oidc.enabled'), 404);

        /** @var User|null $current */
        $current = Auth::user();
        $intent = (string) $request->session()->pull(self::INTENT, 'login');
        $intent = $current ? $intent : 'login';
        $panel = $request->session()->pull(self::PANEL) === 'admin' ? 'admin' : 'user';

        try {
            $identity = $this->provider()->user();

            if (! $identity instanceof AbstractUser) {
                throw new UnexpectedValueException('Unexpected OIDC user.');
            }

            if ($intent === 'confirm' && $current) {
                $login->confirm($identity, $current);
                $accounts->rememberSignIn();

                // Opens the unlink form right away.
                return redirect()->to(Profile::getUrl(['action' => 'unlinkOidc'], panel: 'user'));
            }

            $user = $login->resolve($identity, $intent === 'link' ? $current : null);
        } catch (OidcLoginException $exception) {
            return $this->failed(__($exception->getMessage()), $intent, $panel);
        } catch (Throwable $exception) {
            Log::warning('OIDC login failed', ['exception' => $exception->getMessage()]);

            return $this->failed(__('The sign-in failed. Please try again.'), $intent, $panel);
        }

        // Remembered like the other Narrenhaus apps, otherwise the session ends after SESSION_LIFETIME idle minutes.
        // Also after linking: the remember token was rotated, this device gets the new one.
        Auth::guard('web')->login($user, remember: true);
        $request->session()->regenerate();
        $accounts->rememberSignIn();

        if ($intent === 'link') {
            Notification::make()->success()->title(__('The sign-in is linked to your account.'))->send();

            return redirect()->to(Profile::getUrl(panel: 'user'));
        }

        // Only admins get to the admin panel; everybody else lands in the user panel.
        $target = Filament::getPanel($panel);

        if (! $user->canAccessPanel($target)) {
            $target = Filament::getPanel('user');
        }

        return redirect()->intended($target->getUrl());
    }

    private function provider(): AbstractProvider
    {
        /** @var AbstractProvider $provider */
        $provider = Socialite::driver('oidc');

        $provider->redirectUrl(route('oidc.callback'));

        if (config('login.oidc.required_group')) {
            $provider->scopes(['groups']);
        }

        return $provider;
    }

    private function failed(string $message, string $intent, string $panel = 'user'): RedirectResponse
    {
        Notification::make()->danger()->title($message)->persistent()->send();

        return redirect()->to($intent === 'login'
            ? Filament::getPanel($panel)->getLoginUrl()
            : Profile::getUrl(panel: 'user'));
    }
}
