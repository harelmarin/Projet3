import { Link } from 'react-router';
import { useGetUserQuery } from '../../services/api';

export default function HomePage() {
    const { data: user } = useGetUserQuery();

    return (
        <main className="mx-auto flex min-h-screen max-w-2xl flex-col justify-center gap-6 p-6">
            <nav className="flex justify-end gap-4 text-sm">
                {user ? (
                    <Link to="/dashboard" className="underline">Dashboard</Link>
                ) : (
                    <>
                        <Link to="/login" className="underline">Log in</Link>
                        <Link to="/register" className="underline">Register</Link>
                    </>
                )}
            </nav>
            <h1 className="text-2xl font-semibold">Renote</h1>
            <p className="text-zinc-500">
                Renote is the best application to take notes. Create, save, delete your notes. Add tags to your notes.
            </p>
        </main>
    );
}
