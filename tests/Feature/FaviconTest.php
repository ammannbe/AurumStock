<?php

/** @var TestCase $this */

use Tests\TestCase;

test('the generated favicon files exist', function () {
    foreach (['favicon.ico', 'favicon.svg', 'favicon-96x96.png', 'apple-touch-icon.png', 'web-app-manifest-192x192.png', 'web-app-manifest-512x512.png', 'site.webmanifest'] as $file) {
        expect(public_path($file))->toBeFile();
    }

    expect(json_decode((string) file_get_contents(public_path('site.webmanifest')), true)['name'])->toBe('Aurum');
});

test('the login pages of both panels link the favicon set', function (string $url) {
    $this->get($url)
        ->assertOk()
        ->assertSee('/favicon-96x96.png?v=', false)
        ->assertSee('/apple-touch-icon.png?v=', false)
        ->assertSee('/site.webmanifest?v=', false);
})->with(['/app/login', '/admin/login']);

test('the authorisation page of AI clients uses the same favicon block', function () {
    expect((string) file_get_contents(resource_path('views/passport/authorize.blade.php')))
        ->toContain("@include('partials.favicon')");
});
