<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTagRequest;
use App\Http\Resources\TagResource;
use App\Services\Contracts\TagServiceInterface;
use Illuminate\Http\JsonResponse;

class TagController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly TagServiceInterface $tagService) {}

    public function index(): JsonResponse
    {
        return $this->success(TagResource::collection($this->tagService->all()), 'Tags retrieved.');
    }

    public function store(StoreTagRequest $request): JsonResponse
    {
        $tag = $this->tagService->create($request->validated());

        return $this->success(new TagResource($tag), 'Tag created.', 201);
    }
}
