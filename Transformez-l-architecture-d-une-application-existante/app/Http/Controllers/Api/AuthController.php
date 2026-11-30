<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Concerns\TokenCookie;
use App\Http\Controllers\Controller;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Http\Resources\UserResource;
use App\Services\Contracts\AuthServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    use ApiResponse, TokenCookie;

    public function __construct(private readonly AuthServiceInterface $authService) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $token = $this->authService->register($request->validated());

        return $this->withTokenCookie($this->success([
            'token' => $token,
            'user' => new UserResource($request->user('api')),
        ], 'Registered.', 201), $token);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $token = $this->authService->login($request->email, $request->password);

        return $this->withTokenCookie($this->success([
            'token' => $token,
            'user' => new UserResource($request->user('api')),
        ], 'Logged in.'), $token);
    }

    public function logout(): JsonResponse
    {
        $this->authService->logout();

        return $this->withoutTokenCookie($this->success(null, 'Logged out.'));
    }

    public function user(Request $request): JsonResponse
    {
        return $this->success(new UserResource($request->user()));
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $this->authService->sendPasswordResetLink($request->email);

        return $this->success(null, 'A reset link will be sent if the account exists.');
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $this->authService->resetPassword($request->only('token', 'email', 'password', 'password_confirmation'));

        return $this->success(null, 'Password reset.');
    }
}
