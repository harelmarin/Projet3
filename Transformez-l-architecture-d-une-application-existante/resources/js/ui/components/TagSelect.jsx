import ErrorMessage from './ErrorMessage';

export default function TagSelect({ tags, defaultValue = '', error }) {
    return (
        <div className="space-y-1">
            <select name="tag_id" aria-label="Tag" defaultValue={defaultValue} className="field">
                <option value="">-- Select Tag --</option>
                {tags.map((tag) => (
                    <option key={tag.id} value={tag.id}>{tag.name}</option>
                ))}
            </select>
            <ErrorMessage message={error} />
        </div>
    );
}
