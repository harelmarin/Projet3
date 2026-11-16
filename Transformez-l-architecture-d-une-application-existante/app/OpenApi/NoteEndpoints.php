<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

#[OA\Get(
    path: '/api/v1/notes',
    summary: 'Mes notes, de la plus récente à la plus ancienne',
    security: [['bearerAuth' => []]],
    tags: ['Notes'],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Liste de mes notes',
            content: new OA\JsonContent(
                allOf: [
                    new OA\Schema(ref: '#/components/schemas/Envelope'),
                    new OA\Schema(properties: [
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Note')),
                    ]),
                ],
            ),
        ),
        new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
    ],
)]
#[OA\Post(
    path: '/api/v1/notes',
    summary: 'Créer une note',
    security: [['bearerAuth' => []]],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/NoteInput')),
    tags: ['Notes'],
    responses: [
        new OA\Response(ref: '#/components/responses/NoteResponse', response: 201),
        new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
    ],
)]
#[OA\Put(
    path: '/api/v1/notes/{id}',
    summary: 'Modifier une de mes notes',
    security: [['bearerAuth' => []]],
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/NoteInput')),
    tags: ['Notes'],
    parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
    responses: [
        new OA\Response(ref: '#/components/responses/NoteResponse', response: 200),
        new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
    ],
)]
#[OA\Delete(
    path: '/api/v1/notes/{id}',
    summary: 'Supprimer une de mes notes',
    security: [['bearerAuth' => []]],
    tags: ['Notes'],
    parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Note supprimée',
            content: new OA\JsonContent(ref: '#/components/schemas/Envelope', example: ['status' => 'success', 'message' => 'Note deleted.', 'data' => null]),
        ),
        new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        new OA\Response(ref: '#/components/responses/NotFound', response: 404),
    ],
)]
class NoteEndpoints {}
