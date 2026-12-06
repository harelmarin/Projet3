import { zodResolver } from '@hookform/resolvers/zod';
import { useForm } from 'react-hook-form';
import { Link } from 'react-router';
import { useRegisterMutation } from '../../services/api';
import { generalError, showFieldErrors } from '../../services/apiErrors';
import { registerSchema } from '../../services/authSchemas';
import { usePasswordStrength } from '../../services/passwordStrength';
import ErrorMessage from '../components/ErrorMessage';
import FormField from '../components/FormField';
import PageHeader from '../components/PageHeader';
import PasswordField from '../components/PasswordField';
import PasswordStrength from '../components/PasswordStrength';
import { Button } from '../components/ui/button';

export default function RegisterPage() {
    const [registerAccount, { error }] = useRegisterMutation();
    const { register, handleSubmit, setError, watch, formState: { errors, isSubmitting } } = useForm({ resolver: zodResolver(registerSchema) });
    const strength = usePasswordStrength(watch('password'));

    const onSubmit = async (values) => {
        const result = await registerAccount(values);
        showFieldErrors(result.error, setError);
    };

    return (
        <section className="space-y-6">
            <PageHeader title="Create an account" description="Enter your details below to create your account" />

            <form onSubmit={handleSubmit(onSubmit)} noValidate className="space-y-4">
                <FormField label="Name" autoComplete="name" error={errors.name?.message} {...register('name')} />
                <FormField label="Email address" type="email" autoComplete="email" error={errors.email?.message} {...register('email')} />
                <PasswordField label="Password" autoComplete="new-password" error={errors.password?.message} {...register('password')}>
                    <PasswordStrength strength={strength} />
                </PasswordField>
                <PasswordField label="Confirm password" autoComplete="new-password" error={errors.password_confirmation?.message} {...register('password_confirmation')} />
                <ErrorMessage message={generalError(error)} />
                <Button type="submit" className="w-full" disabled={isSubmitting}>Create account</Button>
            </form>

            <p className="text-center text-sm text-muted-foreground">
                Already have an account? <Link to="/login" className="underline">Log in</Link>
            </p>
        </section>
    );
}
