import { createApi, fetchBaseQuery } from '@reduxjs/toolkit/query/react';

const rawBaseQuery = fetchBaseQuery({
    baseUrl: import.meta.env.VITE_API_URL,
    prepareHeaders: (headers) => {
        headers.set('Accept', 'application/json');

        return headers;
    },
});

const baseQuery = async (args, queryApi, extraOptions) => {
    const result = await rawBaseQuery(args, queryApi, extraOptions);

    if (result.error?.status === 401 && queryApi.endpoint !== 'getUser') {
        queryApi.dispatch(api.util.resetApiState());
    }

    return result.error ? result : { ...result, data: result.data.data };
};

const onSuccess = (...tags) => (_result, error) => (error ? [] : tags);

const succeeded = (queryFulfilled) => queryFulfilled.then(() => true, () => false);

export const api = createApi({
    baseQuery,
    tagTypes: ['User', 'Note', 'Tag'],
    endpoints: (builder) => ({
        getUser: builder.query({
            query: () => '/user',
            providesTags: ['User'],
        }),
        login: builder.mutation({
            query: (credentials) => ({ url: '/login', method: 'POST', body: credentials }),
            transformResponse: ({ user }) => user,
            invalidatesTags: onSuccess('User'),
        }),
        register: builder.mutation({
            query: (account) => ({ url: '/register', method: 'POST', body: account }),
            transformResponse: ({ user }) => user,
            invalidatesTags: onSuccess('User'),
        }),
        logout: builder.mutation({
            query: () => ({ url: '/logout', method: 'POST' }),
            onQueryStarted: async (_arguments, { dispatch, queryFulfilled }) => {
                await succeeded(queryFulfilled);
                dispatch(api.util.resetApiState());
            },
        }),
        forgotPassword: builder.mutation({
            query: (body) => ({ url: '/forgot-password', method: 'POST', body }),
        }),
        resetPassword: builder.mutation({
            query: (body) => ({ url: '/reset-password', method: 'POST', body }),
        }),
        updateProfile: builder.mutation({
            query: (profile) => ({ url: '/user', method: 'PUT', body: profile }),
            invalidatesTags: onSuccess('User'),
        }),
        updatePassword: builder.mutation({
            query: (passwords) => ({ url: '/user/password', method: 'PUT', body: passwords }),
        }),
        deleteAccount: builder.mutation({
            query: (body) => ({ url: '/user', method: 'DELETE', body }),
            onQueryStarted: async (_arguments, { dispatch, queryFulfilled }) => {
                if (await succeeded(queryFulfilled)) {
                    dispatch(api.util.resetApiState());
                }
            },
        }),
        getNotes: builder.query({
            query: () => '/notes',
            providesTags: ['Note'],
        }),
        addNote: builder.mutation({
            query: (note) => ({ url: '/notes', method: 'POST', body: note }),
            invalidatesTags: onSuccess('Note'),
        }),
        updateNote: builder.mutation({
            query: ({ id, ...note }) => ({ url: `/notes/${id}`, method: 'PUT', body: note }),
            invalidatesTags: onSuccess('Note'),
        }),
        deleteNote: builder.mutation({
            query: (id) => ({ url: `/notes/${id}`, method: 'DELETE' }),
            invalidatesTags: onSuccess('Note'),
        }),
        getTags: builder.query({
            query: () => '/tags',
            providesTags: ['Tag'],
        }),
        addTag: builder.mutation({
            query: (tag) => ({ url: '/tags', method: 'POST', body: tag }),
            invalidatesTags: onSuccess('Tag'),
        }),
    }),
});

export const {
    useGetUserQuery,
    useLoginMutation,
    useRegisterMutation,
    useLogoutMutation,
    useForgotPasswordMutation,
    useResetPasswordMutation,
    useUpdateProfileMutation,
    useUpdatePasswordMutation,
    useDeleteAccountMutation,
    useGetNotesQuery,
    useAddNoteMutation,
    useUpdateNoteMutation,
    useDeleteNoteMutation,
    useGetTagsQuery,
    useAddTagMutation,
} = api;
