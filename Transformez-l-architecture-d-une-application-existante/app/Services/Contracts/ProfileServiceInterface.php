<?php

namespace App\Services\Contracts;

use App\Models\User;

interface ProfileServiceInterface
{
    /**
     * @param  array{name: string, email: string}  $data
     */
    public function update(User $user, array $data): User;

    public function updatePassword(User $user, string $password): void;

    public function delete(User $user): void;
}
