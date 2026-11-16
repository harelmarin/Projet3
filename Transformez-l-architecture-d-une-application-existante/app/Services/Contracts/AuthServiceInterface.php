<?php

namespace App\Services\Contracts;

use Illuminate\Validation\ValidationException;

interface AuthServiceInterface
{
    /**
     * @throws ValidationException
     */
    public function login(string $email, string $password): string;

    public function logout(): void;
}
