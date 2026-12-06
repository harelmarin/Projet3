import { useId } from 'react';
import ErrorMessage from './ErrorMessage';
import { Input } from './ui/input';
import { Label } from './ui/label';

export default function FormField({ label, error, ...inputProps }) {
    const id = useId();

    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            <Input id={id} aria-invalid={Boolean(error)} {...inputProps} />
            <ErrorMessage message={error} />
        </div>
    );
}
