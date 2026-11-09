<?php

namespace App\Services\Contracts;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;

interface AuthServiceInterface
{
    /**
     * @throws ValidationException
     */
    public function login(string $email, string $password): NewAccessToken;

    public function logout(User $user): void;
}
