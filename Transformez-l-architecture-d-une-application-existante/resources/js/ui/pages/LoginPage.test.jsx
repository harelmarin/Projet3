import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { failure, mockApi, renderApp, success } from '../../testUtils';

const user = { id: 1, name: 'Test User', email: 'test@example.com' };

const fillAndSubmit = async (email, password) => {
    await userEvent.type(await screen.findByLabelText('Email address'), email);
    await userEvent.type(screen.getByLabelText('Password'), password);
    await userEvent.click(screen.getByRole('button', { name: 'Log in' }));
};

test('wrong credentials show the error under the email field', async () => {
    mockApi({
        'GET /user': [failure(401, 'Unauthenticated.')],
        'POST /login': [failure(422, 'The given data was invalid.', { email: ['These credentials do not match our records.'] })],
    });
    renderApp('/login');

    await fillAndSubmit(user.email, 'wrong');

    expect(await screen.findByRole('alert')).toHaveTextContent('These credentials do not match our records.');
});

test('too many attempts show the general error', async () => {
    mockApi({
        'GET /user': [failure(401, 'Unauthenticated.')],
        'POST /login': [failure(429, 'Too Many Requests')],
    });
    renderApp('/login');

    await fillAndSubmit(user.email, 'wrong');

    expect(await screen.findByRole('alert')).toHaveTextContent('Too Many Requests');
});

test('a successful login opens the application', async () => {
    mockApi({
        'GET /user': [failure(401, 'Unauthenticated.'), success(user)],
        'POST /login': [success({ token: 'jwt', user })],
    });
    renderApp('/login');

    await fillAndSubmit(user.email, 'password');

    expect(await screen.findByText('Test User')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Log Out' })).toBeInTheDocument();
});

test('a visitor who is not logged in is sent to the login page', async () => {
    mockApi({ 'GET /user': [failure(401, 'Unauthenticated.')] });

    renderApp('/dashboard');

    expect(await screen.findByRole('heading', { name: 'Log in to your account' })).toBeInTheDocument();
});
