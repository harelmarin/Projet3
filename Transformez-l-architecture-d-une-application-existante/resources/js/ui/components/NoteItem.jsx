import NoteForm from './NoteForm';

export default function NoteItem({ note, tags, isEditing, editErrors, isSaving, onEdit, onCancel, onUpdate, onDelete }) {
    if (isEditing) {
        return (
            <li className="rounded border border-zinc-200 p-3">
                <NoteForm
                    tags={tags}
                    errors={editErrors}
                    isSubmitting={isSaving}
                    submitLabel="Save"
                    defaultValues={{ text: note.text, tag_id: note.tag?.id }}
                    onSubmit={(values) => onUpdate(note.id, values)}
                    onCancel={onCancel}
                />
            </li>
        );
    }

    return (
        <li className="flex items-start justify-between gap-4 rounded border border-zinc-200 p-3">
            <div>
                <p>{note.text}</p>
                <small className="text-zinc-500">Tag: {note.tag?.name ?? '—'}</small>
            </div>
            <div className="flex gap-3 text-sm">
                <button type="button" onClick={() => onEdit(note.id)} className="text-blue-600 hover:underline">
                    Edit
                </button>
                <button type="button" onClick={() => onDelete(note.id)} className="text-red-600 hover:underline">
                    Delete
                </button>
            </div>
        </li>
    );
}
