import { useUpdatePasswordMutation } from '../../services/api';
import { fieldErrors } from '../../services/apiErrors';
import PageHeader from '../components/PageHeader';
import StatusMessage from '../components/StatusMessage';
import SubmitButton from '../components/SubmitButton';
import TextField from '../components/TextField';

export default function PasswordPage() {
    const [updatePassword, { error, isLoading, isSuccess }] = useUpdatePasswordMutation();
    const errors = fieldErrors(error);

    const handleSubmit = async (event) => {
        event.preventDefault();
        const form = event.currentTarget;
        const result = await updatePassword(Object.fromEntries(new FormData(form)));

        if (!result.error) {
            form.reset();
        }
    };

    return (
        <section className="space-y-6">
            <PageHeader title="Update password" description="Ensure your account is using a long, random password to stay secure" />
            <form onSubmit={handleSubmit} className="space-y-4">
                <TextField label="Current password" name="current_password" type="password" autoComplete="current-password" required error={errors.current_password?.[0]} />
                <TextField label="New password" name="password" type="password" autoComplete="new-password" required error={errors.password?.[0]} />
                <TextField label="Confirm Password" name="password_confirmation" type="password" autoComplete="new-password" required />
                <div className="flex items-center gap-4">
                    <SubmitButton disabled={isLoading}>Save</SubmitButton>
                    <StatusMessage message={isSuccess && 'Saved.'} />
                </div>
            </form>
        </section>
    );
}
