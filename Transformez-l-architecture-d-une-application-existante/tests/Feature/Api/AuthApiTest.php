<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

test('login returns a token and the user without the password', function () {
    $user = User::factory()->create();

    $response = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password']);

    $response->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('message', 'Logged in.')
        ->assertJsonPath('data.user', ['id' => $user->id, 'name' => $user->name, 'email' => $user->email])
        ->assertJsonStructure(['data' => ['token']]);
    expect($response->json('data.user'))->not->toHaveKeys(['password', 'remember_token']);
});

test('login with a wrong password is refused with 422', function () {
    $user = User::factory()->create();

    $this->postJson('/api/login', ['email' => $user->email, 'password' => 'wrong'])
        ->assertStatus(422)
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('data', fn ($data) => isset($data['errors']['email']));
});

test('login requires an email and a password', function () {
    $this->postJson('/api/login', [])
        ->assertStatus(422)
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('message', 'The given data was invalid.')
        ->assertJsonValidationErrors(['email', 'password'], 'data.errors');
});

test('login is limited to 5 attempts per minute', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'wrong'])->assertStatus(422);
    }

    $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])
        ->assertStatus(429)
        ->assertExactJson(['status' => 'error', 'message' => 'Too Many Requests', 'data' => null]);
});

test('the token from login gives access to the current user', function () {
    $user = User::factory()->create();
    $token = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->json('data.token');

    $this->withToken($token)->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.email', $user->email);
});

test('the current user requires authentication', function () {
    $this->getJson('/api/user')
        ->assertStatus(401)
        ->assertExactJson(['status' => 'error', 'message' => 'Unauthenticated.', 'data' => null]);
});

test('logout revokes the current token', function () {
    $user = User::factory()->create();
    $token = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->json('data.token');

    $this->withToken($token)->postJson('/api/logout')
        ->assertOk()
        ->assertJsonPath('message', 'Logged out.')
        ->assertJsonPath('data', null);

    expect($user->tokens()->count())->toBe(0);
});

test('logout requires authentication', function () {
    $this->postJson('/api/logout')->assertStatus(401);
});

test('an unknown api route answers in the common format', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/unknown')
        ->assertStatus(404)
        ->assertExactJson(['status' => 'error', 'message' => 'Not Found', 'data' => null]);
});
