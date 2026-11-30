<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Concerns\TokenCookie;
use App\Http\Controllers\Controller;
use App\Http\Requests\DeleteAccountRequest;
use App\Http\Requests\UpdatePasswordRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Services\Contracts\AuthServiceInterface;
use App\Services\Contracts\ProfileServiceInterface;
use Illuminate\Http\JsonResponse;

class ProfileController extends Controller
{
    use ApiResponse, TokenCookie;

    public function __construct(
        private readonly ProfileServiceInterface $profileService,
        private readonly AuthServiceInterface $authService,
    ) {}

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $this->profileService->update($request->user(), $request->validated());

        return $this->success(new UserResource($user), 'Profile updated.');
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $this->profileService->updatePassword($request->user(), $request->validated('password'));

        return $this->success(null, 'Password updated.');
    }

    public function destroy(DeleteAccountRequest $request): JsonResponse
    {
        $user = $request->user();

        $this->authService->logout();
        $this->profileService->delete($user);

        return $this->withoutTokenCookie($this->success(null, 'Account deleted.'));
    }
}
