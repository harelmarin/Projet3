import { zodResolver } from '@hookform/resolvers/zod';
import { useForm } from 'react-hook-form';
import { Link, useLocation } from 'react-router';
import { useLoginMutation } from '../../services/api';
import { generalError, showFieldErrors } from '../../services/apiErrors';
import { loginSchema } from '../../services/authSchemas';
import ErrorMessage from '../components/ErrorMessage';
import FormField from '../components/FormField';
import PageHeader from '../components/PageHeader';
import PasswordField from '../components/PasswordField';
import StatusMessage from '../components/StatusMessage';
import { Button } from '../components/ui/button';

export default function LoginPage() {
    const { state } = useLocation();
    const [login, { error }] = useLoginMutation();
    const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm({ resolver: zodResolver(loginSchema) });

    const onSubmit = async (values) => {
        const result = await login(values);
        showFieldErrors(result.error, setError);
    };

    return (
        <section className="space-y-6">
            <PageHeader title="Log in to your account" description="Enter your email and password below to log in" />
            <StatusMessage message={state?.status} />

            <form onSubmit={handleSubmit(onSubmit)} noValidate className="space-y-4">
                <FormField label="Email address" type="email" autoComplete="email" error={errors.email?.message} {...register('email')} />
                <PasswordField label="Password" autoComplete="current-password" error={errors.password?.message} {...register('password')} />
                <Link to="/forgot-password" className="block text-sm underline">Forgot your password?</Link>
                <ErrorMessage message={generalError(error)} />
                <Button type="submit" className="w-full" disabled={isSubmitting}>Log in</Button>
            </form>

            <p className="text-center text-sm text-muted-foreground">
                Don't have an account? <Link to="/register" className="underline">Sign up</Link>
            </p>
        </section>
    );
}
