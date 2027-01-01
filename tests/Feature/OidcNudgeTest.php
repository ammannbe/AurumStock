<?php

use App\Filament\Pages\User\Profile;
use App\Models\User;
use Illuminate\Support\Facades\App;
use Tests\TestCase;

/** @var TestCase $this */
beforeEach(function () {
    oidcEnable(['login.oidc.nudge' => true]);
});

it('shows unlinked users the banner with the link flow', function () {
    $this->actingAs(User::factory()->create())->get('/app/profile')
        ->assertOk()
        ->assertSee('data-oidc-nudge', false)
        ->assertSee('Link with Pocket ID')
        ->assertSee(e(Profile::getUrl(['action' => 'linkOidc'], panel: 'user')), false)
        ->assertSee(route('oidc.nudge.dismiss'), false);
});

it('translates the banner', function () {
    $this->actingAs(User::factory()->create(['preferred_locale' => 'de_CH']))->get('/app/profile')
        ->assertSee('Mit Pocket ID verknüpfen')
        ->assertSee('Jetzt verknüpfen');

    expect(App::getLocale())->toBe('de_CH');
});

it('does not show it to linked users', function () {
    $this->actingAs(User::factory()->linked()->create())->get('/app/profile')
        ->assertDontSee('data-oidc-nudge', false);
});

it('is off without the switch or the OIDC login', function () {
    $user = User::factory()->create();

    config(['login.oidc.nudge' => false]);
    $this->actingAs($user)->get('/app/profile')->assertDontSee('data-oidc-nudge', false);

    config(['login.oidc.nudge' => true, 'login.oidc.enabled' => false]);
    $this->actingAs($user)->get('/app/profile')->assertDontSee('data-oidc-nudge', false);
});

it('hides it for good after "Later" without nudge days', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('oidc.nudge.dismiss'))->assertRedirect();

    expect($user->refresh()->oidc_nudge_dismissed_at)->not->toBeNull();

    $this->travel(400)->days();
    $this->actingAs($user)->get('/app/profile')->assertDontSee('data-oidc-nudge', false);
});

it('comes back after the nudge days', function () {
    config(['login.oidc.nudge_days' => 30]);
    $user = User::factory()->create(['oidc_nudge_dismissed_at' => now()->subDays(10)]);

    $this->actingAs($user)->get('/app/profile')->assertDontSee('data-oidc-nudge', false);

    $this->travel(21)->days();
    $this->actingAs($user)->get('/app/profile')->assertSee('data-oidc-nudge', false);
});

it('needs a signed-in user to dismiss it', function () {
    $this->post(route('oidc.nudge.dismiss'))->assertRedirect('/app/login');
});
