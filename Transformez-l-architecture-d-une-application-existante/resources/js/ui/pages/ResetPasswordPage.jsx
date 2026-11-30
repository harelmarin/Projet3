import { useNavigate, useParams, useSearchParams } from 'react-router';
import { useResetPasswordMutation } from '../../services/api';
import { fieldErrors, generalError } from '../../services/apiErrors';
import ErrorMessage from '../components/ErrorMessage';
import PageHeader from '../components/PageHeader';
import SubmitButton from '../components/SubmitButton';
import TextField from '../components/TextField';

export default function ResetPasswordPage() {
    const { token } = useParams();
    const [searchParams] = useSearchParams();
    const navigate = useNavigate();
    const [resetPassword, { error, isLoading }] = useResetPasswordMutation();
    const errors = fieldErrors(error);

    const handleSubmit = async (event) => {
        event.preventDefault();
        const result = await resetPassword({ token, ...Object.fromEntries(new FormData(event.currentTarget)) });

        if (!result.error) {
            navigate('/login', { state: { status: 'Your password has been reset.' } });
        }
    };

    return (
        <section className="space-y-6">
            <PageHeader title="Reset password" description="Please enter your new password below" />

            <form onSubmit={handleSubmit} className="space-y-4">
                <TextField label="Email" name="email" type="email" autoComplete="email" required defaultValue={searchParams.get('email') ?? ''} error={errors.email?.[0]} />
                <TextField label="Password" name="password" type="password" autoComplete="new-password" required error={errors.password?.[0]} />
                <TextField label="Confirm password" name="password_confirmation" type="password" autoComplete="new-password" required />
                <ErrorMessage message={generalError(error)} />
                <SubmitButton disabled={isLoading}>Reset password</SubmitButton>
            </form>
        </section>
    );
}
