/** Field errors from a 422 response, keyed by field, or {} for any other failure. */
export function validationErrors(error) {
    return error.response?.status === 422 ? (error.response.data.errors ?? {}) : {};
}

/** A one-line message to show for a failed request. */
export function errorMessage(error) {
    const response = error.response;

    if (!response) {
        return 'Could not reach WarePro. Check your connection and try again.';
    }

    if (response.status === 422) {
        return Object.values(response.data.errors ?? {})[0]?.[0] ?? response.data.message;
    }

    if (response.status === 403) {
        return 'You do not have permission to do that.';
    }

    return response.data?.message || 'Something went wrong. Please try again.';
}
