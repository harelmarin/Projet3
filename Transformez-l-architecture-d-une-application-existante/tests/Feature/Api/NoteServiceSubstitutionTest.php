<?php

use App\Models\Note;
use App\Models\Tag;
use App\Models\User;
use App\Services\Contracts\NoteServiceInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

class FakeNoteService implements NoteServiceInterface
{
    public function listForUser(User $user): Collection
    {
        return new Collection([$this->note(1, 'note du faux service')]);
    }

    public function create(User $user, array $data): Note
    {
        return $this->note(2, $data['text']);
    }

    public function update(User $user, int $noteId, array $data): Note
    {
        if ($noteId !== 1) {
            throw new ModelNotFoundException;
        }

        return $this->note(1, $data['text']);
    }

    public function delete(User $user, int $noteId): void
    {
        if ($noteId !== 1) {
            throw new ModelNotFoundException;
        }
    }

    private function note(int $id, string $text): Note
    {
        $note = (new Note)->forceFill(['id' => $id, 'text' => $text]);
        $note->setRelation('tag', (new Tag)->forceFill(['id' => 1, 'name' => 'Faux']));

        return $note;
    }
}

beforeEach(function () {
    $this->app->bind(NoteServiceInterface::class, FakeNoteService::class);
    Sanctum::actingAs(User::factory()->create());
    $this->tag = Tag::factory()->create();
});

test('the controller works with any implementation of NoteServiceInterface', function () {
    $this->getJson('/api/notes')
        ->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('data.0.text', 'note du faux service')
        ->assertJsonPath('data.0.tag.name', 'Faux');

    $this->postJson('/api/notes', ['text' => 'créée', 'tag_id' => $this->tag->id])
        ->assertCreated()
        ->assertJsonPath('data.id', 2)
        ->assertJsonPath('data.text', 'créée');
    $this->assertDatabaseCount('notes', 0);
});

test('a substitute respecting the contract gives the same HTTP answers', function () {
    $this->deleteJson('/api/notes/1')->assertOk()->assertJsonPath('data', null);
    $this->deleteJson('/api/notes/2')
        ->assertStatus(404)
        ->assertExactJson(['status' => 'error', 'message' => 'Not Found', 'data' => null]);
    $this->putJson('/api/notes/2', ['text' => 'x', 'tag_id' => $this->tag->id])->assertStatus(404);
});
