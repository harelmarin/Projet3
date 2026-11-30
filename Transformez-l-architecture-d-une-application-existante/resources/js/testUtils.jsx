import { render } from '@testing-library/react';
import { Provider } from 'react-redux';
import { createMemoryRouter, RouterProvider } from 'react-router';
import { routes } from './router';
import { makeStore } from './store/store';

const jsonResponse = ({ status = 200, body = {} }) => new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
});

export const mockApi = (responses) => {
    const queues = Object.fromEntries(Object.entries(responses).map(([route, list]) => [route, [...list]]));

    return vi.spyOn(globalThis, 'fetch').mockImplementation(async (request) => {
        const route = `${request.method} ${new URL(request.url).pathname.replace('/api/v1', '')}`;
        const queue = queues[route] ?? [];

        return jsonResponse(queue.length > 1 ? queue.shift() : queue[0] ?? { status: 404 });
    });
};

export const success = (data) => ({ status: 200, body: { status: 'success', message: 'OK', data } });

export const failure = (status, message, errors) => ({
    status,
    body: { status: 'error', message, data: errors ? { errors } : null },
});

export const renderApp = (path, store = makeStore()) => {
    const router = createMemoryRouter(routes, { initialEntries: [path] });

    return { store, ...render(<Provider store={store}><RouterProvider router={router} /></Provider>) };
};
