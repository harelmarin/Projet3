<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

#[OA\Post(
    path: '/api/login',
    summary: 'Obtenir un jeton d\'accès',
    tags: ['Authentification'],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['email', 'password'],
            properties: [
                new OA\Property(property: 'email', type: 'string', format: 'email', example: 'test@example.com'),
                new OA\Property(property: 'password', type: 'string', example: 'password'),
            ],
        ),
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Connexion réussie',
            content: new OA\JsonContent(
                allOf: [
                    new OA\Schema(ref: '#/components/schemas/Envelope'),
                    new OA\Schema(properties: [
                        new OA\Property(property: 'data', properties: [
                            new OA\Property(property: 'token', type: 'string', example: '1|abc...'),
                            new OA\Property(property: 'user', ref: '#/components/schemas/User'),
                        ]),
                    ]),
                ],
            ),
        ),
        new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
        new OA\Response(ref: '#/components/responses/TooManyRequests', response: 429),
    ],
)]
#[OA\Post(
    path: '/api/logout',
    summary: 'Révoquer le jeton courant',
    security: [['bearerAuth' => []]],
    tags: ['Authentification'],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Déconnexion réussie',
            content: new OA\JsonContent(ref: '#/components/schemas/Envelope', example: ['status' => 'success', 'message' => 'Logged out.', 'data' => null]),
        ),
        new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
    ],
)]
#[OA\Get(
    path: '/api/user',
    summary: 'Utilisateur connecté',
    security: [['bearerAuth' => []]],
    tags: ['Authentification'],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Utilisateur connecté',
            content: new OA\JsonContent(
                allOf: [
                    new OA\Schema(ref: '#/components/schemas/Envelope'),
                    new OA\Schema(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/User')]),
                ],
            ),
        ),
        new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
    ],
)]
class AuthEndpoints {}
