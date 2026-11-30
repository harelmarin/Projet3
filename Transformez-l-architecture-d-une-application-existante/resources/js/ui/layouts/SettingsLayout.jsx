import { NavLink, Outlet } from 'react-router';
import PageHeader from '../components/PageHeader';

const links = [
    { to: 'profile', label: 'Profile' },
    { to: 'password', label: 'Password' },
    { to: 'appearance', label: 'Appearance' },
];

export default function SettingsLayout() {
    return (
        <div className="space-y-6">
            <PageHeader title="Settings" description="Manage your profile and account settings" />
            <div className="flex gap-10 max-md:flex-col">
                <nav className="flex flex-col gap-1 md:w-48">
                    {links.map(({ to, label }) => (
                        <NavLink key={to} to={to} className="rounded px-2 py-1 hover:bg-zinc-200 dark:hover:bg-zinc-700">
                            {label}
                        </NavLink>
                    ))}
                </nav>
                <div className="max-w-lg flex-1 space-y-10">
                    <Outlet />
                </div>
            </div>
        </div>
    );
}
