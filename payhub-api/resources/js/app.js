import './bootstrap';

import Alpine from 'alpinejs';

import { api, request, unwrap, setCompany, clearSession, storedCompany, ApiError } from './console/api';
import * as format from './console/format';
import * as resources from './console/resources';
import { consoleStore } from './console/store';

window.Alpine = Alpine;

/**
 * Espace de noms unique consommé par les scripts inline des vues Blade.
 * Les vues ne font aucun `import` : elles utilisent `window.PayHub`.
 */
window.PayHub = {
    api,
    request,
    unwrap,
    setCompany,
    clearSession,
    storedCompany,
    ApiError,
    format,
    resources,
};

Alpine.data('consoleStore', consoleStore);

// Helpers de formatage exposés globalement pour les attributs Alpine (`x-text`).
Object.assign(window.PayHub, {
    money: format.formatMinor,
    dateTime: format.formatDateTime,
    date: format.formatDate,
    badgeClass: format.badgeClass,
    statusLabel: format.statusLabel,
    toneFor: format.toneFor,
    parseMinor: format.parseMinorInput,
});

Alpine.start();
