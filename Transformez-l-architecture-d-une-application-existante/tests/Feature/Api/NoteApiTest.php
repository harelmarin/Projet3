<?php

use App\Models\Note;
use App\Models\Tag;
use App\Models\User;
use App\Services\Contracts\NoteServiceInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->tag = Tag::factory()->create();
});

test('every notes endpoint requires authentication', function (string $method, string $url) {
    $this->json($method, $url)
        ->assertStatus(401)
        ->assertExactJson(['status' => 'error', 'message' => 'Unauthenticated.', 'data' => null]);
})->with([
    ['GET', '/api/v1/notes'],
    ['POST', '/api/v1/notes'],
    ['PUT', '/api/v1/notes/1'],
    ['DELETE', '/api/v1/notes/1'],
]);

test('index lists only my notes, newest first, with their tag and without user_id', function () {
    $old = Note::factory()->for($this->user)->for($this->tag)->create(['created_at' => now()->subDay()]);
    $recent = Note::factory()->for($this->user)->for($this->tag)->create(['created_at' => now()]);
    Note::factory()->create();
    $this->actingAs($this->user, 'api');

    $response = $this->getJson('/api/v1/notes')
        ->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $recent->id)
        ->assertJsonPath('data.1.id', $old->id)
        ->assertJsonPath('data.0.tag', ['id' => $this->tag->id, 'name' => $this->tag->name]);
    expect($response->json('data.0'))->not->toHaveKey('user_id');
});

test('store creates a note for the authenticated user', function () {
    $this->actingAs($this->user, 'api');

    $response = $this->postJson('/api/v1/notes', ['text' => 'Acheter du pain', 'tag_id' => $this->tag->id])
        ->assertCreated()
        ->assertJsonPath('message', 'Note created.')
        ->assertJsonPath('data.text', 'Acheter du pain')
        ->assertJsonPath('data.tag.id', $this->tag->id);

    expect($response->json('data'))->not->toHaveKey('user_id');
    $this->assertDatabaseHas('notes', ['text' => 'Acheter du pain', 'user_id' => $this->user->id]);
});

test('store ignores a user_id sent by the client', function () {
    $other = User::factory()->create();
    $this->actingAs($this->user, 'api');

    $this->postJson('/api/v1/notes', ['text' => 'x', 'tag_id' => $this->tag->id, 'user_id' => $other->id])->assertCreated();

    $this->assertDatabaseHas('notes', ['text' => 'x', 'user_id' => $this->user->id]);
});

test('store rejects invalid data with 422', function (array $payload, array $invalidFields) {
    $this->actingAs($this->user, 'api');

    $this->postJson('/api/v1/notes', $payload)
        ->assertStatus(422)
        ->assertJsonPath('status', 'error')
        ->assertJsonValidationErrors($invalidFields, 'data.errors');
    expect(Note::count())->toBe(0);
})->with([
    'empty' => [[], ['text', 'tag_id']],
    'unknown tag' => [['text' => 'x', 'tag_id' => 99999], ['tag_id']],
    'no text' => [['tag_id' => 1], ['text']],
]);

test('update modifies my note', function () {
    $note = Note::factory()->for($this->user)->for($this->tag)->create();
    $newTag = Tag::factory()->create();
    $this->actingAs($this->user, 'api');

    $this->putJson("/api/v1/notes/{$note->id}", ['text' => 'Modifiée', 'tag_id' => $newTag->id])
        ->assertOk()
        ->assertJsonPath('message', 'Note updated.')
        ->assertJsonPath('data.text', 'Modifiée')
        ->assertJsonPath('data.tag.id', $newTag->id);

    $this->assertDatabaseHas('notes', ['id' => $note->id, 'text' => 'Modifiée', 'tag_id' => $newTag->id]);
});

test('update rejects invalid data with 422', function () {
    $note = Note::factory()->for($this->user)->create();
    $this->actingAs($this->user, 'api');

    $this->putJson("/api/v1/notes/{$note->id}", ['text' => ''])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['text', 'tag_id'], 'data.errors');
});

test('update answers 404 for the note of another user and leaves it untouched', function () {
    $note = Note::factory()->create(['text' => 'original']);
    $this->actingAs($this->user, 'api');

    $this->putJson("/api/v1/notes/{$note->id}", ['text' => 'pirate', 'tag_id' => $this->tag->id])
        ->assertStatus(404)
        ->assertExactJson(['status' => 'error', 'message' => 'Not Found', 'data' => null]);

    $this->assertDatabaseHas('notes', ['id' => $note->id, 'text' => 'original']);
});

test('destroy deletes my note and answers 200 with null data', function () {
    $note = Note::factory()->for($this->user)->create();
    $this->actingAs($this->user, 'api');

    $this->deleteJson("/api/v1/notes/{$note->id}")
        ->assertOk()
        ->assertExactJson(['status' => 'success', 'message' => 'Note deleted.', 'data' => null]);

    $this->assertDatabaseMissing('notes', ['id' => $note->id]);
});

test('destroy answers 404 for the note of another user and keeps it', function () {
    $note = Note::factory()->create();
    $this->actingAs($this->user, 'api');

    $this->deleteJson("/api/v1/notes/{$note->id}")->assertStatus(404);

    $this->assertDatabaseHas('notes', ['id' => $note->id]);
});

test('an unknown or non numeric note id answers 404', function (string $id) {
    $this->actingAs($this->user, 'api');

    $this->deleteJson("/api/v1/notes/{$id}")->assertStatus(404)->assertJsonPath('status', 'error');
    $this->putJson("/api/v1/notes/{$id}", ['text' => 'x', 'tag_id' => $this->tag->id])->assertStatus(404);
})->with(['999999', 'abc']);

test('a method the route does not accept answers 405 in the common format', function () {
    $this->actingAs($this->user, 'api');

    $this->patchJson('/api/v1/notes')
        ->assertStatus(405)
        ->assertExactJson(['status' => 'error', 'message' => 'Method Not Allowed', 'data' => null]);
});

test('an unexpected error answers 500 without technical details and is logged', function () {
    Log::spy();
    $this->mock(NoteServiceInterface::class)
        ->shouldReceive('listForUser')
        ->andThrow(new RuntimeException('SQLSTATE[HY000]: database is locked'));
    $this->actingAs($this->user, 'api');

    $this->getJson('/api/v1/notes')
        ->assertStatus(500)
        ->assertExactJson(['status' => 'error', 'message' => 'Server error.', 'data' => null]);
    Log::shouldHaveReceived('error')->once();
});
