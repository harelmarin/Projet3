import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { failure, mockApi, renderApp, success } from '../../testUtils';

const user = { id: 1, name: 'Test User', email: 'test@example.com' };
const perso = { id: 1, name: 'Perso' };
const travail = { id: 2, name: 'Travail' };
const bread = { id: 10, text: 'Buy bread', tag: perso };
const call = { id: 11, text: 'Call Paul', tag: travail };

const requestBody = (fetch, method, path) => {
    const call = fetch.mock.calls.find(([request]) => request.method === method && request.url.endsWith(path));

    return call[0].clone().json();
};

test('the notes are listed with their tag', async () => {
    mockApi({
        'GET /user': [success(user)],
        'GET /notes': [success([bread, call])],
        'GET /tags': [success([perso, travail])],
    });

    renderApp('/dashboard');

    expect(await screen.findByText('Buy bread')).toBeInTheDocument();
    expect(screen.getByText('Tag: Perso')).toBeInTheDocument();
    expect(screen.getByText('Call Paul')).toBeInTheDocument();
});

test('adding a note sends it to the API and refreshes the list', async () => {
    const fetch = mockApi({
        'GET /user': [success(user)],
        'GET /notes': [success([bread]), success([call, bread])],
        'GET /tags': [success([perso, travail])],
        'POST /notes': [{ status: 201, body: { status: 'success', message: 'Note created.', data: call } }],
    });
    renderApp('/dashboard');

    await userEvent.type(await screen.findByLabelText('Note'), 'Call Paul');
    await userEvent.selectOptions(screen.getByLabelText('Tag'), 'Travail');
    await userEvent.click(screen.getByRole('button', { name: 'Add Note' }));

    expect(await screen.findByText('Call Paul')).toBeInTheDocument();
    expect(screen.getByRole('status')).toHaveTextContent('Note added.');
    expect(screen.getByLabelText('Note')).toHaveValue('');
    expect(await requestBody(fetch, 'POST', '/notes')).toEqual({ text: 'Call Paul', tag_id: '2' });
});

test('validation errors are shown under the fields', async () => {
    mockApi({
        'GET /user': [success(user)],
        'GET /notes': [success([])],
        'GET /tags': [success([perso])],
        'POST /notes': [failure(422, 'The given data was invalid.', {
            text: ['The text field is required.'],
            tag_id: ['The tag id field is required.'],
        })],
    });
    renderApp('/dashboard');

    await userEvent.click(await screen.findByRole('button', { name: 'Add Note' }));

    expect(await screen.findByText('The text field is required.')).toBeInTheDocument();
    expect(screen.getByText('The tag id field is required.')).toBeInTheDocument();
});

test('a note can be edited', async () => {
    const fetch = mockApi({
        'GET /user': [success(user)],
        'GET /notes': [success([bread]), success([{ ...bread, text: 'Buy wholemeal bread' }])],
        'GET /tags': [success([perso, travail])],
        'PUT /notes/10': [success({ ...bread, text: 'Buy wholemeal bread' })],
    });
    renderApp('/dashboard');

    await userEvent.click(await screen.findByRole('button', { name: 'Edit' }));
    const note = screen.getByRole('listitem');
    await userEvent.clear(within(note).getByLabelText('Note'));
    await userEvent.type(within(note).getByLabelText('Note'), 'Buy wholemeal bread');
    await userEvent.click(within(note).getByRole('button', { name: 'Save' }));

    expect(await screen.findByText('Buy wholemeal bread')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Save' })).not.toBeInTheDocument();
    expect(await requestBody(fetch, 'PUT', '/notes/10')).toEqual({ text: 'Buy wholemeal bread', tag_id: '1' });
});

test('a note can be deleted', async () => {
    mockApi({
        'GET /user': [success(user)],
        'GET /notes': [success([bread]), success([])],
        'GET /tags': [success([perso])],
        'DELETE /notes/10': [success(null)],
    });
    renderApp('/dashboard');

    await userEvent.click(await screen.findByRole('button', { name: 'Delete' }));

    expect(await screen.findByText('You have no notes yet.')).toBeInTheDocument();
});

test('a new tag is immediately available in the note form', async () => {
    mockApi({
        'GET /user': [success(user)],
        'GET /notes': [success([])],
        'GET /tags': [success([perso]), success([perso, travail])],
        'POST /tags': [{ status: 201, body: { status: 'success', message: 'Tag created.', data: travail } }],
    });
    renderApp('/dashboard');

    await userEvent.type(await screen.findByLabelText('Tag name'), 'Travail');
    await userEvent.click(screen.getByRole('button', { name: 'Add Tag' }));

    expect(await screen.findByRole('option', { name: 'Travail' })).toBeInTheDocument();
    expect(screen.getByText('Tag added!')).toBeInTheDocument();
});
