import { useId } from 'react';
import ErrorMessage from './ErrorMessage';

export default function TextField({ label, error, ...inputProps }) {
    const id = useId();

    return (
        <div className="space-y-1">
            <label htmlFor={id} className="block text-sm font-medium">{label}</label>
            <input id={id} className="field" {...inputProps} />
            <ErrorMessage message={error} />
        </div>
    );
}
