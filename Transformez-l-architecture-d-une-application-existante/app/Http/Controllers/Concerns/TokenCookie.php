<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;

trait TokenCookie
{
    protected function withTokenCookie(JsonResponse $response, string $token): JsonResponse
    {
        return $response->withCookie(cookie(
            name: config('jwt.cookie_key_name'),
            value: $token,
            minutes: config('jwt.ttl'),
            secure: config('session.secure'),
            httpOnly: true,
            sameSite: 'strict',
        ));
    }

    protected function withoutTokenCookie(JsonResponse $response): JsonResponse
    {
        return $response->withoutCookie(config('jwt.cookie_key_name'));
    }
}
