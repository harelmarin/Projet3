import { useState } from 'react';
import {
    useAddNoteMutation,
    useAddTagMutation,
    useDeleteNoteMutation,
    useGetNotesQuery,
    useGetTagsQuery,
    useUpdateNoteMutation,
} from '../../services/api';
import { fieldErrors } from '../../services/apiErrors';
import NoteForm from '../components/NoteForm';
import NoteList from '../components/NoteList';
import StatusMessage from '../components/StatusMessage';
import TagForm from '../components/TagForm';

export default function NotesPage() {
    const { data: notes = [], isLoading } = useGetNotesQuery();
    const { data: tags = [] } = useGetTagsQuery();
    const [addNote, addNoteState] = useAddNoteMutation();
    const [updateNote, updateNoteState] = useUpdateNoteMutation();
    const [deleteNote] = useDeleteNoteMutation();
    const [addTag, addTagState] = useAddTagMutation();
    const [editingId, setEditingId] = useState(null);

    const startEditing = (id) => {
        updateNoteState.reset();
        setEditingId(id);
    };

    const saveNote = async (id, values) => {
        const result = await updateNote({ id, ...values });

        if (!result.error) {
            setEditingId(null);
        }

        return result;
    };

    return (
        <div className="space-y-6">
            <section className="space-y-4 rounded-xl border border-zinc-200 p-4">
                <StatusMessage message={addNoteState.isSuccess && 'Note added.'} />
                <NoteForm
                    tags={tags}
                    errors={fieldErrors(addNoteState.error)}
                    isSubmitting={addNoteState.isLoading}
                    submitLabel="Add Note"
                    onSubmit={addNote}
                />

                <hr />

                <h2 className="text-xl font-bold">Your Notes</h2>
                {isLoading ? (
                    <p className="text-zinc-500">Loading...</p>
                ) : (
                    <NoteList
                        notes={notes}
                        tags={tags}
                        editingId={editingId}
                        editErrors={fieldErrors(updateNoteState.error)}
                        isSaving={updateNoteState.isLoading}
                        onEdit={startEditing}
                        onCancel={() => setEditingId(null)}
                        onUpdate={saveNote}
                        onDelete={deleteNote}
                    />
                )}
            </section>

            <section className="space-y-4 rounded-xl border border-zinc-200 p-4">
                <h2 className="text-xl font-bold">Add a tag</h2>
                <StatusMessage message={addTagState.isSuccess && 'Tag added!'} />
                <TagForm errors={fieldErrors(addTagState.error)} isSubmitting={addTagState.isLoading} onSubmit={addTag} />
            </section>
        </div>
    );
}
