import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { failure, mockApi, renderApp, success } from '../../testUtils';

const user = { id: 1, name: 'Test User', email: 'test@example.com' };

afterEach(() => {
    localStorage.clear();
    document.documentElement.classList.remove('dark');
});

test('settings open on the profile, filled with the user', async () => {
    mockApi({ 'GET /user': [success(user)] });

    renderApp('/settings');

    expect(await screen.findByLabelText('Name')).toHaveValue('Test User');
    expect(screen.getByLabelText('Email')).toHaveValue('test@example.com');
});

test('the profile can be updated', async () => {
    mockApi({
        'GET /user': [success(user), success({ ...user, name: 'Marie' })],
        'PUT /user': [success({ ...user, name: 'Marie' })],
    });
    renderApp('/settings/profile');

    await userEvent.clear(await screen.findByLabelText('Name'));
    await userEvent.type(screen.getByLabelText('Name'), 'Marie');
    await userEvent.click(screen.getByRole('button', { name: 'Save' }));

    expect(await screen.findByRole('status')).toHaveTextContent('Saved.');
    expect(await screen.findByText('Marie')).toBeInTheDocument();
});

test('a wrong current password is reported', async () => {
    mockApi({
        'GET /user': [success(user)],
        'PUT /user/password': [failure(422, 'The given data was invalid.', { current_password: ['The password is incorrect.'] })],
    });
    renderApp('/settings/password');

    await userEvent.type(await screen.findByLabelText('Current password'), 'wrong');
    await userEvent.type(screen.getByLabelText('New password'), 'new-password');
    await userEvent.type(screen.getByLabelText('Confirm Password'), 'new-password');
    await userEvent.click(screen.getByRole('button', { name: 'Save' }));

    expect(await screen.findByText('The password is incorrect.')).toBeInTheDocument();
});

test('deleting the account with a wrong password keeps the user logged in', async () => {
    mockApi({
        'GET /user': [success(user)],
        'DELETE /user': [failure(422, 'The given data was invalid.', { password: ['The password is incorrect.'] })],
    });
    renderApp('/settings/profile');

    await userEvent.click(await screen.findByRole('button', { name: 'Delete account' }));
    await userEvent.type(screen.getByLabelText('Password'), 'wrong');
    await userEvent.click(screen.getByRole('button', { name: 'Delete account' }));

    expect(await screen.findByText('The password is incorrect.')).toBeInTheDocument();
    expect(screen.getByText('Test User')).toBeInTheDocument();
});

test('deleting the account goes back to the login page', async () => {
    mockApi({
        'GET /user': [success(user), failure(401, 'Unauthenticated.')],
        'DELETE /user': [success(null)],
    });
    renderApp('/settings/profile');

    await userEvent.click(await screen.findByRole('button', { name: 'Delete account' }));
    await userEvent.type(screen.getByLabelText('Password'), 'password');
    await userEvent.click(screen.getByRole('button', { name: 'Delete account' }));

    expect(await screen.findByRole('heading', { name: 'Log in to your account' })).toBeInTheDocument();
});

test('choosing the dark theme applies and remembers it', async () => {
    mockApi({ 'GET /user': [success(user)] });
    renderApp('/settings/appearance');

    await userEvent.click(await screen.findByRole('button', { name: 'dark' }));

    expect(document.documentElement).toHaveClass('dark');
    expect(localStorage.getItem('appearance')).toBe('dark');
    expect(screen.getByRole('button', { name: 'dark' })).toHaveAttribute('aria-pressed', 'true');
});
