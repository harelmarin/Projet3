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
#[OA\Post(
    path: '/api/v1/forgot-password',
    summary: 'Demander un lien de réinitialisation du mot de passe (envoyé par e-mail)',
    description: 'La réponse est la même que le compte existe ou non, pour ne pas révéler les adresses inscrites.',
    tags: ['Authentification'],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['email'],
            properties: [new OA\Property(property: 'email', type: 'string', format: 'email', example: 'test@example.com')],
        ),
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Demande prise en compte',
            content: new OA\JsonContent(ref: '#/components/schemas/Envelope', example: ['status' => 'success', 'message' => 'A reset link will be sent if the account exists.', 'data' => null]),
        ),
        new OA\Response(ref: '#/components/responses/ValidationError', response: 422),
    ],
)]
#[OA\Post(
    path: '/api/v1/reset-password',
    summary: 'Choisir un nouveau mot de passe avec le jeton reçu par e-mail',
    tags: ['Authentification'],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['token', 'email', 'password', 'password_confirmation'],
            properties: [
                new OA\Property(property: 'token', type: 'string', description: 'Jeton présent dans le lien de l\'e-mail', example: '3f2a…'),
                new OA\Property(property: 'email', type: 'string', format: 'email', example: 'test@example.com'),
                new OA\Property(property: 'password', type: 'string', minLength: 8, description: '8 caractères minimum, avec au moins une lettre et un chiffre', example: 'new-password123'),
                new OA\Property(property: 'password_confirmation', type: 'string', example: 'new-password123'),
            ],
        ),
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Mot de passe modifié',
            content: new OA\JsonContent(ref: '#/components/schemas/Envelope', example: ['status' => 'success', 'message' => 'Password reset.', 'data' => null]),
        ),
        new OA\Response(ref: '#/components/responses/ValidationError', response: 422, description: 'Données invalides, ou jeton invalide ou expiré'),
    ],
)]
class AuthEndpoints {}
