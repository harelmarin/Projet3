<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('register creates the user and returns a token without the password', function () {
    $response = $this->postJson('/api/v1/register', [
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertCreated()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('message', 'Registered.')
        ->assertJsonPath('data.user.name', 'Alice')
        ->assertJsonPath('data.user.email', 'alice@example.com')
        ->assertJsonStructure(['data' => ['token']]);
    expect($response->json('data.user'))->not->toHaveKeys(['password', 'remember_token']);
    expect(Hash::check('password123', User::where('email', 'alice@example.com')->value('password')))->toBeTrue();
});

test('the token from register gives access to the current user', function () {
    $token = $this->postJson('/api/v1/register', [
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->json('data.token');

    $this->withToken($token)->getJson('/api/v1/user')
        ->assertOk()
        ->assertJsonPath('data.email', 'alice@example.com');
});

test('register rejects invalid data with 422', function (array $payload, array $invalidFields) {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->postJson('/api/v1/register', $payload)
        ->assertStatus(422)
        ->assertJsonPath('status', 'error')
        ->assertJsonValidationErrors($invalidFields, 'data.errors');
    expect(User::count())->toBe(1);
})->with([
    'empty' => [[], ['name', 'email', 'password']],
    'email already used' => [['name' => 'A', 'email' => 'taken@example.com', 'password' => 'password123', 'password_confirmation' => 'password123'], ['email']],
    'password not confirmed' => [['name' => 'A', 'email' => 'a@example.com', 'password' => 'password123', 'password_confirmation' => 'other'], ['password']],
    'password too short' => [['name' => 'A', 'email' => 'a@example.com', 'password' => 'short', 'password_confirmation' => 'short'], ['password']],
    'password without a number' => [['name' => 'A', 'email' => 'a@example.com', 'password' => 'passwordonly', 'password_confirmation' => 'passwordonly'], ['password']],
    'password without a letter' => [['name' => 'A', 'email' => 'a@example.com', 'password' => '12345678', 'password_confirmation' => '12345678'], ['password']],
]);
