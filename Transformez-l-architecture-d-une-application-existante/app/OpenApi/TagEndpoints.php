<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

#[OA\Get(
    path: '/api/v1/tags',
    summary: 'Liste des tags',
    security: [['bearerAuth' => []]],
    tags: ['Tags'],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Liste des tags',
            content: new OA\JsonContent(
                allOf: [
                    new OA\Schema(ref: '#/components/schemas/Envelope'),
                    new OA\Schema(properties: [
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Tag')),
                    ]),
                ],
            ),
        ),
        new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
    ],
)]
#[OA\Post(
    path: '/api/v1/tags',
    summary: 'Créer un tag',
    security: [['bearerAuth' => []]],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['name'],
            properties: [new OA\Property(property: 'name', type: 'string', maxLength: 50, example: 'Perso')],
        ),
    ),
    tags: ['Tags'],
    responses: [
        new OA\Response(
            response: 201,
            description: 'Tag créé',
            content: new OA\JsonContent(
                allOf: [
                    new OA\Schema(ref: '#/components/schemas/Envelope'),
                    new OA\Schema(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Tag')]),
                ],
            ),
        ),
        new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
    ],
)]
class TagEndpoints {}
