<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

uses(RefreshDatabase::class);

test('forgot password sends a reset link to an existing account', function () {
    Notification::fake();
    $user = User::factory()->create();

    $this->postJson('/api/v1/forgot-password', ['email' => $user->email])
        ->assertOk()
        ->assertExactJson(['status' => 'success', 'message' => 'A reset link will be sent if the account exists.', 'data' => null]);

    Notification::assertSentTo($user, ResetPassword::class);
});

test('forgot password gives the same answer for an unknown email', function () {
    Notification::fake();

    $this->postJson('/api/v1/forgot-password', ['email' => 'nobody@example.com'])
        ->assertOk()
        ->assertExactJson(['status' => 'success', 'message' => 'A reset link will be sent if the account exists.', 'data' => null]);

    Notification::assertNothingSent();
});

test('forgot password requires a valid email', function () {
    $this->postJson('/api/v1/forgot-password', ['email' => 'not-an-email'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email'], 'data.errors');
});

test('reset password changes the password with a valid token', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);

    $this->postJson('/api/v1/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'new-password123',
        'password_confirmation' => 'new-password123',
    ])
        ->assertOk()
        ->assertExactJson(['status' => 'success', 'message' => 'Password reset.', 'data' => null]);

    $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'new-password123'])->assertOk();
    $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])->assertStatus(422);
});

test('reset password with an invalid token is refused with 422', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/reset-password', [
        'token' => 'invalid-token',
        'email' => $user->email,
        'password' => 'new-password123',
        'password_confirmation' => 'new-password123',
    ])
        ->assertStatus(422)
        ->assertJsonPath('status', 'error')
        ->assertJsonValidationErrors(['email'], 'data.errors');

    $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
});

test('reset password requires a token, an email and a confirmed password', function () {
    $this->postJson('/api/v1/reset-password', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['token', 'email', 'password'], 'data.errors');
});
