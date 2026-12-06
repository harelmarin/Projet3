import { zodResolver } from '@hookform/resolvers/zod';
import { useForm } from 'react-hook-form';
import { Link } from 'react-router';
import { useForgotPasswordMutation } from '../../services/api';
import { generalError, showFieldErrors } from '../../services/apiErrors';
import { forgotPasswordSchema } from '../../services/authSchemas';
import ErrorMessage from '../components/ErrorMessage';
import FormField from '../components/FormField';
import PageHeader from '../components/PageHeader';
import StatusMessage from '../components/StatusMessage';
import { Button } from '../components/ui/button';

export default function ForgotPasswordPage() {
    const [forgotPassword, { error, isSuccess }] = useForgotPasswordMutation();
    const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm({ resolver: zodResolver(forgotPasswordSchema) });

    const onSubmit = async (values) => {
        const result = await forgotPassword(values);
        showFieldErrors(result.error, setError);
    };

    return (
        <section className="space-y-6">
            <PageHeader title="Forgot password" description="Enter your email to receive a password reset link" />
            <StatusMessage message={isSuccess && 'A reset link will be sent if the account exists.'} />

            <form onSubmit={handleSubmit(onSubmit)} noValidate className="space-y-4">
                <FormField label="Email Address" type="email" autoComplete="email" error={errors.email?.message} {...register('email')} />
                <ErrorMessage message={generalError(error)} />
                <Button type="submit" className="w-full" disabled={isSubmitting}>Email password reset link</Button>
            </form>

            <p className="text-center text-sm text-muted-foreground">
                Or, return to <Link to="/login" className="underline">log in</Link>
            </p>
        </section>
    );
}
