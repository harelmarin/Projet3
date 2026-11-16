<?php

namespace App\Livewire;

use App\Http\Requests\StoreTagRequest;
use App\Services\Contracts\TagServiceInterface;
use Livewire\Component;

class TagForm extends Component
{
    public $name = '';

    protected TagServiceInterface $tagService;

    public function boot(TagServiceInterface $tagService)
    {
        $this->tagService = $tagService;
    }

    protected function rules(): array
    {
        return (new StoreTagRequest)->rules();
    }

    public function save()
    {
        $this->tagService->create($this->validate());

        $this->reset('name');

        $this->dispatch('tagCreated');

        session()->flash('message', 'Tag added!');
    }

    public function render()
    {
        return view('livewire.tag-form');
    }
}
