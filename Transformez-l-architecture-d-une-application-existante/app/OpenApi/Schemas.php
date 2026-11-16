<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'Envelope',
    required: ['status', 'message', 'data'],
    properties: [
        new OA\Property(property: 'status', type: 'string', enum: ['success', 'error']),
        new OA\Property(property: 'message', type: 'string'),
        new OA\Property(property: 'data', nullable: true),
    ],
)]
#[OA\Schema(
    schema: 'User',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'name', type: 'string', example: 'Test User'),
        new OA\Property(property: 'email', type: 'string', format: 'email', example: 'test@example.com'),
    ],
)]
#[OA\Schema(
    schema: 'Tag',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'name', type: 'string', example: 'Perso'),
    ],
)]
#[OA\Schema(
    schema: 'Note',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 11),
        new OA\Property(property: 'text', type: 'string', example: 'Acheter du pain'),
        new OA\Property(property: 'tag', ref: '#/components/schemas/Tag'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
    ],
)]
#[OA\Response(
    response: 'Unauthenticated',
    description: 'Jeton absent, invalide, expiré ou révoqué',
    content: new OA\JsonContent(ref: '#/components/schemas/Envelope', example: ['status' => 'error', 'message' => 'Unauthenticated.', 'data' => null]),
)]
#[OA\Response(
    response: 'NotFound',
    description: 'Note inexistante ou appartenant à un autre utilisateur',
    content: new OA\JsonContent(ref: '#/components/schemas/Envelope', example: ['status' => 'error', 'message' => 'Not Found', 'data' => null]),
)]
#[OA\Response(
    response: 'ValidationError',
    description: 'Données invalides',
    content: new OA\JsonContent(
        ref: '#/components/schemas/Envelope',
        example: ['status' => 'error', 'message' => 'The given data was invalid.', 'data' => ['errors' => ['text' => ['The text field is required.']]]],
    ),
)]
#[OA\Response(
    response: 'TooManyRequests',
    description: 'Plus de 5 tentatives de connexion par minute',
    content: new OA\JsonContent(ref: '#/components/schemas/Envelope', example: ['status' => 'error', 'message' => 'Too Many Requests', 'data' => null]),
)]
#[OA\Schema(
    schema: 'NoteInput',
    required: ['text', 'tag_id'],
    properties: [
        new OA\Property(property: 'text', type: 'string', example: 'Acheter du pain'),
        new OA\Property(property: 'tag_id', type: 'integer', example: 1),
    ],
)]
#[OA\Response(
    response: 'NoteResponse',
    description: 'La note, avec son tag',
    content: new OA\JsonContent(
        allOf: [
            new OA\Schema(ref: '#/components/schemas/Envelope'),
            new OA\Schema(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Note')]),
        ],
    ),
)]
class Schemas {}
