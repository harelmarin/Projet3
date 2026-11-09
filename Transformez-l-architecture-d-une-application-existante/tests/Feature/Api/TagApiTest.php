<?php

use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

test('every tags endpoint requires authentication', function (string $method) {
    $this->json($method, '/api/tags')
        ->assertStatus(401)
        ->assertExactJson(['status' => 'error', 'message' => 'Unauthenticated.', 'data' => null]);
})->with(['GET', 'POST']);

test('index lists the tags', function () {
    $tags = Tag::factory()->count(2)->create();
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/tags')
        ->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0', ['id' => $tags[0]->id, 'name' => $tags[0]->name]);
});

test('store creates a tag', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/tags', ['name' => 'Perso'])
        ->assertCreated()
        ->assertJsonPath('message', 'Tag created.')
        ->assertJsonPath('data.name', 'Perso');

    $this->assertDatabaseHas('tags', ['name' => 'Perso']);
});

test('store rejects invalid names with 422', function (array $payload) {
    Tag::factory()->create(['name' => 'Perso']);
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/tags', $payload)
        ->assertStatus(422)
        ->assertJsonPath('status', 'error')
        ->assertJsonValidationErrors(['name'], 'data.errors');
    expect(Tag::count())->toBe(1);
})->with([
    'missing' => [[]],
    'duplicate' => [['name' => 'Perso']],
    'too long' => [['name' => str_repeat('a', 51)]],
]);
