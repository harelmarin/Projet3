<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('login returns a token and the user without the password', function () {
    $user = User::factory()->create();

    $response = $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password']);

    $response->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('message', 'Logged in.')
        ->assertJsonPath('data.user', ['id' => $user->id, 'name' => $user->name, 'email' => $user->email])
        ->assertJsonStructure(['data' => ['token']]);
    expect($response->json('data.user'))->not->toHaveKeys(['password', 'remember_token']);
});

test('login with a wrong password is refused with 422', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'wrong'])
        ->assertStatus(422)
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('data', fn ($data) => isset($data['errors']['email']));
});

test('login requires an email and a password', function () {
    $this->postJson('/api/v1/login', [])
        ->assertStatus(422)
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('message', 'The given data was invalid.')
        ->assertJsonValidationErrors(['email', 'password'], 'data.errors');
});

test('login is limited to 5 attempts per minute', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'wrong'])->assertStatus(422);
    }

    $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])
        ->assertStatus(429)
        ->assertExactJson(['status' => 'error', 'message' => 'Too Many Requests', 'data' => null]);
});

test('the token from login gives access to the current user', function () {
    $user = User::factory()->create();
    $token = $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])->json('data.token');

    $this->withToken($token)->getJson('/api/v1/user')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.email', $user->email);
});

test('the current user requires authentication', function () {
    $this->getJson('/api/v1/user')
        ->assertStatus(401)
        ->assertExactJson(['status' => 'error', 'message' => 'Unauthenticated.', 'data' => null]);
});

test('logout revokes the current token', function () {
    $user = User::factory()->create();
    $token = $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])->json('data.token');

    $this->withToken($token)->postJson('/api/v1/logout')
        ->assertOk()
        ->assertJsonPath('message', 'Logged out.')
        ->assertJsonPath('data', null);

    $this->app['auth']->forgetGuards();

    $this->withToken($token)->getJson('/api/v1/user')->assertStatus(401);
});

test('a token expires after 60 minutes', function () {
    $user = User::factory()->create();
    $token = $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])->json('data.token');

    $this->travel(61)->minutes();
    $this->app['auth']->forgetGuards();

    $this->withToken($token)->getJson('/api/v1/user')->assertStatus(401);
});

test('logout requires authentication', function () {
    $this->postJson('/api/v1/logout')->assertStatus(401);
});

test('an unknown api route answers in the common format', function () {
    $this->actingAs(User::factory()->create(), 'api');

    $this->getJson('/api/unknown')
        ->assertStatus(404)
        ->assertExactJson(['status' => 'error', 'message' => 'Not Found', 'data' => null]);
});
