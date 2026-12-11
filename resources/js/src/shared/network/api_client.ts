import { getStoredToken, removeStoredToken } from '../utils/auth_utils';

export interface ApiClientOptions extends RequestInit {
    /** Skip the automatic redirect to /login on 401 (used while probing another account). */
    skipAuthRedirect?: boolean;
}

export async function apiClient<T = any>(url: string, options: ApiClientOptions = {}): Promise<T> {
    const { skipAuthRedirect, ...requestOptions } = options;
    const token = getStoredToken();
    const headers = new Headers(requestOptions.headers || {});
    headers.set('Accept', 'application/json');

    if (token) {
        headers.set('Authorization', `Bearer ${token}`);
    }

    if (requestOptions.body && !(requestOptions.body instanceof FormData) && !headers.has('Content-Type')) {
        headers.set('Content-Type', 'application/json');
    }

    const response = await fetch(url, { ...requestOptions, headers });
    const text = await response.text();
    let data: any = null;

    try {
        data = text ? JSON.parse(text) : null;
    } catch {
        data = text;
    }

    if (!response.ok) {
        if (response.status === 401 && !skipAuthRedirect) {
            removeStoredToken();
            // Session expired or revoked: force back to the login page.
            window.location.assign('/login');
        }

        const message =
            (typeof data === 'object' && data !== null && (data.message || data.error)) ||
            `Request failed with status ${response.status}`;
        throw new Error(message);
    }

    return data as T;
}
