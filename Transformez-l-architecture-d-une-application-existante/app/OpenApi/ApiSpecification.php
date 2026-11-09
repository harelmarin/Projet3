<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    title: 'Renote API',
    description: 'API REST de Renote. Toutes les réponses, erreurs comprises, suivent le format { status, message, data }.',
)]
#[OA\Server(url: '/', description: 'Serveur courant')]
#[OA\SecurityScheme(
    securityScheme: 'bearerAuth',
    type: 'http',
    description: 'Jeton obtenu avec POST /api/login.',
    scheme: 'bearer',
)]
#[OA\Tag(name: 'Authentification')]
#[OA\Tag(name: 'Notes')]
#[OA\Tag(name: 'Tags')]
class ApiSpecification {}
