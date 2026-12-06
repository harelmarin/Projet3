import { Link, Navigate, Outlet } from 'react-router';
import { useGetUserQuery } from '../../services/api';
import { Card, CardContent } from '../components/ui/card';

export default function AuthLayout() {
    const { data: user, error, isLoading } = useGetUserQuery();

    if (user && !error) {
        return <Navigate to="/dashboard" replace />;
    }

    if (isLoading && !error) {
        return null;
    }

    return (
        <main className="flex min-h-screen items-center justify-center bg-muted p-6">
            <div className="w-full max-w-sm space-y-6">
                <Link to="/" className="flex items-center justify-center gap-2 text-lg font-semibold">
                    <span className="flex size-8 items-center justify-center rounded-md bg-primary text-primary-foreground">R</span>
                    Renote
                </Link>
                <Card>
                    <CardContent>
                        <Outlet />
                    </CardContent>
                </Card>
            </div>
        </main>
    );
}
