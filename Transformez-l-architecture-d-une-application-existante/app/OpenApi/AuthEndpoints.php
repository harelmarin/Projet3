<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

#[OA\Post(
    path: '/api/v1/register',
    summary: 'Créer un compte (renvoie un jeton, comme une connexion)',
    tags: ['Authentification'],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['name', 'email', 'password', 'password_confirmation'],
            properties: [
                new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Alice'),
                new OA\Property(property: 'email', type: 'string', format: 'email', example: 'alice@example.com'),
                new OA\Property(property: 'password', type: 'string', minLength: 8, description: '8 caractères minimum, avec au moins une lettre et un chiffre', example: 'password123'),
                new OA\Property(property: 'password_confirmation', type: 'string', example: 'password123'),
            ],
        ),
    ),
    responses: [
        new OA\Response(
            response: 201,
            description: 'Compte créé',
            content: new OA\JsonContent(
                allOf: [
                    new OA\Schema(ref: '#/components/schemas/Envelope'),
                    new OA\Schema(properties: [
                        new OA\Property(property: 'data', properties: [
                            new OA\Property(property: 'token', type: 'string', description: 'Jeton JWT, valable 60 minutes', example: 'eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...'),
                            new OA\Property(property: 'user', ref: '#/components/schemas/User'),
                        ]),
                    ]),
                ],
            ),
        ),
        new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
    ],
)]
#[OA\Post(
    path: '/api/v1/login',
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
                            new OA\Property(property: 'token', type: 'string', description: 'Jeton JWT, valable 60 minutes', example: 'eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...'),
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
    path: '/api/v1/logout',
    summary: 'Invalider le jeton courant (liste noire)',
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
    path: '/api/v1/user',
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
