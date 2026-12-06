<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

#[OA\Put(
    path: '/api/v1/user',
    summary: 'Modifier mon nom et mon e-mail',
    description: 'Si l\'e-mail change, il redevient non vérifié.',
    security: [['bearerAuth' => []]],
    tags: ['Profil'],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['name', 'email'],
            properties: [
                new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Test User'),
                new OA\Property(property: 'email', type: 'string', format: 'email', example: 'test@example.com'),
            ],
        ),
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Profil modifié',
            content: new OA\JsonContent(
                allOf: [
                    new OA\Schema(ref: '#/components/schemas/Envelope'),
                    new OA\Schema(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/User')]),
                ],
            ),
        ),
        new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
    ],
)]
#[OA\Put(
    path: '/api/v1/user/password',
    summary: 'Changer mon mot de passe',
    security: [['bearerAuth' => []]],
    tags: ['Profil'],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['current_password', 'password', 'password_confirmation'],
            properties: [
                new OA\Property(property: 'current_password', type: 'string', example: 'password'),
                new OA\Property(property: 'password', type: 'string', minLength: 8, description: '8 caractères minimum, avec au moins une lettre et un chiffre', example: 'new-password123'),
                new OA\Property(property: 'password_confirmation', type: 'string', example: 'new-password123'),
            ],
        ),
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Mot de passe modifié',
            content: new OA\JsonContent(ref: '#/components/schemas/Envelope', example: ['status' => 'success', 'message' => 'Password updated.', 'data' => null]),
        ),
        new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        new OA\Response(ref: '#/components/responses/ValidationError', response: 422, description: 'Données invalides ou mot de passe actuel incorrect'),
    ],
)]
#[OA\Delete(
    path: '/api/v1/user',
    summary: 'Supprimer mon compte (et mes notes)',
    security: [['bearerAuth' => []]],
    tags: ['Profil'],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['password'],
            properties: [new OA\Property(property: 'password', type: 'string', example: 'password')],
        ),
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Compte supprimé, jeton invalidé',
            content: new OA\JsonContent(ref: '#/components/schemas/Envelope', example: ['status' => 'success', 'message' => 'Account deleted.', 'data' => null]),
        ),
        new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        new OA\Response(ref: '#/components/responses/ValidationError', response: 422, description: 'Mot de passe incorrect'),
    ],
)]
class ProfileEndpoints {}
