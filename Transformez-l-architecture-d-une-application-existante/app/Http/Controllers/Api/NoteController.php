<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\NoteRequest;
use App\Http\Resources\NoteResource;
use App\Services\Contracts\NoteServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NoteController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly NoteServiceInterface $noteService) {}

    public function index(Request $request): JsonResponse
    {
        $notes = $this->noteService->listForUser($request->user());

        return $this->success(NoteResource::collection($notes), 'Notes retrieved.');
    }

    public function store(NoteRequest $request): JsonResponse
    {
        $note = $this->noteService->create($request->user(), $request->validated());

        return $this->success(new NoteResource($note), 'Note created.', 201);
    }

    public function update(NoteRequest $request, int $id): JsonResponse
    {
        $note = $this->noteService->update($request->user(), $id, $request->validated());

        return $this->success(new NoteResource($note), 'Note updated.');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->noteService->delete($request->user(), $id);

        return $this->success(null, 'Note deleted.');
    }
}
