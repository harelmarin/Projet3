<?php

test('every front URL serves the React application', function (string $url) {
    $this->get($url)
        ->assertOk()
        ->assertSee('<div id="app" data-base-path="/"></div>', false);
})->with(['/', '/login', '/dashboard', '/settings/profile', '/an/unknown/page']);

test('the reset link of the email opens the React page', function () {
    $url = route('password.reset', ['token' => 'abc123', 'email' => 'alice@example.com']);

    expect($url)->toEndWith('/reset-password/abc123?email=alice%40example.com');
    $this->get($url)->assertOk()->assertSee('id="app"', false);
});

test('API URLs are not served by the React application', function () {
    $this->getJson('/api/v1/unknown')
        ->assertNotFound()
        ->assertJsonPath('status', 'error');
});

test('an unauthenticated API call answers 401 even without the JSON Accept header', function () {
    $this->get('/api/v1/user')
        ->assertUnauthorized()
        ->assertJsonPath('status', 'error');
});
