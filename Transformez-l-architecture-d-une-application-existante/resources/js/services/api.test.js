import { makeStore } from '../store/store';
import { failure, mockApi, success } from '../testUtils';
import { api } from './api';

const user = { id: 1, name: 'Test User', email: 'test@example.com' };

test('a response is unwrapped from the { status, message, data } format', async () => {
    mockApi({ 'GET /user': [success(user)] });
    const store = makeStore();

    const result = await store.dispatch(api.endpoints.getUser.initiate());

    expect(result.data).toEqual(user);
});

test('every request asks for JSON', async () => {
    const fetch = mockApi({ 'GET /user': [success(user)] });

    await makeStore().dispatch(api.endpoints.getUser.initiate());

    expect(fetch.mock.calls[0][0].headers.get('Accept')).toBe('application/json');
});

test('logging in refreshes the connected user without keeping the token', async () => {
    mockApi({
        'GET /user': [failure(401, 'Unauthenticated.'), success(user)],
        'POST /login': [success({ token: 'secret-jwt', user })],
    });
    const store = makeStore();
    store.dispatch(api.endpoints.getUser.initiate());
    await vi.waitFor(() => expect(api.endpoints.getUser.select()(store.getState()).isError).toBe(true));

    const result = await store.dispatch(api.endpoints.login.initiate({ email: user.email, password: 'password' }));

    expect(result.data).toEqual(user);
    expect(JSON.stringify(store.getState())).not.toContain('secret-jwt');
    await vi.waitFor(() => expect(api.endpoints.getUser.select()(store.getState()).data).toEqual(user));
});

test('a 401 on another request clears the cached user', async () => {
    mockApi({
        'GET /user': [success(user)],
        'POST /login': [failure(401, 'Unauthenticated.')],
    });
    const store = makeStore();
    await store.dispatch(api.endpoints.getUser.initiate());

    await store.dispatch(api.endpoints.login.initiate({ email: user.email, password: 'password' }));

    expect(api.endpoints.getUser.select()(store.getState()).data).toBeUndefined();
});

test('logging out clears the cached user', async () => {
    mockApi({
        'GET /user': [success(user)],
        'POST /logout': [success(null)],
    });
    const store = makeStore();
    await store.dispatch(api.endpoints.getUser.initiate());

    await store.dispatch(api.endpoints.logout.initiate());

    await vi.waitFor(() => expect(api.endpoints.getUser.select()(store.getState()).data).toBeUndefined());
});
