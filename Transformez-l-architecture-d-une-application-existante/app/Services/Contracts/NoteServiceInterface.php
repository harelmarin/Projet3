<?php

namespace App\Services\Contracts;

use App\Models\Note;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

interface NoteServiceInterface
{
    /**
     * @return Collection<int, Note>
     */
    public function listForUser(User $user): Collection;

    /**
     * @param  array{text: string, tag_id: int}  $data
     */
    public function create(User $user, array $data): Note;

    /**
     * @param  array{text: string, tag_id: int}  $data
     *
     * @throws ModelNotFoundException
     */
    public function update(User $user, int $noteId, array $data): Note;

    /**
     * @throws ModelNotFoundException
     */
    public function delete(User $user, int $noteId): void;
}
