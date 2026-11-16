<?php

namespace App\Livewire;

use App\Http\Requests\NoteRequest;
use App\Services\Contracts\NoteServiceInterface;
use App\Services\Contracts\TagServiceInterface;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Notes extends Component
{
    public $notes;

    public $text = '';

    public $tag_id = '';

    public $tags;

    protected NoteServiceInterface $noteService;

    protected TagServiceInterface $tagService;

    protected $listeners = ['tagCreated' => 'refreshTags'];

    public function boot(NoteServiceInterface $noteService, TagServiceInterface $tagService)
    {
        $this->noteService = $noteService;
        $this->tagService = $tagService;
    }

    protected function rules(): array
    {
        return (new NoteRequest)->rules();
    }

    public function mount()
    {
        $this->refreshTags();
        $this->loadNotes();
    }

    public function loadNotes()
    {
        $this->notes = $this->noteService->listForUser(Auth::user());
    }

    public function refreshTags()
    {
        $this->tags = $this->tagService->all();
    }

    public function save()
    {
        $this->noteService->create(Auth::user(), $this->validate());

        $this->text = '';
        $this->tag_id = '';

        $this->loadNotes();

        session()->flash('message', 'Note added.');
    }

    public function delete($noteId)
    {
        $this->noteService->delete(Auth::user(), $noteId);
        $this->loadNotes();
    }

    public function render()
    {
        return view('livewire.notes');
    }
}
