import axios from 'axios';

export const http = axios.create({
    headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
    withCredentials: true,
});

export function validationErrors(error: unknown): Record<string, string> {
    if (!axios.isAxiosError(error)) {
        return {};
    }

    const errors = error.response?.data?.errors as
        | Record<string, string[]>
        | undefined;

    return Object.fromEntries(
        Object.entries(errors ?? {}).map(([key, messages]) => [
            key,
            messages[0] ?? 'Data tidak valid.',
        ]),
    );
}

export function errorMessage(error: unknown, fallback: string): string {
    if (!axios.isAxiosError(error)) {
        return fallback;
    }

    return String(error.response?.data?.message ?? fallback);
}
