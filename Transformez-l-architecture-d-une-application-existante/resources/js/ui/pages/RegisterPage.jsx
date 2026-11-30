import { Link } from 'react-router';
import { useRegisterMutation } from '../../services/api';
import { fieldErrors, generalError } from '../../services/apiErrors';
import ErrorMessage from '../components/ErrorMessage';
import PageHeader from '../components/PageHeader';
import SubmitButton from '../components/SubmitButton';
import TextField from '../components/TextField';

export default function RegisterPage() {
    const [register, { error, isLoading }] = useRegisterMutation();
    const errors = fieldErrors(error);

    const handleSubmit = (event) => {
        event.preventDefault();
        register(Object.fromEntries(new FormData(event.currentTarget)));
    };

    return (
        <section className="space-y-6">
            <PageHeader title="Create an account" description="Enter your details below to create your account" />

            <form onSubmit={handleSubmit} className="space-y-4">
                <TextField label="Name" name="name" autoComplete="name" required error={errors.name?.[0]} />
                <TextField label="Email address" name="email" type="email" autoComplete="email" required error={errors.email?.[0]} />
                <TextField label="Password" name="password" type="password" autoComplete="new-password" required error={errors.password?.[0]} />
                <TextField label="Confirm password" name="password_confirmation" type="password" autoComplete="new-password" required />
                <ErrorMessage message={generalError(error)} />
                <SubmitButton disabled={isLoading}>Create account</SubmitButton>
            </form>

            <p className="text-center text-sm text-zinc-500">
                Already have an account? <Link to="/login" className="underline">Log in</Link>
            </p>
        </section>
    );
}
