<?php

namespace App\Services;

use App\Models\Tag;
use App\Services\Contracts\TagServiceInterface;
use Illuminate\Database\Eloquent\Collection;

class TagService implements TagServiceInterface
{
    public function __construct(private readonly Tag $tag) {}

    public function all(): Collection
    {
        return $this->tag->newQuery()->get();
    }

    public function create(array $data): Tag
    {
        return $this->tag->newQuery()->create($data);
    }
}
