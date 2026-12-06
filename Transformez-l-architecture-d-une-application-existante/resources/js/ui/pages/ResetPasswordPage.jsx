import { zodResolver } from '@hookform/resolvers/zod';
import { useForm } from 'react-hook-form';
import { useNavigate, useParams, useSearchParams } from 'react-router';
import { useResetPasswordMutation } from '../../services/api';
import { generalError, showFieldErrors } from '../../services/apiErrors';
import { resetPasswordSchema } from '../../services/authSchemas';
import { usePasswordStrength } from '../../services/passwordStrength';
import ErrorMessage from '../components/ErrorMessage';
import FormField from '../components/FormField';
import PageHeader from '../components/PageHeader';
import PasswordField from '../components/PasswordField';
import PasswordStrength from '../components/PasswordStrength';
import { Button } from '../components/ui/button';

export default function ResetPasswordPage() {
    const { token } = useParams();
    const [searchParams] = useSearchParams();
    const navigate = useNavigate();
    const [resetPassword, { error }] = useResetPasswordMutation();
    const { register, handleSubmit, setError, watch, formState: { errors, isSubmitting } } = useForm({
        resolver: zodResolver(resetPasswordSchema),
        defaultValues: { email: searchParams.get('email') ?? '' },
    });
    const strength = usePasswordStrength(watch('password'));

    const onSubmit = async (values) => {
        const result = await resetPassword({ token, ...values });

        if (result.error) {
            showFieldErrors(result.error, setError);
        } else {
            navigate('/login', { state: { status: 'Your password has been reset.' } });
        }
    };

    return (
        <section className="space-y-6">
            <PageHeader title="Reset password" description="Please enter your new password below" />

            <form onSubmit={handleSubmit(onSubmit)} noValidate className="space-y-4">
                <FormField label="Email" type="email" autoComplete="email" error={errors.email?.message} {...register('email')} />
                <PasswordField label="Password" autoComplete="new-password" error={errors.password?.message} {...register('password')}>
                    <PasswordStrength strength={strength} />
                </PasswordField>
                <PasswordField label="Confirm password" autoComplete="new-password" error={errors.password_confirmation?.message} {...register('password_confirmation')} />
                <ErrorMessage message={generalError(error)} />
                <Button type="submit" className="w-full" disabled={isSubmitting}>Reset password</Button>
            </form>
        </section>
    );
}
