<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function tokenCookieFor(User $user): string
{
    $token = auth('api')->login($user);
    auth('api')->forgetUser();

    return $token;
}

test('login puts the token in an HttpOnly SameSite strict cookie', function () {
    $user = User::factory()->create();

    $response = $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password']);

    $response->assertOk()->assertPlainCookie('token', $response->json('data.token'));
    $cookie = $response->getCookie('token', false);
    expect($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('strict');
});

test('register puts the token in the cookie', function () {
    $response = $this->postJson('/api/v1/register', [
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertCreated()->assertPlainCookie('token', $response->json('data.token'));
});

test('the cookie alone authenticates the user', function () {
    $user = User::factory()->create();

    $this->withUnencryptedCookie('token', tokenCookieFor($user))
        ->getJson('/api/v1/user')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id);
});

test('logout expires the cookie and revokes its token', function () {
    $token = tokenCookieFor(User::factory()->create());

    $this->withUnencryptedCookie('token', $token)
        ->postJson('/api/v1/logout')
        ->assertOk()
        ->assertCookieExpired('token');

    auth('api')->forgetUser();

    $this->withUnencryptedCookie('token', $token)
        ->getJson('/api/v1/user')
        ->assertUnauthorized();
});

test('deleting the account expires the cookie', function () {
    $token = tokenCookieFor(User::factory()->create());

    $this->withUnencryptedCookie('token', $token)
        ->deleteJson('/api/v1/user', ['password' => 'password'])
        ->assertOk()
        ->assertCookieExpired('token');
});
