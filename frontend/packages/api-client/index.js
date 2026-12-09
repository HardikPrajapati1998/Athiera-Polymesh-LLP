export class ApiError extends Error {
    constructor(message, status, errors = {}) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.errors = errors;
    }
}

export function createApiClient({ baseUrl = '', getToken = () => null } = {}) {
    async function request(path, options = {}) {
        const headers = new Headers(options.headers ?? {});
        headers.set('Accept', 'application/json');
        if (typeof document !== 'undefined') {
            const xsrfCookie = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
            if (xsrfCookie) {
                headers.set('X-XSRF-TOKEN', decodeURIComponent(xsrfCookie[1]));
            }
        }
        if (options.body && !(options.body instanceof FormData)) {
            headers.set('Content-Type', 'application/json');
        }

        const token = getToken();
        if (token) {
            headers.set('Authorization', `Bearer ${token}`);
        }

        const response = await fetch(`${baseUrl}${path}`, {
            ...options,
            headers,
            credentials: 'include',
        });
        const payload = response.status === 204 ? null : await response.json().catch(() => null);

        if (!response.ok) {
            throw new ApiError(payload?.message ?? 'The request could not be completed.', response.status, payload?.errors ?? {});
        }

        return payload;
    }

    /** Fetches a file with the same authentication as `request` and returns `{ blob, filename }`. */
    async function download(path) {
        const headers = new Headers({ Accept: '*/*' });
        const token = getToken();
        if (token) {
            headers.set('Authorization', `Bearer ${token}`);
        }

        const response = await fetch(`${baseUrl}${path}`, { headers, credentials: 'include' });
        if (!response.ok) {
            const payload = await response.json().catch(() => null);
            throw new ApiError(payload?.message ?? 'The file could not be downloaded.', response.status, payload?.errors ?? {});
        }

        const disposition = response.headers.get('Content-Disposition') ?? '';
        const filename = disposition.match(/filename\*?=(?:UTF-8'')?"?([^";]+)"?/i)?.[1];

        return { blob: await response.blob(), filename: filename ? decodeURIComponent(filename) : null };
    }

    return {
        request,
        download,
        async login(email, password, remember = false) {
            await request('/sanctum/csrf-cookie');
            return request('/api/v1/auth/login', {
                method: 'POST',
                body: JSON.stringify({ email, password, remember }),
            });
        },
        me: () => request('/api/v1/auth/me'),
        logout: () => request('/api/v1/auth/logout', { method: 'POST' }),
    };
}

