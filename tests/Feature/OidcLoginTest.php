<?php

use App\Auth\OidcClaims;
use App\Enums\Currency;
use App\Filament\Auth\Login;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Server\Registrar;
use Livewire\Livewire;
use SocialiteProviders\OIDC\InvalidTokenException;
use Tests\TestCase;

/** @var TestCase $this */
beforeEach(function () {
    oidcEnable();
});

it('hides the routes and the button while the OIDC login is disabled', function () {
    config(['login.oidc.enabled' => false]);

    $this->get(route('oidc.redirect'))->assertNotFound();
    $this->get(route('oidc.callback'))->assertNotFound();
    $this->get('/app/login')->assertOk()->assertDontSee('data-oidc-login', false);
});

it('sends the redirect to the provider', function () {
    oidcProvider();

    $this->get(route('oidc.redirect'))->assertRedirect('https://id.example.test/authorize');
});

it('signs in a linked user into the user panel', function () {
    $user = User::factory()->linked('sub-123')->create();

    $response = $this->get(oidcCallback());

    $response->assertRedirect(Filament::getPanel('user')->getUrl());
    $this->assertAuthenticatedAs($user);
});

it('links a local account by a verified e-mail address and removes its password', function () {
    $user = User::factory()->create(['email' => 'Holder@Example.com']);

    $this->get(oidcCallback())->assertRedirect();

    $user->refresh();
    $this->assertAuthenticatedAs($user);
    expect($user->oidc_sub)->toBe('sub-123')
        ->and($user->password)->toBeNull();
});

it('refuses an e-mail address the provider has not verified', function () {
    $user = User::factory()->create(['email' => 'holder@example.com']);

    $this->get(oidcCallback(['email_verified' => false]))->assertRedirect('/app/login');

    $this->assertGuest();
    expect($user->refresh()->oidc_sub)->toBeNull()
        ->and($user->password)->not->toBeNull();
});

it('does not take over an account linked to another sign-in', function () {
    $user = User::factory()->linked('sub-other')->create(['email' => 'holder@example.com']);

    $this->get(oidcCallback())->assertRedirect('/app/login');

    $this->assertGuest();
    expect($user->refresh()->oidc_sub)->toBe('sub-other');
});

it('creates a member account with valid defaults for an unknown user', function () {
    $this->get(oidcCallback())->assertRedirect();

    $user = User::query()->where('email', 'holder@example.com')->sole();

    $this->assertAuthenticatedAs($user);
    expect($user->name)->toBe('Gold Holder')
        ->and($user->oidc_sub)->toBe('sub-123')
        ->and($user->password)->toBeNull()
        ->and($user->is_admin)->toBeFalse()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->preferred_currency)->toBe(Currency::USD)
        ->and(filled($user->preferred_locale))->toBeTrue()
        ->and($user->two_factor_enabled)->toBeFalse()
        ->and($user->passkey_enabled)->toBeFalse();

    $this->get('/admin')->assertForbidden();
});

it('creates no account while the OIDC registration is off', function () {
    config(['login.oidc.registration' => false]);

    $this->get(oidcCallback())->assertRedirect('/app/login');

    $this->assertGuest();
    expect(User::query()->count())->toBe(0);
});

it('needs the required group', function () {
    config(['login.oidc.required_group' => 'aurum']);

    $this->get(oidcCallback(['groups' => ['other']]))->assertRedirect('/app/login');
    $this->assertGuest();
    expect(User::query()->count())->toBe(0);

    $this->get(oidcCallback(['groups' => ['aurum']]))->assertRedirect();
    $this->assertAuthenticated();
});

it('also refuses a linked user without the required group', function () {
    config(['login.oidc.required_group' => 'aurum']);
    User::factory()->linked('sub-123')->create();

    $this->get(oidcCallback(['groups' => []]))->assertRedirect('/app/login');

    $this->assertGuest();
});

it('does not sign in on provider errors', function () {
    // Without an identity the mock throws, like a provider error (e.g. invalid state).
    oidcProvider();

    $this->get(route('oidc.callback'))->assertRedirect('/app/login');

    $this->assertGuest();
});

it('checks issuer, audience and expiry of the ID token', function () {
    $valid = (object) ['iss' => 'https://id.example.test/', 'aud' => 'aurum', 'exp' => now()->addMinute()->getTimestamp()];

    OidcClaims::assertValid($valid, 'https://id.example.test', 'aurum');

    expect(fn () => OidcClaims::assertValid((object) [...(array) $valid, 'iss' => 'https://evil.test'], 'https://id.example.test', 'aurum'))
        ->toThrow(InvalidTokenException::class)
        ->and(fn () => OidcClaims::assertValid((object) [...(array) $valid, 'aud' => 'other'], 'https://id.example.test', 'aurum'))
        ->toThrow(InvalidTokenException::class)
        ->and(fn () => OidcClaims::assertValid((object) [...(array) $valid, 'exp' => now()->subMinute()->getTimestamp()], 'https://id.example.test', 'aurum'))
        ->toThrow(InvalidTokenException::class);
});

it('shows the button on the login pages of both panels', function () {
    $this->get('/app/login')
        ->assertOk()
        ->assertSee('Sign in with Pocket ID')
        ->assertSee(route('oidc.redirect'), false)
        ->assertSee('for="form.password"', false);

    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('Sign in with Pocket ID')
        ->assertSee(route('oidc.redirect', ['panel' => 'admin']), false);
});

it('leads the user panel button to the entry URL, the admin panel button never', function () {
    config(['login.oidc.entry_url' => 'https://accounts.example.test/services/aurum/open']);

    $this->get('/app/login')->assertSee('https://accounts.example.test/services/aurum/open', false);
    $this->get('/admin/login')
        ->assertDontSee('https://accounts.example.test/services/aurum/open', false)
        ->assertSee(route('oidc.redirect', ['panel' => 'admin']), false);
});

it('offers the provider sign-up if configured', function () {
    config(['login.oidc.signup_url' => 'https://accounts.example.test/register']);

    $this->get('/app/login')->assertSee('No Pocket ID account yet?')->assertSee('https://accounts.example.test/register', false);
});

it('brings admins back to the admin panel and everybody else to the user panel', function () {
    $admin = User::factory()->linked('sub-123')->create(['is_admin' => true]);
    oidcReturns();

    $this->get(route('oidc.redirect', ['panel' => 'admin']));
    $response = $this->get(route('oidc.callback'));

    $this->assertAuthenticatedAs($admin);
    expect((string) $response->headers->get('Location'))->toContain('/admin');

    Auth::logout();
    $admin->forceFill(['is_admin' => false])->save();

    $this->get(route('oidc.redirect', ['panel' => 'admin']));
    $response = $this->get(route('oidc.callback'));

    expect((string) $response->headers->get('Location'))->toBe(Filament::getPanel('user')->getUrl());
});

it('brings a guest back to the AI client approval after the OIDC sign-in', function () {
    User::factory()->linked('sub-123')->create();

    $authorize = route('passport.authorizations.authorize', [
        'client_id' => (string) mcpClient()->getKey(),
        'redirect_uri' => 'http://localhost:33418/callback',
        'response_type' => 'code',
        'scope' => Registrar::OAUTH_SCOPE,
        'state' => 'xyz',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', str_repeat('v', 64), true)), '+/', '-_'), '='),
        'code_challenge_method' => 'S256',
    ]);

    $this->get($authorize)->assertRedirect('/app/login');

    $location = (string) $this->get(oidcCallback())->headers->get('Location');

    expect($location)->toStartWith(route('passport.authorizations.authorize').'?');
    $this->get($location)->assertOk()->assertSee(route('mcp.authorize.approve'), false);
});

it('lets users without password use the panels', function () {
    $user = User::factory()->linked()->create();

    $this->actingAs($user)->get('/app/profile')->assertOk();
});

it('hides the password form without the local login, ?local=1 shows it', function () {
    config(['login.local.enabled' => false]);

    $this->get('/app/login')
        ->assertOk()
        ->assertSee('Sign in with Pocket ID')
        ->assertDontSee('for="form.password"', false);

    $this->get('/app/login?local=1')->assertSee('for="form.password"', false);
    $this->get('/admin/login?local=1')->assertSee('for="form.password"', false);
});

it('allows password logins for admins only without the local login', function () {
    config(['login.local.enabled' => false]);
    Filament::setCurrentPanel(Filament::getPanel('user'));

    $user = User::factory()->create(['email' => 'member@example.com']);
    User::factory()->create(['email' => 'admin@example.com', 'is_admin' => true]);

    Livewire::withQueryParams(['local' => 1])
        ->test(Login::class)
        ->set('data.email', $user->email)
        ->set('data.password', 'password')
        ->call('authenticate')
        ->assertHasErrors(['data.email']);

    $this->assertGuest();

    Livewire::withQueryParams(['local' => 1])
        ->test(Login::class)
        ->set('data.email', 'admin@example.com')
        ->set('data.password', 'password')
        ->call('authenticate')
        ->assertHasNoErrors();

    $this->assertAuthenticated();
});

it('keeps the local login for unlinked accounts', function () {
    Filament::setCurrentPanel(Filament::getPanel('user'));
    $user = User::factory()->create();

    Livewire::test(Login::class)
        ->set('data.email', $user->email)
        ->set('data.password', 'password')
        ->call('authenticate')
        ->assertHasNoErrors();

    $this->assertAuthenticatedAs($user);
});

it('takes the label from the application name of Pocket ID', function () {
    config(['login.oidc.label' => null, 'services.oidc.base_url' => 'https://id.example.test']);
    Cache::forget('oidc.label');
    Http::fake(['id.example.test/api/application-configuration' => Http::response([
        ['key' => 'appName', 'value' => 'Narrenhaus ID'],
    ])]);

    $this->get('/app/login')->assertSee('Sign in with Narrenhaus ID');
});

it('falls back to SSO when the provider publishes no name', function () {
    config(['login.oidc.label' => null, 'services.oidc.base_url' => 'https://id.example.test']);
    Cache::forget('oidc.label');
    Http::fake(['*' => Http::response([], 404)]);

    $this->get('/app/login')->assertSee('Sign in with SSO');
});
