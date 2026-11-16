<?php

namespace App\Services;

use App\Models\User;
use App\Services\Contracts\AuthServiceInterface;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Contracts\Auth\PasswordBrokerFactory;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService implements AuthServiceInterface
{
    public function __construct(
        private readonly AuthFactory $auth,
        private readonly PasswordBrokerFactory $passwords,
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

    public function sendPasswordResetLink(string $email): void
    {
        $this->passwords->broker()->sendResetLink(['email' => $email]);
    }

    public function resetPassword(array $credentials): void
    {
        $status = $this->passwords->broker()->reset($credentials, function (User $user, string $password) {
            $user->forceFill([
                'password' => $password,
                'remember_token' => Str::random(60),
            ])->save();

            $this->events->dispatch(new PasswordReset($user));
        });

        if ($status !== PasswordBroker::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }
    }

    private function guard(): Guard
    {
        return $this->auth->guard('api');
    }
}
