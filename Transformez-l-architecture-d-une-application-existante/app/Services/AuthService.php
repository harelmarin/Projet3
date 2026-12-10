<?php

namespace App\Services;

use App\Models\User;
use App\Services\Contracts\AuthServiceInterface;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Validation\ValidationException;

class AuthService implements AuthServiceInterface
{
    public function __construct(
        private readonly AuthFactory $auth,
        private readonly Dispatcher $events,
        private readonly User $user,
    ) {}

    public function register(array $data): string
    {
        $user = $this->user->newQuery()->create($data);

        $this->events->dispatch(new Registered($user));

        return $this->guard()->login($user);
    }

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
