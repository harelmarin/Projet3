import { useDeleteAccountMutation, useGetUserQuery, useUpdateProfileMutation } from '../../services/api';
import { fieldErrors } from '../../services/apiErrors';
import DeleteAccountForm from '../components/DeleteAccountForm';
import PageHeader from '../components/PageHeader';
import StatusMessage from '../components/StatusMessage';
import SubmitButton from '../components/SubmitButton';
import TextField from '../components/TextField';

export default function ProfilePage() {
    const { data: user } = useGetUserQuery();
    const [updateProfile, { error, isLoading, isSuccess }] = useUpdateProfileMutation();
    const [deleteAccount, deleteState] = useDeleteAccountMutation();
    const errors = fieldErrors(error);

    const handleSubmit = (event) => {
        event.preventDefault();
        updateProfile(Object.fromEntries(new FormData(event.currentTarget)));
    };

    return (
        <>
            <section className="space-y-6">
                <PageHeader title="Profile" description="Update your name and email address" />
                <form onSubmit={handleSubmit} className="space-y-4">
                    <TextField label="Name" name="name" autoComplete="name" required defaultValue={user.name} error={errors.name?.[0]} />
                    <TextField label="Email" name="email" type="email" autoComplete="email" required defaultValue={user.email} error={errors.email?.[0]} />
                    <div className="flex items-center gap-4">
                        <SubmitButton disabled={isLoading}>Save</SubmitButton>
                        <StatusMessage message={isSuccess && 'Saved.'} />
                    </div>
                </form>
            </section>

            <DeleteAccountForm errors={fieldErrors(deleteState.error)} isSubmitting={deleteState.isLoading} onSubmit={deleteAccount} />
        </>
    );
}
