/**
 * Client HTTP de la console marchande — `/api/v1`.
 *
 * Sécurité :
 *  - le jeton d'accès (Bearer) vit **uniquement en mémoire** (jamais `localStorage`) ;
 *  - le refresh token est conservé dans `sessionStorage` : il survit à un rechargement
 *    d'onglet et disparaît à sa fermeture ;
 *  - une réponse 401 déclenche **un seul** `/auth/refresh` (mutualisé) puis rejoue la requête ;
 *  - chaque requête porte `X-Company-Id`, ce qui pilote l'isolation multi-tenant côté API.
 *
 * Le rafraîchissement tourne le refresh token (l'ancien est révoqué) : les appels
 * concurrents partagent donc la même promesse avant d'être rejoués.
 */

const REFRESH_KEY = 'payhub.rt';
const COMPANY_KEY = 'payhub.company';

export const BASE_URL = `${(window.__PAYHUB__?.apiUrl ?? '/api/v1').replace(/\/$/, '')}`;

const memory = {
    accessToken: null,
    refreshToken: window.sessionStorage.getItem(REFRESH_KEY),
    companyId: null,
    user: null,
    onUnauthenticated: null,
};

let refreshPromise = null;

export class ApiError extends Error {
    constructor(message, status, payload = null) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.payload = payload;
        this.errors = payload?.errors ?? null;
        this.requestId = payload?.request_id ?? null;
    }

    /** Premier message de validation, pratique pour les formulaires. */
    firstError(field = null) {
        if (field && this.errors?.[field]?.[0]) {
            return this.errors[field][0];
        }

        if (this.errors) {
            const first = Object.values(this.errors).flat()[0];

            if (first) {
                return first;
            }
        }

        return this.message;
    }
}

// ── Session ────────────────────────────────────────────────────────────────

export function session() {
    return { user: memory.user, companyId: memory.companyId, authenticated: Boolean(memory.accessToken) };
}

export function setCompany(companyId) {
    memory.companyId = companyId ? Number(companyId) : null;

    if (memory.companyId) {
        window.localStorage.setItem(COMPANY_KEY, String(memory.companyId));
    } else {
        window.localStorage.removeItem(COMPANY_KEY);
    }
}

export function storedCompany() {
    const raw = window.localStorage.getItem(COMPANY_KEY);

    return raw ? Number(raw) : null;
}

export function setUser(user) {
    memory.user = user;
}

export function onUnauthenticated(callback) {
    memory.onUnauthenticated = callback;
}

function persistTokens(tokens) {
    memory.accessToken = tokens?.access_token ?? null;

    if (tokens?.refresh_token) {
        memory.refreshToken = tokens.refresh_token;
        window.sessionStorage.setItem(REFRESH_KEY, tokens.refresh_token);
    }
}

export function clearSession() {
    memory.accessToken = null;
    memory.refreshToken = null;
    memory.user = null;
    window.sessionStorage.removeItem(REFRESH_KEY);
    window.localStorage.removeItem(COMPANY_KEY);
}

// ── Requêtes ───────────────────────────────────────────────────────────────

const API_PREFIX = '/api/v1';

/** Accepte `/payments` ou `/api/v1/payments` selon la configuration de `VITE_API_URL`. */
function resolveUrl(path) {
    const normalized = path.startsWith('/') ? path : `/${path}`;
    const base = BASE_URL.endsWith(API_PREFIX) ? BASE_URL.slice(0, -API_PREFIX.length) : BASE_URL;

    return `${base}${API_PREFIX}${normalized === API_PREFIX ? '' : normalized.replace(API_PREFIX, '')}`;
}

function buildQuery(query) {
    if (!query) {
        return '';
    }

    const params = new URLSearchParams();

    Object.entries(query).forEach(([key, value]) => {
        if (value === undefined || value === null || value === '') {
            return;
        }

        if (Array.isArray(value)) {
            value.forEach((item) => params.append(`${key}[]`, String(item)));
            return;
        }

        params.append(key, String(value));
    });

    const serialized = params.toString();

    return serialized ? `?${serialized}` : '';
}

async function send(path, { method = 'GET', body, headers = {}, auth = true } = {}) {
    const finalHeaders = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...headers,
    };

    if (body !== undefined && body !== null) {
        finalHeaders['Content-Type'] = 'application/json';
    }

    if (auth && memory.accessToken) {
        finalHeaders.Authorization = `Bearer ${memory.accessToken}`;
    }

    if (memory.companyId) {
        finalHeaders['X-Company-Id'] = String(memory.companyId);
    }

    let response;

    try {
        response = await fetch(resolveUrl(path), {
            method,
            headers: finalHeaders,
            credentials: 'omit',
            body: body === undefined || body === null ? undefined : JSON.stringify(body),
        });
    } catch (networkError) {
        throw new ApiError(
            "Impossible de joindre l'API PayHub. Vérifiez votre connexion et l'URL de l'API.",
            0,
            { message: networkError?.message ?? null },
        );
    }

    const contentType = response.headers.get('content-type') ?? '';
    let payload = null;

    if (contentType.includes('application/json')) {
        payload = await response.json().catch(() => null);
    }

    if (!response.ok) {
        throw new ApiError(
            payload?.message || `Erreur HTTP ${response.status}`,
            response.status,
            payload,
        );
    }

    return { payload, response };
}

async function refreshSession() {
    if (!memory.refreshToken) {
        throw new ApiError('Session expirée.', 401, null);
    }

    refreshPromise ??= send('/auth/refresh', {
        method: 'POST',
        body: { refresh_token: memory.refreshToken, device_name: 'console-web' },
        auth: false,
    })
        .then(({ payload }) => {
            persistTokens(payload?.data?.tokens);

            return payload;
        })
        .finally(() => {
            refreshPromise = null;
        });

    return refreshPromise;
}

/**
 * Requête authentifiée avec reprise automatique sur 401.
 * `retry: false` évite la boucle infinie (ex. `/auth/refresh` lui-même).
 */
export async function request(path, options = {}) {
    try {
        return await send(path, options);
    } catch (error) {
        const canRetry = error instanceof ApiError && error.status === 401 && options.auth !== false && options.retry !== false;

        if (!canRetry) {
            if (error instanceof ApiError && error.status === 401 && options.auth !== false) {
                handleExpiry();
            }

            throw error;
        }

        try {
            await refreshSession();
        } catch {
            handleExpiry();
            throw error;
        }

        return send(path, { ...options, retry: false });
    }
}

function handleExpiry() {
    clearSession();
    memory.onUnauthenticated?.();
}

// ── API publique ───────────────────────────────────────────────────────────

export const api = {
    async login(email, password) {
        const { payload } = await send('/auth/login', {
            method: 'POST',
            body: { email, password, device_name: 'console-web' },
            auth: false,
        });

        const data = payload?.data ?? {};
        persistTokens(data.tokens);
        memory.user = data.user ?? null;

        return data;
    },

    async register(form) {
        const { payload } = await send('/auth/register', { method: 'POST', body: form, auth: false });

        return payload;
    },

    async forgotPassword(email) {
        const { payload } = await send('/auth/password/forgot', { method: 'POST', body: { email }, auth: false });

        return payload;
    },

    async me() {
        const { payload } = await request('/auth/me');
        memory.user = payload?.data ?? null;

        return memory.user;
    },

    async logout() {
        try {
            await request('/auth/logout', { method: 'POST', retry: false });
        } finally {
            clearSession();
        }
    },

    async changePassword(currentPassword, password, passwordConfirmation) {
        const { payload } = await request('/auth/password/change', {
            method: 'POST',
            body: {
                current_password: currentPassword,
                password,
                password_confirmation: passwordConfirmation,
            },
        });

        return payload;
    },

    get: (path, query) => request(`${path}${buildQuery(query)}`).then(({ payload }) => payload),
    post: (path, body) => request(path, { method: 'POST', body }).then(({ payload }) => payload),
    put: (path, body) => request(path, { method: 'PUT', body }).then(({ payload }) => payload),
    patch: (path, body) => request(path, { method: 'PATCH', body }).then(({ payload }) => payload),
    delete: (path) => request(path, { method: 'DELETE' }).then(({ payload }) => payload),
};

/** Extrait `data` / `meta` de l'enveloppe API. */
export function unwrap(payload) {
    return {
        data: payload?.data ?? [],
        meta: payload?.meta ?? null,
        message: payload?.message ?? null,
    };
}
