import { createBrowserRouter, Navigate } from 'react-router';
import AppLayout from './ui/layouts/AppLayout';
import AuthLayout from './ui/layouts/AuthLayout';
import SettingsLayout from './ui/layouts/SettingsLayout';
import AppearancePage from './ui/pages/AppearancePage';
import ForgotPasswordPage from './ui/pages/ForgotPasswordPage';
import HomePage from './ui/pages/HomePage';
import LoginPage from './ui/pages/LoginPage';
import NotesPage from './ui/pages/NotesPage';
import PasswordPage from './ui/pages/PasswordPage';
import ProfilePage from './ui/pages/ProfilePage';
import RegisterPage from './ui/pages/RegisterPage';
import ResetPasswordPage from './ui/pages/ResetPasswordPage';

export const routes = [
    { index: true, element: <HomePage /> },
    {
        element: <AuthLayout />,
        children: [
            { path: 'login', element: <LoginPage /> },
            { path: 'register', element: <RegisterPage /> },
            { path: 'forgot-password', element: <ForgotPasswordPage /> },
            { path: 'reset-password/:token', element: <ResetPasswordPage /> },
        ],
    },
    {
        element: <AppLayout />,
        children: [
            { path: 'dashboard', element: <NotesPage /> },
            {
                path: 'settings',
                element: <SettingsLayout />,
                children: [
                    { index: true, element: <Navigate to="profile" replace /> },
                    { path: 'profile', element: <ProfilePage /> },
                    { path: 'password', element: <PasswordPage /> },
                    { path: 'appearance', element: <AppearancePage /> },
                ],
            },
        ],
    },
    { path: '*', element: <Navigate to="/dashboard" replace /> },
];

export const createRouter = (basename) => createBrowserRouter(routes, { basename });
