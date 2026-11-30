import { useState } from 'react';
import SubmitButton from './SubmitButton';
import TextField from './TextField';

export default function DeleteAccountForm({ errors, isSubmitting, onSubmit }) {
    const [isConfirming, setIsConfirming] = useState(false);

    const handleSubmit = (event) => {
        event.preventDefault();
        onSubmit(Object.fromEntries(new FormData(event.currentTarget)));
    };

    return (
        <section className="space-y-4">
            <header>
                <h2 className="font-semibold">Delete account</h2>
                <p className="text-sm text-zinc-500">Delete your account and all of its resources</p>
            </header>

            {isConfirming ? (
                <form onSubmit={handleSubmit} className="space-y-4 rounded border border-red-300 p-4">
                    <p className="font-semibold">Are you sure you want to delete your account?</p>
                    <p className="text-sm text-zinc-500">
                        Once your account is deleted, all of its resources and data will be permanently deleted.
                        Please enter your password to confirm you would like to permanently delete your account.
                    </p>
                    <TextField label="Password" name="password" type="password" autoComplete="current-password" error={errors.password?.[0]} />
                    <div className="flex justify-end gap-2">
                        <button type="button" onClick={() => setIsConfirming(false)} className="rounded border border-zinc-300 px-4 py-2">
                            Cancel
                        </button>
                        <SubmitButton variant="danger" disabled={isSubmitting}>Delete account</SubmitButton>
                    </div>
                </form>
            ) : (
                <button type="button" onClick={() => setIsConfirming(true)} className="rounded bg-red-600 px-4 py-2 text-white">
                    Delete account
                </button>
            )}
        </section>
    );
}
