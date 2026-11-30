import { Link, useLocation } from 'react-router';
import { useLoginMutation } from '../../services/api';
import { fieldErrors, generalError } from '../../services/apiErrors';
import ErrorMessage from '../components/ErrorMessage';
import PageHeader from '../components/PageHeader';
import StatusMessage from '../components/StatusMessage';
import SubmitButton from '../components/SubmitButton';
import TextField from '../components/TextField';

export default function LoginPage() {
    const { state } = useLocation();
    const [login, { error, isLoading }] = useLoginMutation();
    const errors = fieldErrors(error);

    const handleSubmit = (event) => {
        event.preventDefault();
        login(Object.fromEntries(new FormData(event.currentTarget)));
    };

    return (
        <section className="space-y-6">
            <PageHeader title="Log in to your account" description="Enter your email and password below to log in" />
            <StatusMessage message={state?.status} />

            <form onSubmit={handleSubmit} className="space-y-4">
                <TextField label="Email address" name="email" type="email" autoComplete="email" required error={errors.email?.[0]} />
                <TextField label="Password" name="password" type="password" autoComplete="current-password" required error={errors.password?.[0]} />
                <Link to="/forgot-password" className="block text-sm underline">Forgot your password?</Link>
                <ErrorMessage message={generalError(error)} />
                <SubmitButton disabled={isLoading}>Log in</SubmitButton>
            </form>

            <p className="text-center text-sm text-zinc-500">
                Don't have an account? <Link to="/register" className="underline">Sign up</Link>
            </p>
        </section>
    );
}
