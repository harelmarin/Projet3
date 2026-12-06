export const fieldErrors = (error) => error?.data?.data?.errors ?? {};

export const showFieldErrors = (error, setError) => {
    Object.entries(fieldErrors(error)).forEach(([field, messages]) => setError(field, { message: messages[0] }));
};

export const generalError = (error) => {
    if (!error || Object.keys(fieldErrors(error)).length > 0) {
        return null;
    }

    return error.data?.message ?? 'Something went wrong.';
};
