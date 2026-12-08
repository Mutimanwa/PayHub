/**
 * Accès aux ressources de l'API PayHub (une fonction par domaine).
 *
 * Toutes les fonctions renvoient `{ data, meta, message }` : l'enveloppe
 * `{success,message,errors,request_id}` est déjà déballée par `api.js`.
 */

import { api, unwrap } from './api';

const company = (ctx) => ctx.companyId;

/** Fabrique un paginateur : `paginate('/payments', filters)` → `{ rows, meta }`. */
export function paginate(path, query = {}) {
    return api.get(path, { per_page: 25, ...query }).then((payload) => {
        const { data, meta } = unwrap(payload);

        return { rows: Array.isArray(data) ? data : [], meta };
    });
}

export const payments = {
    // `/payments` est déjà restreint au tenant par `X-Company-Id` (ResolveTenant).
    list: (_ctx, filters = {}) => paginate('/payments', filters),
    show: (id) => api.get(`/payments/${id}`).then((payload) => unwrap(payload).data),
    stats: () => api.get('/payments/stats').then((payload) => unwrap(payload).data),
    create: (ctx, form) => api.post('/payments', { company_id: company(ctx), ...form }),
    cancel: (id, reason) => api.post(`/payments/${id}/cancel`, reason ? { reason } : {}),
    process: (id) => api.post(`/payments/${id}/process`, {}),
    status: (id) => api.get(`/payments/${id}/status`).then((payload) => unwrap(payload).data),
};

export const refunds = {
    forPayment: (paymentId) => api.get(`/refunds/payment/${paymentId}`).then((payload) => unwrap(payload).data),
    list: (ctx, filters = {}) =>
        paginate(`/refunds/company/${company(ctx)}`, filters),
    stats: (ctx) => api.get(`/refunds/company/${company(ctx)}/stats`).then((payload) => unwrap(payload).data),
    monthly: (ctx, months = 12) =>
        api.get(`/refunds/company/${company(ctx)}/monthly`, { months }).then((payload) => unwrap(payload).data),
    create: (paymentId, form) => api.post(`/refunds/payment/${paymentId}`, form),
    process: (paymentId, refundId) => api.post(`/refunds/payment/${paymentId}/${refundId}/process`, {}),
    cancel: (paymentId, refundId, reason) =>
        api.post(`/refunds/payment/${paymentId}/${refundId}/cancel`, reason ? { reason } : {}),
};

export const wallet = {
    balances: (ctx) => api.get(`/wallet/company/${company(ctx)}`).then((payload) => unwrap(payload).data),
    stats: (ctx) => api.get(`/wallet/company/${company(ctx)}/stats`).then((payload) => unwrap(payload).data),
    detail: (ctx, currency) =>
        api.get(`/wallet/company/${company(ctx)}/${currency}`).then((payload) => unwrap(payload).data),
    transactions: (ctx, currency, filters = {}) =>
        paginate(`/wallet/company/${company(ctx)}/${currency}/transactions`, filters),
    freeze: (ctx, currency) => api.post(`/wallet/company/${company(ctx)}/${currency}/freeze`, {}),
    unfreeze: (ctx, currency) => api.post(`/wallet/company/${company(ctx)}/${currency}/unfreeze`, {}),
    create: (ctx, form) => api.post(`/wallet/company/${company(ctx)}`, form),
};

export const ledger = {
    list: (ctx, filters = {}) => paginate(`/ledger/company/${company(ctx)}`, filters),
    balance: (ctx, currency) =>
        api.get(`/ledger/company/${company(ctx)}/balance`, currency ? { currency } : undefined)
            .then((payload) => unwrap(payload).data),
    show: (ctx, entryId) => api.get(`/ledger/company/${company(ctx)}/${entryId}`).then((payload) => payload),
    void: (ctx, entryId, reason) =>
        api.post(`/ledger/company/${company(ctx)}/${entryId}/void`, reason ? { reason } : {}),
};

export const apiKeys = {
    list: (ctx, filters = {}) => paginate(`/api-keys/company/${company(ctx)}`, filters),
    create: (ctx, form) => api.post('/api-keys', { company_id: company(ctx), ...form }),
    rotate: (id) => api.post(`/api-keys/${id}/rotate`, {}),
    revoke: (id) => api.delete(`/api-keys/${id}`),
};

export const webhooks = {
    endpoints: (ctx) => api.get(`/webhooks/endpoints/company/${company(ctx)}`).then((payload) => unwrap(payload).data),
    createEndpoint: (ctx, form) => api.post(`/webhooks/endpoints/company/${company(ctx)}`, form),
    updateEndpoint: (ctx, id, form) => api.put(`/webhooks/endpoints/company/${company(ctx)}/${id}`, form),
    deleteEndpoint: (ctx, id) => api.delete(`/webhooks/endpoints/company/${company(ctx)}/${id}`),
    activate: (ctx, id) => api.post(`/webhooks/endpoints/company/${company(ctx)}/${id}/activate`, {}),
    deactivate: (ctx, id) => api.post(`/webhooks/endpoints/company/${company(ctx)}/${id}/deactivate`, {}),
    deliveries: (ctx, filters = {}) => paginate(`/webhooks/deliveries/company/${company(ctx)}`, filters),
    retryDelivery: (ctx, id) => api.post(`/webhooks/deliveries/company/${company(ctx)}/${id}/retry`, {}),
};

export const providers = {
    catalog: (ctx) => api.get(`/providers/available/company/${company(ctx)}`).then((payload) => unwrap(payload).data),
    configured: (ctx) => api.get(`/company/${company(ctx)}/providers`).then((payload) => unwrap(payload).data),
    configure: (ctx, form) => api.post(`/company/${company(ctx)}/providers`, form),
    update: (ctx, providerId, form) => api.put(`/company/${company(ctx)}/providers/${providerId}`, form),
    remove: (ctx, providerId) => api.delete(`/company/${company(ctx)}/providers/${providerId}`),
    setDefault: (ctx, providerId) => api.post(`/company/${company(ctx)}/providers/default`, { provider_id: providerId }),
    health: (ctx, providerId) => api.post(`/company/${company(ctx)}/providers/${providerId}/health`, {}),
    fees: (ctx) => api.get(`/fees/company/${company(ctx)}`).then((payload) => unwrap(payload).data),
    defaultFees: () => api.get('/fees/default').then((payload) => unwrap(payload).data),
    createFee: (ctx, form) => api.post(`/fees/company/${company(ctx)}`, form),
    updateFee: (ctx, feeId, form) => api.put(`/fees/company/${company(ctx)}/${feeId}`, form),
    deleteFee: (ctx, feeId) => api.delete(`/fees/company/${company(ctx)}/${feeId}`),
    toggleFee: (ctx, feeId, active) =>
        api.post(`/fees/company/${company(ctx)}/${feeId}/${active ? 'activate' : 'deactivate'}`, {}),
    simulateFee: (ctx, form) => api.post('/fees/calculate', { company_id: company(ctx), ...form }).then((payload) => unwrap(payload).data),
};

export const team = {
    users: (_ctx, filters = {}) => paginate('/users', filters),
    createUser: (ctx, form) => api.post('/users', { company_id: company(ctx), ...form }),
    updateUser: (id, form) => api.put(`/users/${id}`, form),
    deleteUser: (id) => api.delete(`/users/${id}`),
    blockUser: (id) => api.post(`/users/${id}/block`, {}),
    unblockUser: (id) => api.post(`/users/${id}/unblock`, {}),
    invite: (ctx, form) => api.post(`/companies/${company(ctx)}/invitations`, form),
    roles: (filters = {}) => paginate('/roles-permissions/roles', filters),
    role: (id) => api.get(`/roles-permissions/roles/${id}`).then((payload) => unwrap(payload).data),
    permissions: () => paginate('/roles-permissions/permissions', { per_page: 200 }),
};

export const companySettings = {
    show: (ctx) => api.get(`/companies/${company(ctx)}/settings`).then((payload) => unwrap(payload).data),
    update: (ctx, form) => api.put(`/companies/${company(ctx)}/settings`, form),
    toggleNotifications: (ctx) => api.post(`/companies/${company(ctx)}/settings/notifications`, {}),
    company: (ctx) => api.get(`/companies/${company(ctx)}`).then((payload) => unwrap(payload).data),
    updateCompany: (ctx, form) => api.put(`/companies/${company(ctx)}`, form),
    stats: (ctx) => api.get(`/companies/${company(ctx)}/stats`).then((payload) => unwrap(payload).data),
};

export const notifications = {
    list: (ctx, filters = {}) => paginate(`/notifications/company/${company(ctx)}`, filters),
    show: (ctx, id) => api.get(`/notifications/company/${company(ctx)}/${id}`).then((payload) => unwrap(payload).data),
    send: (ctx, form) => api.post(`/notifications/company/${company(ctx)}`, form),
    retry: (ctx, id) => api.post(`/notifications/company/${company(ctx)}/${id}/retry`, {}),
    templates: (ctx) => api.get(`/notifications/templates/company/${company(ctx)}`).then((payload) => unwrap(payload).data),
};

export const subscriptions = {
    list: (ctx, filters = {}) => paginate(`/subscriptions/company/${company(ctx)}`, filters),
    show: (ctx, id) => api.get(`/subscriptions/company/${company(ctx)}/${id}`).then((payload) => payload),
    create: (ctx, form) => api.post(`/subscriptions/company/${company(ctx)}`, form),
    cancel: (ctx, id) => api.post(`/subscriptions/company/${company(ctx)}/${id}/cancel`, {}),
    invoices: (ctx, id) => api.get(`/subscriptions/company/${company(ctx)}/${id}/invoices`).then((payload) => unwrap(payload).data),
    payInvoice: (ctx, id, invoiceId) =>
        api.post(`/subscriptions/company/${company(ctx)}/${id}/invoices/${invoiceId}/pay`, {}),
    stats: (ctx) => api.get(`/subscriptions/company/${company(ctx)}/stats`).then((payload) => unwrap(payload).data),
};

export const reports = {
    dashboard: (ctx) => api.get(`/reports/dashboard/company/${company(ctx)}`).then((payload) => unwrap(payload).data),
    daily: (ctx, filters = {}) => api.get(`/reports/daily/company/${company(ctx)}`, filters).then((payload) => unwrap(payload).data),
    generate: (ctx, form) => api.post(`/reports/generate/company/${company(ctx)}`, form),
    generateDaily: (ctx, days) => api.post(`/reports/daily/company/${company(ctx)}/generate`, { days }),
    cleanCache: (ctx) => api.post(`/reports/cache/company/${company(ctx)}/clean`, {}),
};

export const audit = {
    list: (ctx, filters = {}) => paginate(`/audit/company/${company(ctx)}`, filters),
    stats: (ctx) => api.get(`/audit/company/${company(ctx)}/stats`).then((payload) => unwrap(payload).data),
    critical: (ctx, filters = {}) => paginate(`/audit/company/${company(ctx)}/critical`, filters),
    export: (ctx, filters = {}) => api.post(`/audit/company/${company(ctx)}/export`, filters),
};

export const payouts = {
    list: (ctx, filters = {}) => paginate(`/payouts/company/${company(ctx)}`, filters),
    show: (ctx, id) => api.get(`/payouts/company/${company(ctx)}/${id}`).then((payload) => unwrap(payload).data),
    create: (ctx, form) => api.post(`/payouts/company/${company(ctx)}`, form),
    process: (ctx, id) => api.post(`/payouts/company/${company(ctx)}/${id}/process`, {}),
    cancel: (ctx, id, reason) => api.post(`/payouts/company/${company(ctx)}/${id}/cancel`, reason ? { reason } : {}),
    stats: (ctx) => api.get(`/payouts/company/${company(ctx)}/stats`).then((payload) => unwrap(payload).data),
};
