<?php

namespace App\Exceptions;

use App\Http\Controllers\Concerns\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ApiExceptionRenderer
{
    use ApiResponse;

    public function render(Throwable $exception): JsonResponse
    {
        return match (true) {
            $exception instanceof ValidationException => $this->error(
                'The given data was invalid.',
                Response::HTTP_UNPROCESSABLE_ENTITY,
                ['errors' => $exception->errors()],
            ),
            $exception instanceof AuthenticationException => $this->error(
                'Unauthenticated.',
                Response::HTTP_UNAUTHORIZED,
            ),
            $exception instanceof ModelNotFoundException => $this->error(
                Response::$statusTexts[Response::HTTP_NOT_FOUND],
                Response::HTTP_NOT_FOUND,
            ),
            $exception instanceof HttpExceptionInterface => $this->error(
                Response::$statusTexts[$exception->getStatusCode()] ?? 'Error',
                $exception->getStatusCode(),
            ),
            default => $this->error(
                'Server error.',
                Response::HTTP_INTERNAL_SERVER_ERROR,
            ),
        };
    }
}
