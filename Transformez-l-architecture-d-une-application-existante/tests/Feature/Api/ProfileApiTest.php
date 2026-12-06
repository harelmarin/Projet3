<?php

use App\Models\Note;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['email' => 'me@example.com']);
});

test('every profile endpoint requires authentication', function (string $method, string $url) {
    $this->json($method, $url)
        ->assertStatus(401)
        ->assertExactJson(['status' => 'error', 'message' => 'Unauthenticated.', 'data' => null]);
})->with([
    ['PUT', '/api/v1/user'],
    ['PUT', '/api/v1/user/password'],
    ['DELETE', '/api/v1/user'],
]);

test('update changes my name and email and resets the email verification', function () {
    $this->actingAs($this->user, 'api');

    $this->putJson('/api/v1/user', ['name' => 'New Name', 'email' => 'new@example.com'])
        ->assertOk()
        ->assertJsonPath('message', 'Profile updated.')
        ->assertJsonPath('data', ['id' => $this->user->id, 'name' => 'New Name', 'email' => 'new@example.com']);

    expect($this->user->fresh()->email_verified_at)->toBeNull();
});

test('update keeps the email verification when the email does not change', function () {
    $this->actingAs($this->user, 'api');

    $this->putJson('/api/v1/user', ['name' => 'New Name', 'email' => 'me@example.com'])->assertOk();

    expect($this->user->fresh()->email_verified_at)->not->toBeNull();
});

test('update rejects an email used by another user', function () {
    User::factory()->create(['email' => 'taken@example.com']);
    $this->actingAs($this->user, 'api');

    $this->putJson('/api/v1/user', ['name' => 'Me', 'email' => 'taken@example.com'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email'], 'data.errors');
});

test('update password requires the current password', function () {
    $this->actingAs($this->user, 'api');

    $this->putJson('/api/v1/user/password', [
        'current_password' => 'wrong',
        'password' => 'new-password123',
        'password_confirmation' => 'new-password123',
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['current_password'], 'data.errors');

    expect(Hash::check('password', $this->user->fresh()->password))->toBeTrue();
});

test('update password changes my password', function () {
    $this->actingAs($this->user, 'api');

    $this->putJson('/api/v1/user/password', [
        'current_password' => 'password',
        'password' => 'new-password123',
        'password_confirmation' => 'new-password123',
    ])
        ->assertOk()
        ->assertExactJson(['status' => 'success', 'message' => 'Password updated.', 'data' => null]);

    expect(Hash::check('new-password123', $this->user->fresh()->password))->toBeTrue();
});

test('delete account requires my password', function () {
    $this->actingAs($this->user, 'api');

    $this->deleteJson('/api/v1/user', ['password' => 'wrong'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['password'], 'data.errors');

    $this->assertDatabaseHas('users', ['id' => $this->user->id]);
});

test('delete account removes me, my notes and revokes my token', function () {
    Note::factory()->for($this->user)->create();
    $token = $this->postJson('/api/v1/login', ['email' => 'me@example.com', 'password' => 'password'])->json('data.token');

    $this->withToken($token)->deleteJson('/api/v1/user', ['password' => 'password'])
        ->assertOk()
        ->assertExactJson(['status' => 'success', 'message' => 'Account deleted.', 'data' => null]);

    $this->assertDatabaseMissing('users', ['id' => $this->user->id]);
    $this->assertDatabaseMissing('notes', ['user_id' => $this->user->id]);

    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('/api/v1/user')->assertStatus(401);
});
