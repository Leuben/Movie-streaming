const configuredBase = import.meta.env.VITE_API_BASE_URL || `${import.meta.env.BASE_URL}api`;

if (typeof configuredBase !== 'string'
    || !configuredBase.startsWith('/')
    || configuredBase.startsWith('//')
    || configuredBase.includes('?')
    || configuredBase.includes('#')) {
    throw new Error('VITE_API_BASE_URL must be a same-origin API path.');
}

export const API_BASE_URL = configuredBase.replace(/\/+$/, '');
export const SESSION_EXPIRED_EVENT = 'rwandaflix:session-expired';

let csrfToken = '';
let csrfRequest = null;

export class ApiError extends Error {
    constructor(message, status = 0, payload = null) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.payload = payload;
    }
}

function clearCsrfToken() {
    csrfToken = '';
    csrfRequest = null;
}

async function responseJson(response) {
    const contentType = response.headers.get('content-type') || '';
    if (!contentType.toLowerCase().includes('application/json')) {
        throw new ApiError(
            `The API returned an unexpected response (HTTP ${response.status}). Check the PHP API route.`,
            response.status
        );
    }

    const payload = await response.json().catch(() => null);
    if (!payload || typeof payload !== 'object' || Array.isArray(payload)) {
        throw new ApiError(`The API returned invalid JSON (HTTP ${response.status}).`, response.status);
    }
    if (!response.ok) {
        throw new ApiError(payload.error || `The API request failed (HTTP ${response.status}).`, response.status, payload);
    }
    return payload;
}

async function fetchJson(endpoint, options) {
    let response;
    try {
        response = await fetch(`${API_BASE_URL}/${String(endpoint).replace(/^\/+/, '')}`, {
            credentials: 'same-origin',
            cache: 'no-store',
            ...options,
        });
    } catch (error) {
        if (error?.name === 'AbortError') throw error;
        throw new ApiError('Unable to reach the RwandaFlix PHP API. Check the API server and development proxy.');
    }

    if (response.status === 401 && !/(?:^|\/)login\.php(?:\?|$)/.test(endpoint)
        && typeof window !== 'undefined') {
        clearCsrfToken();
        window.dispatchEvent(new CustomEvent(SESSION_EXPIRED_EVENT));
    }
    return responseJson(response);
}

async function ensureCsrfToken() {
    if (csrfToken) return csrfToken;
    if (!csrfRequest) {
        csrfRequest = fetchJson('csrf.php', { method: 'GET' })
            .then((payload) => {
                csrfToken = typeof payload.csrfToken === 'string' ? payload.csrfToken : '';
                if (!csrfToken) throw new ApiError('The API did not provide a CSRF token.');
                return csrfToken;
            })
            .finally(() => { csrfRequest = null; });
    }
    return csrfRequest;
}

export function resetApiSession() {
    clearCsrfToken();
}

/** The single same-origin HTTP client used by React feature data actions. */
export async function apiRequest(endpoint, { method = 'GET', json, form, csrf = false, signal } = {}) {
    const headers = { Accept: 'application/json' };
    const options = { method, headers, signal };

    if (form instanceof FormData) {
        if (csrf) form.set('csrf_token', await ensureCsrfToken());
        options.body = form;
    } else if (json !== undefined) {
        const body = { ...json };
        if (csrf) body.csrf_token = await ensureCsrfToken();
        headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(body);
    } else if (csrf) {
        const body = { csrf_token: await ensureCsrfToken() };
        headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(body);
    }

    return fetchJson(endpoint, options);
}
