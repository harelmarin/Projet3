import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { failure, mockApi, renderApp, success } from '../../testUtils';

const user = { id: 2, name: 'Alice', email: 'alice@example.com' };
const unauthenticated = failure(401, 'Unauthenticated.');

const fillRegisterForm = async () => {
    await userEvent.type(await screen.findByLabelText('Name'), 'Alice');
    await userEvent.type(screen.getByLabelText('Email address'), 'alice@example.com');
    await userEvent.type(screen.getByLabelText('Password'), 'password123');
    await userEvent.type(screen.getByLabelText('Confirm password'), 'password123');
};

const lastBody = (fetch, method, path) => {
    const call = fetch.mock.calls.findLast(([request]) => request.method === method && request.url.endsWith(path));

    return call[0].clone().json();
};

test('the home page offers to log in or register', async () => {
    mockApi({ 'GET /user': [unauthenticated] });

    renderApp('/');

    expect(await screen.findByRole('link', { name: 'Log in' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Register' })).toBeInTheDocument();
});

test('creating an account logs the user in', async () => {
    const fetch = mockApi({
        'GET /user': [unauthenticated, success(user)],
        'POST /register': [{ status: 201, body: { status: 'success', message: 'Registered.', data: { token: 'jwt', user } } }],
        'GET /notes': [success([])],
        'GET /tags': [success([])],
    });
    renderApp('/register');

    await fillRegisterForm();
    await userEvent.click(screen.getByRole('button', { name: 'Create account' }));

    expect(await screen.findByRole('heading', { name: 'Your Notes' })).toBeInTheDocument();
    expect(await lastBody(fetch, 'POST', '/register')).toEqual({
        name: 'Alice',
        email: 'alice@example.com',
        password: 'password123',
        password_confirmation: 'password123',
    });
});

test('the register form checks the fields before calling the API', async () => {
    const fetch = mockApi({ 'GET /user': [unauthenticated] });
    renderApp('/register');

    await userEvent.type(await screen.findByLabelText('Email address'), 'alice');
    await userEvent.type(screen.getByLabelText('Password'), 'password');
    await userEvent.type(screen.getByLabelText('Confirm password'), 'other');
    await userEvent.click(screen.getByRole('button', { name: 'Create account' }));

    expect(await screen.findByText('The name field is required.')).toBeInTheDocument();
    expect(screen.getByText('The email field must be a valid email address.')).toBeInTheDocument();
    expect(screen.getByText('The password field must contain at least one number.')).toBeInTheDocument();
    expect(screen.getByText('The password field confirmation does not match.')).toBeInTheDocument();
    expect(fetch.mock.calls.some(([request]) => request.url.endsWith('/register'))).toBe(false);
});

test('the strength of the new password is shown while typing', async () => {
    mockApi({ 'GET /user': [unauthenticated] });
    renderApp('/register');

    await userEvent.type(await screen.findByLabelText('Password'), 'password123');
    expect(await screen.findByText(/Strength: Very weak/)).toBeInTheDocument();

    await userEvent.clear(screen.getByLabelText('Password'));
    await userEvent.type(screen.getByLabelText('Password'), 'Tulip-Harbor-Quietly-81');
    expect(await screen.findByText(/Strength: Very strong/)).toBeInTheDocument();
});

test('a taken email is shown under the field', async () => {
    mockApi({
        'GET /user': [unauthenticated],
        'POST /register': [failure(422, 'The given data was invalid.', { email: ['The email has already been taken.'] })],
    });
    renderApp('/register');

    await fillRegisterForm();
    await userEvent.click(screen.getByRole('button', { name: 'Create account' }));

    expect(await screen.findByText('The email has already been taken.')).toBeInTheDocument();
});

test('asking for a reset link shows the same message whether the account exists or not', async () => {
    mockApi({
        'GET /user': [unauthenticated],
        'POST /forgot-password': [success(null)],
    });
    renderApp('/forgot-password');

    await userEvent.type(await screen.findByLabelText('Email Address'), 'nobody@example.com');
    await userEvent.click(screen.getByRole('button', { name: 'Email password reset link' }));

    expect(await screen.findByRole('status')).toHaveTextContent('A reset link will be sent if the account exists.');
});

test('the reset page reads the token and the email from the link', async () => {
    const fetch = mockApi({
        'GET /user': [unauthenticated],
        'POST /reset-password': [success(null)],
    });
    renderApp('/reset-password/abc123?email=alice@example.com');

    expect(await screen.findByLabelText('Email')).toHaveValue('alice@example.com');
    await userEvent.type(screen.getByLabelText('Password'), 'new-password123');
    await userEvent.type(screen.getByLabelText('Confirm password'), 'new-password123');
    await userEvent.click(screen.getByRole('button', { name: 'Reset password' }));

    expect(await screen.findByRole('status')).toHaveTextContent('Your password has been reset.');
    expect(screen.getByRole('heading', { name: 'Log in to your account' })).toBeInTheDocument();
    expect(await lastBody(fetch, 'POST', '/reset-password')).toEqual({
        token: 'abc123',
        email: 'alice@example.com',
        password: 'new-password123',
        password_confirmation: 'new-password123',
    });
});

test('an invalid reset token is reported', async () => {
    mockApi({
        'GET /user': [unauthenticated],
        'POST /reset-password': [failure(422, 'The given data was invalid.', { email: ['This password reset token is invalid.'] })],
    });
    renderApp('/reset-password/wrong?email=alice@example.com');

    await userEvent.type(await screen.findByLabelText('Password'), 'new-password123');
    await userEvent.type(screen.getByLabelText('Confirm password'), 'new-password123');
    await userEvent.click(screen.getByRole('button', { name: 'Reset password' }));

    expect(await screen.findByText('This password reset token is invalid.')).toBeInTheDocument();
});
