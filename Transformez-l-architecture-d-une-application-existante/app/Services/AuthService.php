<?php

namespace App\Services;

use App\Services\Contracts\AuthServiceInterface;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Validation\ValidationException;

class AuthService implements AuthServiceInterface
{
    public function __construct(private readonly AuthFactory $auth) {}

    public function login(string $email, string $password): string
    {
        $token = $this->guard()->attempt(['email' => $email, 'password' => $password]);

        if (! $token) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        return $token;
    }

    public function logout(): void
    {
        $this->guard()->logout();
    }

    private function guard(): Guard
    {
        return $this->auth->guard('api');
    }
}
