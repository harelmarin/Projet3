import ErrorMessage from './ErrorMessage';
import SubmitButton from './SubmitButton';

export default function TagForm({ errors, isSubmitting, onSubmit }) {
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
            <input type="text" name="name" aria-label="Tag name" placeholder="New tag name" className="field" />
            <ErrorMessage message={errors.name?.[0]} />
            <SubmitButton disabled={isSubmitting}>Add Tag</SubmitButton>
        </form>
    );
}
