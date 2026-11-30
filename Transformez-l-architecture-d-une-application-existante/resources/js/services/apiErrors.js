export const fieldErrors = (error) => error?.data?.data?.errors ?? {};

export const generalError = (error) => {
    if (!error || Object.keys(fieldErrors(error)).length > 0) {
        return null;
    }

    return error.data?.message ?? 'Something went wrong.';
};
