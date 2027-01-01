<?php

use App\Auth\OidcAccount;
use App\Auth\OidcAvatar;
use App\Auth\OidcLogin;
use App\Filament\Pages\User\Profile;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\TestCase;

/*
| Profile picture from the OIDC provider's `picture` claim (App\Auth\OidcAvatar, users.avatar_url).
*/

const OIDC_PICTURE = 'https://login.example.com/api/users/sub-123/profile-picture.png';

/** @var TestCase $this */
beforeEach(function () {
    oidcEnable([
        'services.oidc.base_url' => 'https://login.example.com',
        'login.oidc.registration' => true,
        'login.oidc.required_group' => null,
    ]);
    Filament::setCurrentPanel(Filament::getPanel('user'));
});

function resolveAvatar(mixed $picture, ?User $linkTo = null): User
{
    $claims = $picture === false ? [] : ['picture' => $picture];

    return app(OidcLogin::class)->resolve(oidcIdentity($claims), $linkTo);
}

function storedUser(User $user): User
{
    return User::query()->findOrFail($user->id);
}

it('stores the picture on sign-in', function () {
    $this->get(oidcCallback(['picture' => OIDC_PICTURE]))->assertRedirect();

    $user = User::query()->where('oidc_sub', 'sub-123')->firstOrFail();
    expect($user->avatar_url)->toBe(OIDC_PICTURE)
        ->and($user->avatarUrl())->toBe(OIDC_PICTURE)
        ->and($user->getFilamentAvatarUrl())->toBe(OIDC_PICTURE);
});

it('stores the picture when linking from the profile', function () {
    $user = User::factory()->create(['email' => 'local@example.com']);
    app(OidcAccount::class)->rememberPasswordConfirmation();
    oidcReturns(['email' => 'other@example.com', 'picture' => OIDC_PICTURE]);

    $this->actingAs($user)->get(route('oidc.redirect', ['link' => 1]));
    $this->get(route('oidc.callback'))->assertRedirect(Profile::getUrl(panel: 'user'));

    $user->refresh();
    expect($user->oidc_sub)->toBe('sub-123')
        ->and($user->avatar_url)->toBe(OIDC_PICTURE);
});

it('stores the picture when linking by e-mail', function () {
    $user = User::factory()->create(['email' => 'holder@example.com']);

    resolveAvatar(OIDC_PICTURE);

    expect(storedUser($user)->avatar_url)->toBe(OIDC_PICTURE);
});

it('refreshes and clears the picture on the next sign-ins', function () {
    $user = User::factory()->linked('sub-123')->create();

    resolveAvatar(OIDC_PICTURE);
    expect(storedUser($user)->avatar_url)->toBe(OIDC_PICTURE);

    resolveAvatar(OIDC_PICTURE.'?v=2');
    expect(storedUser($user)->avatar_url)->toBe(OIDC_PICTURE.'?v=2');

    // The person removed the picture: the claim is missing or empty.
    resolveAvatar(false);
    expect(storedUser($user)->avatar_url)->toBeNull();

    resolveAvatar(OIDC_PICTURE);
    resolveAvatar('');
    expect(storedUser($user)->avatar_url)->toBeNull();
});

it('ignores pictures outside the issuer host', function (mixed $picture) {
    $user = User::factory()->linked('sub-123')->create();

    resolveAvatar(OIDC_PICTURE);
    resolveAvatar($picture);

    expect(storedUser($user)->avatar_url)->toBeNull();
})->with([
    'foreign host' => 'https://evil.example.net/profile-picture.png',
    'look-alike host' => 'https://login.example.com.evil.net/p.png',
    'credentials' => 'https://user:pass@login.example.com/p.png',
    'http' => 'http://login.example.com/api/users/sub-123/profile-picture.png',
    'javascript' => 'javascript:alert(1)',
    'data' => 'data:image/png;base64,AAAA',
    'protocol-relative' => '//login.example.com/p.png',
    'line break' => "https://login.example.com/p\n.png",
    'oversized' => 'https://login.example.com/'.str_repeat('a', OidcAvatar::MAX_LENGTH),
    'array' => [['https://login.example.com/p.png']],
    'integer' => 42,
]);

it('compares the host case-insensitively', function () {
    expect(OidcAvatar::accept('https://LOGIN.example.com/p.png'))->toBe('https://LOGIN.example.com/p.png');
});

it('accepts no picture without a configured issuer', function () {
    config(['services.oidc.base_url' => null]);

    expect(OidcAvatar::accept(OIDC_PICTURE))->toBeNull();
});

it('clears the picture on unlink', function () {
    $user = User::factory()->linked()->create();
    $user->forceFill(['avatar_url' => OIDC_PICTURE])->save();

    app(OidcAccount::class)->unlink($user, 'new-secret-password');

    expect(storedUser($user)->avatar_url)->toBeNull();
});

it('gives a user without SSO no picture', function () {
    $user = User::factory()->create();

    expect($user->avatarUrl())->toBeNull()
        ->and($user->getFilamentAvatarUrl())->toBeNull();

    // Even a leftover value is not shown for an unlinked account.
    $user->forceFill(['avatar_url' => OIDC_PICTURE])->save();
    expect(storedUser($user)->avatarUrl())->toBeNull();
});

it('does not let forms set the picture', function () {
    $user = User::factory()->linked()->create();

    $user->update(['avatar_url' => OIDC_PICTURE]);

    expect(storedUser($user)->avatar_url)->toBeNull()
        ->and(storedUser($user)->toArray())->not->toHaveKey('avatar_url');
});

it('shows the picture with a fallback in the user menu of both panels', function (string $url) {
    $user = User::factory()->linked()->create(['is_admin' => true]);
    $user->forceFill(['avatar_url' => OIDC_PICTURE])->save();

    $this->actingAs($user)->followingRedirects()->get($url)
        ->assertOk()
        ->assertSee('src="'.OIDC_PICTURE.'"', false)
        ->assertSee('referrerpolicy="no-referrer"', false)
        ->assertSee('loading="lazy"', false)
        ->assertSee('alt=""', false)
        ->assertSee('onerror="this.onerror=null;this.src=', false);
})->with(['user panel' => '/app', 'admin panel' => '/admin']);

it('shows the initials without a picture', function () {
    $this->actingAs(User::factory()->linked()->create())->followingRedirects()->get('/app')
        ->assertOk()
        ->assertSee('fi-user-avatar', false)
        ->assertDontSee('onerror=', false);
});

it('shows the picture on the profile page with where to change it', function () {
    $user = User::factory()->linked()->create();
    $user->forceFill(['avatar_url' => OIDC_PICTURE])->save();

    Livewire::actingAs($user)->test(Profile::class)
        ->assertSeeHtml('data-profile-avatar')
        ->assertSeeHtml('src="'.OIDC_PICTURE.'"')
        ->assertSee('Profile picture')
        ->assertSee('You change it in the AccountManager.');
});

it('shows the initials on the profile page of a linked account without a picture', function () {
    Livewire::actingAs(User::factory()->linked()->create())->test(Profile::class)
        ->assertSeeHtml('data-profile-avatar')
        ->assertSee('You can add one in the AccountManager.')
        ->assertDontSeeHtml('onerror=');
});

it('shows no picture on the profile page of a local account', function () {
    Livewire::actingAs(User::factory()->create())->test(Profile::class)
        ->assertDontSeeHtml('data-profile-avatar');
});
