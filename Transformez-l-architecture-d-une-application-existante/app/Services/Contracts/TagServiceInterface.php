<?php

namespace App\Services\Contracts;

use App\Models\Tag;
use Illuminate\Database\Eloquent\Collection;

interface TagServiceInterface
{
    /**
     * @return Collection<int, Tag>
     */
    public function all(): Collection;

    /**
     * @param  array{name: string}  $data
     */
    public function create(array $data): Tag;
}
