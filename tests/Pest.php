<?php

use App\Mcp\McpPermission;
use App\Models\McpGrant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery\MockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something(): void
{
    // ..
}

/**
 * Passport needs a key pair to issue tokens; generated once per test run.
 */
function usePassportTestKeys(): void
{
    static $keys = null;

    if ($keys === null) {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        assert($key !== false);
        openssl_pkey_export($key, $privateKey);
        $details = openssl_pkey_get_details($key);
        assert(is_array($details));
        $keys = ['private' => $privateKey, 'public' => $details['key']];
    }

    config(['passport.private_key' => $keys['private'], 'passport.public_key' => $keys['public']]);
}

function mcpClient(string $name = 'Claude Code'): Client
{
    return app(ClientRepository::class)
        ->createAuthorizationCodeGrantClient($name, ['http://localhost:33418/callback'], confidential: false);
}

/**
 * Connects an AI client for the user with the given permissions and acts as it (Passport token).
 *
 * @param  list<McpPermission>|null  $permissions  null = all permissions
 */
function mcpConnect(User $user, ?array $permissions = null): Client
{
    $client = mcpClient();

    McpGrant::query()->create([
        'user_id' => $user->id,
        'oauth_client_id' => $client->getKey(),
        'permissions' => array_map(
            fn (McpPermission $permission): string => $permission->value,
            $permissions ?? McpPermission::cases(),
        ),
    ]);

    Passport::actingAs($user, [Registrar::OAUTH_SCOPE], 'api', $client);

    return $client;
}

/*
| OpenID Connect login (port of RecipeManager's MocksOidcProvider): a Socialite mock, never a real provider.
| oidcReturns() sets the identity of the next callback; oidcCallback() does the same and returns the callback URL.
*/

/**
 * @param  array<string, mixed>  $config
 */
function oidcEnable(array $config = []): void
{
    config([
        'login.oidc.enabled' => true,
        'login.oidc.label' => 'Pocket ID',
        ...$config,
    ]);
}

/**
 * Identity "sub-123", holder@example.com, verified.
 *
 * @param  array<string, mixed>  $claims
 */
function oidcIdentity(array $claims = []): SocialiteUser
{
    $claims = [
        'sub' => 'sub-123',
        'email' => 'holder@example.com',
        'email_verified' => true,
        'name' => 'Gold Holder',
        ...$claims,
    ];

    return (new SocialiteUser)->setRaw($claims)->map([
        'id' => $claims['sub'],
        'email' => $claims['email'],
        'name' => $claims['name'],
        'nickname' => null,
    ]);
}

/**
 * One mock per test (the container is fresh per test). Without an identity, user() throws like a provider error.
 */
function oidcProvider(): MockInterface
{
    if (app()->bound('tests.oidc.provider')) {
        return app('tests.oidc.provider');
    }

    $provider = Mockery::mock(AbstractProvider::class);
    $provider->shouldReceive('redirectUrl')->andReturnSelf();
    $provider->shouldReceive('scopes')->andReturnSelf();
    $provider->shouldReceive('redirect')->andReturn(new SymfonyRedirectResponse('https://id.example.test/authorize'));
    $provider->shouldReceive('user')->andReturnUsing(fn () => app()->bound('tests.oidc.identity')
        ? app('tests.oidc.identity')
        : throw new RuntimeException('Invalid state.'));

    Socialite::shouldReceive('driver')->with('oidc')->andReturn($provider);
    app()->instance('tests.oidc.provider', $provider);

    return $provider;
}

/**
 * @param  array<string, mixed>  $claims
 */
function oidcReturns(array $claims = []): void
{
    oidcProvider();
    app()->instance('tests.oidc.identity', oidcIdentity($claims));
}

/**
 * @param  array<string, mixed>  $claims
 */
function oidcCallback(array $claims = []): string
{
    oidcReturns($claims);

    return route('oidc.callback');
}
