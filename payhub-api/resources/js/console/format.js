/**
 * Formatage d'affichage.
 *
 * L'API renvoie **des entiers en unités mineures** (`amount`, `fee`, `net_amount`)
 * accompagnés de champs déjà formatés (`*_formatted`). Les helpers ci-dessous ne
 * servent qu'aux valeurs saisies ou calculées côté client : ils n'effectuent
 * jamais d'arithmétique flottante sur des montants.
 */

const ZERO_DECIMAL = new Set(['BIF', 'XOF', 'XAF', 'RWF', 'JPY', 'KMF', 'GNF', 'CLP', 'ISK', 'VND', 'UGX', 'DJF', 'PYG', 'KRW']);

const LOCALES = { BIF: 'fr-BI', EUR: 'fr-FR', USD: 'en-US', GBP: 'en-GB', KES: 'en-KE' };

export function currencyExponent(currency) {
    return ZERO_DECIMAL.has(String(currency ?? '').toUpperCase()) ? 0 : 2;
}

export function formatNumber(value, locale = 'fr-FR') {
    return new Intl.NumberFormat(locale, { maximumFractionDigits: 2 }).format(Number(value ?? 0));
}

/** 9750 BIF → « 9 750 FBu » ; 1250 EUR → « 12,50 € ». */
export function formatMinor(amount, currency = 'BIF') {
    const code = String(currency ?? 'BIF').toUpperCase();
    const exponent = currencyExponent(code);
    const value = Number(amount ?? 0) / 10 ** exponent;

    try {
        return new Intl.NumberFormat(LOCALES[code] ?? 'fr-FR', {
            style: 'currency',
            currency: code,
            minimumFractionDigits: exponent,
            maximumFractionDigits: exponent,
        }).format(value);
    } catch {
        return `${formatNumber(value)} ${code}`;
    }
}

export function formatPercent(value) {
    return `${formatNumber(Number(value ?? 0))} %`;
}

export function formatDateTime(value) {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime())
        ? String(value)
        : new Intl.DateTimeFormat('fr-FR', { dateStyle: 'short', timeStyle: 'short' }).format(date);
}

export function formatDate(value) {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? String(value) : new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium' }).format(date);
}

export function relativeTime(value) {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return String(value);
    }

    const seconds = Math.round((date.getTime() - Date.now()) / 1000);
    const units = [
        ['year', 31536000],
        ['month', 2592000],
        ['day', 86400],
        ['hour', 3600],
        ['minute', 60],
        ['second', 1],
    ];
    const formatter = new Intl.RelativeTimeFormat('fr-FR', { numeric: 'auto' });

    for (const [unit, secondsInUnit] of units) {
        if (Math.abs(seconds) >= secondsInUnit || unit === 'second') {
            return formatter.format(Math.round(seconds / secondsInUnit), unit);
        }
    }

    return '—';
}

/**
 * Convertit une saisie utilisateur en entier d'unités mineures.
 * « 10 000 » en BIF → 10000 ; « 12,50 » en EUR → 1250. Renvoie `null` si invalide.
 */
export function parseMinorInput(input, currency = 'BIF') {
    const normalized = String(input ?? '')
        .replace(/[\s\u00a0\u202f]/g, '')
        .replace(',', '.');

    if (normalized === '' || !/^\d+(\.\d+)?$/.test(normalized)) {
        return null;
    }

    const exponent = currencyExponent(currency);
    const [whole, decimals = ''] = normalized.split('.');

    if (exponent === 0) {
        return Number(whole);
    }

    return Number(whole + (decimals + '0'.repeat(exponent)).slice(0, exponent));
}

/** Inverse : entier d'unités mineures → chaîne éditable (« 12.50 »). */
export function toMinorInput(amount, currency = 'BIF') {
    const exponent = currencyExponent(currency);
    const value = Number(amount ?? 0);

    if (exponent === 0) {
        return String(value);
    }

    return (value / 10 ** exponent).toFixed(exponent);
}

const TONES = {
    success: 'emerald',
    succeeded: 'emerald',
    active: 'emerald',
    delivered: 'emerald',
    sent: 'emerald',
    paid: 'emerald',
    posted: 'emerald',
    available: 'emerald',
    pending: 'amber',
    retry: 'amber',
    processing: 'sky',
    validating: 'sky',
    frozen: 'sky',
    created: 'slate',
    draft: 'slate',
    cancelled: 'slate',
    expired: 'slate',
    inactive: 'slate',
    void: 'slate',
    failed: 'rose',
    revoked: 'rose',
    suspended: 'rose',
    blocked: 'rose',
    refunded: 'violet',
    partially_refunded: 'violet',
};

const LABELS = {
    created: 'Créé',
    validating: 'Validation',
    pending: 'En attente',
    processing: 'En cours',
    success: 'Réussi',
    succeeded: 'Réussi',
    failed: 'Échoué',
    cancelled: 'Annulé',
    expired: 'Expiré',
    refunded: 'Remboursé',
    partially_refunded: 'Part. remboursé',
    active: 'Actif',
    inactive: 'Inactif',
    suspended: 'Suspendu',
    revoked: 'Révoqué',
    delivered: 'Livré',
    sent: 'Envoyé',
    retry: 'Nouvelle tentative',
    paid: 'Payée',
    draft: 'Brouillon',
    blocked: 'Bloqué',
    frozen: 'Gelé',
    posted: 'Validée',
    void: 'Annulée',
    available: 'Disponible',
};

const BADGE_CLASSES = {
    emerald: 'bg-brand-100 text-brand-800',
    amber: 'bg-amber-100 text-amber-800',
    sky: 'bg-sky-100 text-sky-800',
    rose: 'bg-rose-100 text-rose-700',
    violet: 'bg-violet-100 text-violet-700',
    slate: 'bg-ink-100 text-ink-600',
};

export const TONE_CLASSES = BADGE_CLASSES;

export function toneFor(status) {
    return TONES[String(status ?? '').toLowerCase()] ?? 'slate';
}

export function badgeClass(status) {
    return BADGE_CLASSES[toneFor(status)] ?? BADGE_CLASSES.slate;
}

export function statusLabel(status) {
    return LABELS[String(status ?? '').toLowerCase()] ?? (status ? String(status) : '—');
}

export function maskKey(key) {
    const value = String(key ?? '');

    if (value.length <= 12) {
        return value || '—';
    }

    return `${value.slice(0, 8)}…${value.slice(-4)}`;
}

export function humanBytes(bytes) {
    const value = Number(bytes ?? 0);

    if (value < 1024) {
        return `${value} o`;
    }

    if (value < 1024 ** 2) {
        return `${formatNumber(value / 1024)} Ko`;
    }

    return `${formatNumber(value / 1024 ** 2)} Mo`;
}

export function truncate(value, length = 60) {
    const text = String(value ?? '');

    return text.length > length ? `${text.slice(0, length - 1)}…` : text;
}
