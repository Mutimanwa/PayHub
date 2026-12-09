/**
 * Magasin d'état Alpine de la console marchande.
 *
 * Regroupe dans un seul composant réactif : la session (utilisateur, entreprises,
 * entreprise active, permissions effectives), l'interface (toasts, modale de
 * confirmation, compteur de chargement) et les helpers de formatage.
 */

import { api, clearSession, onUnauthenticated, setCompany, setUser, storedCompany } from './api';
import { formatMinor, formatDateTime, formatDate, statusLabel, toneFor, parseMinorInput } from './format';

const PERMISSION_FALLBACK = {
    merchant_owner: ['*'],
};

export function consoleStore(initial = {}) {
    return {
        // ─── Session ───────────────────────────────────────────────────────
        user: null,
        companies: [],
        companyId: null,
        permissions: [],
        permissionIndex: {},
        roleName: null,
        booted: false,
        bootError: null,
        route: initial.route ?? 'console.dashboard',
        params: initial.params ?? {},

        // ─── Interface ─────────────────────────────────────────────────────
        toasts: [],
        pending: 0,
        confirmState: {
            open: false,
            title: '',
            message: '',
            confirmLabel: 'Confirmer',
            cancelLabel: 'Annuler',
            tone: 'rose',
            resolve: null,
        },

        get loading() {
            return this.pending > 0;
        },

        get authenticated() {
            return Boolean(this.user);
        },

        get isPlatformAdmin() {
            return this.roleName === 'super_admin';
        },

        get company() {
            return this.companies.find((item) => Number(item.id) === Number(this.companyId)) ?? null;
        },

        get companyName() {
            return this.company?.name ?? '—';
        },

        get currency() {
            return this.company?.currency ?? 'BIF';
        },

        get displayName() {
            return this.user?.full_name || this.user?.email || '—';
        },

        get initials() {
            const source = this.user?.full_name || this.user?.email || '?';

            return source
                .split(/[\s@._-]+/)
                .filter(Boolean)
                .slice(0, 2)
                .map((part) => part[0].toUpperCase())
                .join('');
        },

        get supportEmail() {
            return window.__PAYHUB__?.supportEmail ?? 'support@payhub.example';
        },

        // ─── Cycle de vie ──────────────────────────────────────────────────
        async boot() {
            onUnauthenticated(() => {
                window.location.assign('/console/login?expired=1');
            });

            try {
                await this.refreshProfile();
            } catch (error) {
                this.bootError = error;

                if (error?.status !== 401) {
                    this.notify(error?.message ?? 'Profil indisponible.', 'rose');
                }

                return;
            }

            await this.loadCompanies();
            this.booted = true;
        },

        async refreshProfile() {
            const user = await api.me();
            this.user = user;
            setUser(user);
            this.roleName = user?.role?.name ?? user?.meta?.role ?? null;
            this.applyPermissions(user);

            return user;
        },

        applyPermissions(user) {
            const meta = user?.meta ?? {};
            const fromMeta = Array.isArray(meta.permissions) ? meta.permissions : null;
            const wildcard = meta.wildcard === true || this.isPlatformAdmin || (PERMISSION_FALLBACK[this.roleName] ?? []).includes('*');
            const list = wildcard ? ['*'] : (fromMeta ?? []).filter((item) => typeof item === 'string' && item !== '');

            this.permissions = Array.from(new Set(list));
            this.permissionIndex = Object.fromEntries(this.permissions.map((name) => [name, true]));
        },

        can(permission) {
            if (!permission) {
                return true;
            }

            if (this.permissionIndex['*']) {
                return true;
            }

            return Boolean(this.permissionIndex[permission]);
        },

        canAny(...permissions) {
            return permissions.flat().some((permission) => this.can(permission));
        },

        isRouteIn(name) {
            return this.route === name || this.route.startsWith(`${name}.`);
        },

        /** Charge les entreprises accessibles et restaure l'entreprise active. */
        async loadCompanies() {
            let list = [];

            if (this.isPlatformAdmin) {
                const payload = await api.get('/companies', { per_page: 100 }).catch(() => null);
                list = (payload?.data ?? []).map((item) => ({
                    id: item.id,
                    name: item.name,
                    currency: item.default_currency,
                    status: item.status,
                    role: 'super_admin',
                }));
            } else {
                list = (this.user?.companies ?? []).map((item) => ({
                    id: item.id,
                    name: item.name,
                    currency: item.currency ?? null,
                    status: item.status ?? null,
                    role: item.role ?? null,
                }));

                if (list.length === 0) {
                    // Compte rattaché directement (users.company_id) : /auth/me ne liste pas
                    // de company_users ; on interroge /companies qui applique le même périmètre.
                    const payload = await api.get('/companies', { per_page: 100 }).catch(() => null);
                    list = (payload?.data ?? []).map((item) => ({
                        id: item.id,
                        name: item.name,
                        currency: item.default_currency,
                        status: item.status,
                        role: null,
                    }));
                }
            }

            this.companies = list;

            const stored = storedCompany();
            const chosen =
                list.find((item) => Number(item.id) === Number(stored)) ??
                list.find((item) => Number(item.id) === Number(this.user?.company?.id)) ??
                list[0] ??
                null;

            this.companyId = chosen ? Number(chosen.id) : null;
            setCompany(this.companyId);
        },

        async switchCompany(companyId) {
            const next = Number(companyId);

            if (!Number.isFinite(next) || next === this.companyId) {
                return;
            }

            setCompany(next);
            // Rechargement complet : les permissions dépendent du rôle porté dans l'entreprise.
            window.location.reload();
        },

        async logout() {
            await this.track(api.logout().catch(() => {}));
            clearSession();
            window.location.assign('/console/login');
        },

        // ─── Utilitaires de requête ────────────────────────────────────────
        /** Exécute un appel API en alimentant le compteur de chargement global. */
        async track(promise) {
            this.pending += 1;

            try {
                return await promise;
            } finally {
                this.pending = Math.max(0, this.pending - 1);
            }
        },

        /** Contexte attendu par `resources.js` (`{ companyId }`). */
        get ctx() {
            return { companyId: this.companyId, currency: this.currency };
        },

        // ─── Notifications & confirmation ──────────────────────────────────
        notify(message, tone = 'emerald') {
            if (!message) {
                return;
            }

            const id = `${Date.now()}-${Math.random().toString(16).slice(2)}`;
            this.toasts.push({ id, message, tone });
            window.setTimeout(() => this.dismiss(id), 7000);
        },

        /** Affiche l'enveloppe d'erreurs `{success,message,errors,request_id}` de l'API. */
        notifyError(error) {
            const details = error?.errors ? Object.values(error.errors).flat().join(' ') : '';
            const requestId = error?.requestId ? ` (réf. ${error.requestId})` : '';

            this.notify(`${details || error?.message || 'Une erreur est survenue.'}${requestId}`, 'rose');
        },

        dismiss(id) {
            this.toasts = this.toasts.filter((toast) => toast.id !== id);
        },

        confirm(options) {
            return new Promise((resolve) => {
                this.confirmState = {
                    open: true,
                    title: options.title ?? 'Confirmer',
                    message: options.message ?? '',
                    confirmLabel: options.confirmLabel ?? 'Confirmer',
                    cancelLabel: options.cancelLabel ?? 'Annuler',
                    tone: options.tone ?? 'rose',
                    resolve: (value) => {
                        this.confirmState.open = false;
                        resolve(value);
                    },
                };
            });
        },

        resolveConfirm(value) {
            this.confirmState.resolve?.(value);
        },

        // ─── Formatage (exposé aux vues) ───────────────────────────────────
        money(amount, currency = null) {
            return formatMinor(amount, currency ?? this.currency);
        },

        dateTime: formatDateTime,
        date: formatDate,
        statusLabel,
        toneFor,
        parseMinor: parseMinorInput,
    };
}
