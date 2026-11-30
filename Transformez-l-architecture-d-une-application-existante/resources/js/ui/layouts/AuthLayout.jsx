import { Navigate, Outlet } from 'react-router';
import { useGetUserQuery } from '../../services/api';

export default function AuthLayout() {
    const { data: user, error, isLoading } = useGetUserQuery();

    if (user && !error) {
        return <Navigate to="/dashboard" replace />;
    }

    if (isLoading && !error) {
        return null;
    }

    return (
        <main className="flex min-h-screen items-center justify-center p-6">
            <div className="w-full max-w-sm space-y-6">
                <p className="text-center text-lg font-semibold">Renote</p>
                <Outlet />
            </div>
        </main>
    );
}
