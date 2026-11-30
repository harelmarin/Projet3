import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { failure, mockApi, renderApp, success } from '../../testUtils';

const user = { id: 1, name: 'Test User', email: 'test@example.com' };

test('the layout shows the connected user', async () => {
    mockApi({ 'GET /user': [success(user)] });

    renderApp('/dashboard');

    expect(await screen.findByText('Test User')).toBeInTheDocument();
    expect(screen.getByText('test@example.com')).toBeInTheDocument();
});

test('logging out goes back to the login page', async () => {
    mockApi({
        'GET /user': [success(user), failure(401, 'Unauthenticated.')],
        'POST /logout': [success(null)],
    });
    renderApp('/dashboard');

    await userEvent.click(await screen.findByRole('button', { name: 'Log Out' }));

    expect(await screen.findByRole('heading', { name: 'Log in to your account' })).toBeInTheDocument();
});
