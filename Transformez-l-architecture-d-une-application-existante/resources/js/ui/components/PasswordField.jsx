import { Eye, EyeOff } from 'lucide-react';
import { useId, useState } from 'react';
import ErrorMessage from './ErrorMessage';
import { Button } from './ui/button';
import { Input } from './ui/input';
import { Label } from './ui/label';

export default function PasswordField({ label, error, children, ...inputProps }) {
    const id = useId();
    const [isVisible, setIsVisible] = useState(false);

    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            <div className="relative">
                <Input id={id} type={isVisible ? 'text' : 'password'} className="pr-10" aria-invalid={Boolean(error)} {...inputProps} />
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="absolute top-0 right-0"
                    aria-label={isVisible ? 'Hide password' : 'Show password'}
                    onClick={() => setIsVisible(!isVisible)}
                >
                    {isVisible ? <EyeOff /> : <Eye />}
                </Button>
            </div>
            {children}
            <ErrorMessage message={error} />
        </div>
    );
}
