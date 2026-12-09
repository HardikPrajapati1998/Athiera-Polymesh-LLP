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

    return {
        request,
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

