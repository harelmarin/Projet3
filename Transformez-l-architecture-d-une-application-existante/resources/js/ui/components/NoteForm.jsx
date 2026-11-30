import ErrorMessage from './ErrorMessage';
import SubmitButton from './SubmitButton';
import TagSelect from './TagSelect';

export default function NoteForm({ tags, errors, isSubmitting, submitLabel, defaultValues = {}, onSubmit, onCancel }) {
    const handleSubmit = async (event) => {
        event.preventDefault();
        const form = event.currentTarget;
        const result = await onSubmit(Object.fromEntries(new FormData(form)));

        if (!result.error) {
            form.reset();
        }
    };

    return (
        <form onSubmit={handleSubmit} className="space-y-2">
            <textarea name="text" aria-label="Note" placeholder="Write your note..." defaultValue={defaultValues.text} className="field" />
            <ErrorMessage message={errors.text?.[0]} />
            <TagSelect tags={tags} defaultValue={defaultValues.tag_id} error={errors.tag_id?.[0]} />
            <div className="flex gap-2">
                <SubmitButton disabled={isSubmitting}>{submitLabel}</SubmitButton>
                {onCancel && (
                    <button type="button" onClick={onCancel} className="rounded border border-zinc-300 px-4 py-2">
                        Cancel
                    </button>
                )}
            </div>
        </form>
    );
}
