<?php

namespace App\Services;

use App\Models\Note;
use App\Models\User;
use App\Services\Contracts\NoteServiceInterface;
use Illuminate\Database\Eloquent\Collection;

class NoteService implements NoteServiceInterface
{
    public function listForUser(User $user): Collection
    {
        return $user->notes()->with('tag')->latest()->get();
    }

    public function create(User $user, array $data): Note
    {
        return $user->notes()->create($data)->load('tag');
    }

    public function update(User $user, int $noteId, array $data): Note
    {
        $note = $user->notes()->findOrFail($noteId);

        $note->update($data);

        return $note->load('tag');
    }

    public function delete(User $user, int $noteId): void
    {
        $user->notes()->findOrFail($noteId)->delete();
    }
}
