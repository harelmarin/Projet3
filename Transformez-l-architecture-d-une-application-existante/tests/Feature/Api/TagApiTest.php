<?php

use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('every tags endpoint requires authentication', function (string $method) {
    $this->json($method, '/api/v1/tags')
        ->assertStatus(401)
        ->assertExactJson(['status' => 'error', 'message' => 'Unauthenticated.', 'data' => null]);
})->with(['GET', 'POST']);

test('index lists the tags', function () {
    $tags = Tag::factory()->count(2)->create();
    $this->actingAs(User::factory()->create(), 'api');

    $this->getJson('/api/v1/tags')
        ->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0', ['id' => $tags[0]->id, 'name' => $tags[0]->name]);
});

test('store creates a tag', function () {
    $this->actingAs(User::factory()->create(), 'api');

    $this->postJson('/api/v1/tags', ['name' => 'Perso'])
        ->assertCreated()
        ->assertJsonPath('message', 'Tag created.')
        ->assertJsonPath('data.name', 'Perso');

    $this->assertDatabaseHas('tags', ['name' => 'Perso']);
});

test('store rejects invalid names with 422', function (array $payload) {
    Tag::factory()->create(['name' => 'Perso']);
    $this->actingAs(User::factory()->create(), 'api');

    $this->postJson('/api/v1/tags', $payload)
        ->assertStatus(422)
        ->assertJsonPath('status', 'error')
        ->assertJsonValidationErrors(['name'], 'data.errors');
    expect(Tag::count())->toBe(1);
})->with([
    'missing' => [[]],
    'duplicate' => [['name' => 'Perso']],
    'too long' => [['name' => str_repeat('a', 51)]],
]);

test('the database refuses two tags with the same name', function () {
    Tag::factory()->create(['name' => 'Perso']);

    expect(fn () => Tag::factory()->create(['name' => 'Perso']))->toThrow(QueryException::class);
});
