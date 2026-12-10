<?php

namespace App\Services\Contracts;

use Illuminate\Validation\ValidationException;

interface AuthServiceInterface
{
    /**
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function register(array $data): string;

    /**
     * @throws ValidationException
     */
    public function login(string $email, string $password): string;

    public function logout(): void;
}
