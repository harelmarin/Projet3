import { Navigate, NavLink, Outlet } from 'react-router';
import { useGetUserQuery, useLogoutMutation } from '../../services/api';

const links = [
    { to: '/dashboard', label: 'Dashboard' },
    { to: '/settings', label: 'Settings' },
];

export default function AppLayout() {
    const { data: user, isLoading, isError } = useGetUserQuery();
    const [logout] = useLogoutMutation();

    if (isLoading) {
        return null;
    }

    if (isError) {
        return <Navigate to="/login" replace />;
    }

    return (
        <div className="min-h-screen lg:flex">
            <aside className="flex flex-col gap-6 border-zinc-200 bg-zinc-50 p-4 lg:w-64 lg:border-e dark:border-zinc-700 dark:bg-zinc-900">
                <p className="font-semibold">Renote</p>
                <nav className="flex flex-col gap-1">
                    {links.map(({ to, label }) => (
                        <NavLink key={to} to={to} className="rounded px-2 py-1 hover:bg-zinc-200 dark:hover:bg-zinc-700">
                            {label}
                        </NavLink>
                    ))}
                </nav>
                <div className="mt-auto space-y-2 text-sm">
                    <p className="font-semibold">{user.name}</p>
                    <p className="truncate text-zinc-500">{user.email}</p>
                    <button type="button" onClick={() => logout()} className="text-red-600 hover:underline">
                        Log Out
                    </button>
                </div>
            </aside>
            <main className="flex-1 p-6">
                <Outlet />
            </main>
        </div>
    );
}
