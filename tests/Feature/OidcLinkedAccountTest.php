<?php

use App\Auth\OidcAccount;
use App\Filament\Auth\Login;
use App\Filament\Pages\User\ChangePassword;
use App\Filament\Pages\User\Profile;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/** @var TestCase $this */
beforeEach(function () {
    oidcEnable();
    Filament::setCurrentPanel(Filament::getPanel('user'));
});

it('removes the local login when the first OIDC sign-in links the account', function () {
    $user = User::factory()->create(['email' => 'holder@example.com']);
    $oldRememberToken = $user->remember_token;
    DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => 'x', 'created_at' => now()]);

    $this->get(oidcCallback())->assertRedirect();

    $user->refresh();
    expect($user->password)->toBeNull()
        ->and($user->remember_token)->not->toBe($oldRememberToken)
        ->and(DB::table('password_reset_tokens')->where('email', $user->email)->exists())->toBeFalse();
});

it('ends the other sessions of a linked account', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    app(OidcAccount::class)->link($user, 'sub-123');

    expect(DB::table('sessions')->where('id', 'other-device')->exists())->toBeFalse();
});

it('links the sign-in from the profile after confirming the password', function () {
    $user = User::factory()->create(['email' => 'local@example.com']);

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->callAction('linkOidc', ['currentPassword' => 'wrong'])
        ->assertHasActionErrors(['currentPassword']);

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->callAction('linkOidc', ['currentPassword' => 'password'])
        ->assertRedirect(route('oidc.redirect', ['link' => 1]));

    oidcReturns(['email' => 'other@example.com']);
    $this->get(route('oidc.redirect', ['link' => 1]))->assertRedirect('https://id.example.test/authorize');
    $this->get(route('oidc.callback'))->assertRedirect(Profile::getUrl(panel: 'user'));

    $user->refresh();
    expect($user->oidc_sub)->toBe('sub-123')
        ->and($user->password)->toBeNull()
        ->and($user->email)->toBe('local@example.com');
    $this->assertAuthenticatedAs($user);
});

it('does not link from the profile without the password confirmation', function () {
    $user = User::factory()->create();
    oidcReturns();

    $this->actingAs($user)->get(route('oidc.redirect', ['link' => 1]))->assertRedirect(Profile::getUrl(panel: 'user'));
    $this->get(route('oidc.callback'));

    expect($user->refresh()->oidc_sub)->toBeNull();
});

it('does not link a sign-in that belongs to another account', function () {
    User::factory()->linked('sub-123')->create();
    $user = User::factory()->create();
    app(OidcAccount::class)->rememberPasswordConfirmation();
    oidcReturns();

    $this->actingAs($user)->get(route('oidc.redirect', ['link' => 1]));
    $this->get(route('oidc.callback'))->assertRedirect(Profile::getUrl(panel: 'user'));

    expect($user->refresh()->oidc_sub)->toBeNull()
        ->and($user->password)->not->toBeNull();
});

it('tells a linked account to sign in with the provider instead of a password', function () {
    User::factory()->linked()->create(['email' => 'linked@example.com']);

    $component = Livewire::test(Login::class)
        ->set('data.email', 'linked@example.com')
        ->set('data.password', 'password')
        ->call('authenticate')
        ->assertHasErrors(['data.email']);

    expect($component->errors()->first('data.email'))->toBe(OidcAccount::message());
    $this->assertGuest();
});

it('does not sign in a linked account with a password left on it', function () {
    $user = User::factory()->linked()->create(['email' => 'linked@example.com']);
    // Bypasses the model guard, like a manual database change.
    DB::table('users')->where('id', $user->id)->update(['password' => Hash::make('password')]);

    Livewire::test(Login::class)
        ->set('data.email', 'linked@example.com')
        ->set('data.password', 'password')
        ->call('authenticate')
        ->assertHasErrors(['data.email']);

    $this->assertGuest();
});

it('keeps the usual message for other failed logins', function () {
    User::factory()->create(['email' => 'local@example.com']);

    $component = Livewire::test(Login::class)
        ->set('data.email', 'local@example.com')
        ->set('data.password', 'wrong')
        ->call('authenticate')
        ->assertHasErrors(['data.email']);

    expect($component->errors()->first('data.email'))->toBe(__('filament-panels::auth/pages/login.messages.failed'));
});

it('refuses a password on a linked account in the model', function () {
    $user = User::factory()->linked()->create();

    expect(fn () => $user->update(['password' => 'secret-password']))->toThrow(LogicException::class);
});

it('shows a linked account as connected, without password fields', function () {
    $user = User::factory()->linked()->create();

    $this->actingAs($user)->get('/app/profile')
        ->assertOk()
        ->assertSee('Connected with Pocket ID')
        ->assertSee('Unlink from Pocket ID')
        ->assertDontSee('Link Pocket ID');

    $this->get(ChangePassword::getUrl(panel: 'user'))->assertForbidden();

    // The e-mail is read-only: saving the profile keeps it.
    Livewire::actingAs($user)
        ->test(Profile::class)
        ->set('data.email', 'changed@example.com')
        ->set('data.name', 'New Name')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->refresh()->email)->not->toBe('changed@example.com')
        ->and($user->name)->toBe('New Name');
});

it('keeps the password fields and offers linking for unlinked accounts', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/app/profile')
        ->assertOk()
        ->assertSee('Link Pocket ID')
        ->assertDontSee('Connected with Pocket ID');

    $this->get(ChangePassword::getUrl(panel: 'user'))->assertOk();
});

it('offers neither link nor unlink while the OIDC login is off', function () {
    config(['login.oidc.enabled' => false]);

    $this->actingAs(User::factory()->create())->get('/app/profile')->assertDontSee('Link Pocket ID');
    $this->actingAs(User::factory()->linked()->create())->get('/app/profile')->assertDontSee('Unlink from Pocket ID');
});

it('needs a recent OIDC sign-in before unlinking', function () {
    $user = User::factory()->linked('sub-123')->create();

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->callAction('unlinkOidc')
        ->assertRedirect(route('oidc.redirect', ['confirm' => 1]));

    expect($user->refresh()->oidc_sub)->toBe('sub-123');

    oidcReturns();
    $this->actingAs($user)->get(route('oidc.redirect', ['confirm' => 1]));
    $this->get(route('oidc.callback'))->assertRedirect(Profile::getUrl(['action' => 'unlinkOidc'], panel: 'user'));

    expect(app(OidcAccount::class)->hasRecentSignIn())->toBeTrue();
});

it('refuses the confirmation with another sign-in', function () {
    $user = User::factory()->linked('sub-123')->create();
    oidcReturns(['sub' => 'sub-other']);

    $this->actingAs($user)->get(route('oidc.redirect', ['confirm' => 1]));
    $this->get(route('oidc.callback'))->assertRedirect(Profile::getUrl(panel: 'user'));

    expect(app(OidcAccount::class)->hasRecentSignIn())->toBeFalse();
});

it('unlinks with a valid new password, then the local login works', function () {
    $user = User::factory()->linked('sub-123')->create(['email' => 'linked@example.com']);
    app(OidcAccount::class)->rememberSignIn();

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->callAction('unlinkOidc', ['password' => 'short', 'passwordConfirmation' => 'short'])
        ->assertHasActionErrors(['password']);

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->callAction('unlinkOidc', ['password' => 'a-new-password', 'passwordConfirmation' => 'a-new-password'])
        ->assertHasNoActionErrors();

    $user->refresh();
    expect($user->oidc_sub)->toBeNull()
        ->and(Hash::check('a-new-password', (string) $user->password))->toBeTrue();

    auth()->logout();

    Livewire::test(Login::class)
        ->set('data.email', 'linked@example.com')
        ->set('data.password', 'a-new-password')
        ->call('authenticate')
        ->assertHasNoErrors();

    $this->assertAuthenticatedAs($user);
});

it('unlinks accounts on the command line with a new password', function () {
    $user = User::factory()->linked()->create(['email' => 'linked@example.com']);
    $other = User::factory()->linked()->create();

    $this->artisan('users:unlink-oidc', ['emails' => ['linked@example.com']])
        ->expectsQuestion('New password for linked@example.com', 'short')
        ->expectsQuestion('Repeat the password', 'short')
        ->expectsQuestion('New password for linked@example.com', 'a-new-password')
        ->expectsQuestion('Repeat the password', 'a-new-password')
        ->assertSuccessful();

    expect($user->refresh()->oidc_sub)->toBeNull()
        ->and(Hash::check('a-new-password', (string) $user->password))->toBeTrue()
        ->and($other->refresh()->oidc_sub)->not->toBeNull();

    $this->artisan('users:unlink-oidc')->assertFailed();
});
