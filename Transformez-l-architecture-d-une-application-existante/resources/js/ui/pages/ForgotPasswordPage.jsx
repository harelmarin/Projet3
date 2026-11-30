import { Link } from 'react-router';
import { useForgotPasswordMutation } from '../../services/api';
import { fieldErrors, generalError } from '../../services/apiErrors';
import ErrorMessage from '../components/ErrorMessage';
import PageHeader from '../components/PageHeader';
import StatusMessage from '../components/StatusMessage';
import SubmitButton from '../components/SubmitButton';
import TextField from '../components/TextField';

export default function ForgotPasswordPage() {
    const [forgotPassword, { error, isLoading, isSuccess }] = useForgotPasswordMutation();

    const handleSubmit = (event) => {
        event.preventDefault();
        forgotPassword(Object.fromEntries(new FormData(event.currentTarget)));
    };

    return (
        <section className="space-y-6">
            <PageHeader title="Forgot password" description="Enter your email to receive a password reset link" />
            <StatusMessage message={isSuccess && 'A reset link will be sent if the account exists.'} />

            <form onSubmit={handleSubmit} className="space-y-4">
                <TextField label="Email Address" name="email" type="email" autoComplete="email" required error={fieldErrors(error).email?.[0]} />
                <ErrorMessage message={generalError(error)} />
                <SubmitButton disabled={isLoading}>Email password reset link</SubmitButton>
            </form>

            <p className="text-center text-sm text-zinc-500">
                Or, return to <Link to="/login" className="underline">log in</Link>
            </p>
        </section>
    );
}
