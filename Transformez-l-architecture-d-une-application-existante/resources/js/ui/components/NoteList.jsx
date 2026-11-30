import NoteItem from './NoteItem';

export default function NoteList({ notes, editingId, ...itemProps }) {
    if (notes.length === 0) {
        return <p className="text-zinc-500">You have no notes yet.</p>;
    }

    return (
        <ul className="space-y-2">
            {notes.map((note) => (
                <NoteItem key={note.id} note={note} isEditing={note.id === editingId} {...itemProps} />
            ))}
        </ul>
    );
}
