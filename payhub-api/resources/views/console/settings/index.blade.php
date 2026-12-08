@extends('console.layouts.app')

@section('content')
<div x-data="settingsPage()" x-init="booted ? load() : $watch('booted', (ready) => ready && load())">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-ink-400">Organisation</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Paramètres</h1>
            <p class="mt-1 max-w-2xl text-sm text-ink-600">
                Identité de l'entreprise, préférences de la console et URLs de retour.
            </p>
        </div>
        <button type="button" class="btn-secondary btn-sm" @click="load()" :disabled="loading">
            <x-console.icon name="refresh" class="h-4 w-4" />
            Recharger
        </button>
    </div>

    <x-console.alert tone="danger" x-show="error" x-cloak class="mb-4">
        <span x-text="error"></span>
    </x-console.alert>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            {{-- Identité --}}
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">Identité de l'entreprise</h2>
                    <span class="badge" :class="badgeClass(company?.status)" x-text="company?.status_label ?? statusLabel(company?.status)"></span>
                </div>

                <form class="space-y-4 p-5" @submit.prevent="saveCompany()">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="label" for="company-name">Nom</label>
                            <input id="company-name" class="input" x-model="companyForm.name" :disabled="!can('update_company')">
                        </div>
                        <div>
                            <label class="label" for="company-email">E-mail de contact</label>
                            <input id="company-email" type="email" class="input" x-model="companyForm.email" :disabled="!can('update_company')">
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="label" for="company-phone">Téléphone</label>
                            <input id="company-phone" class="input" x-model="companyForm.phone" :disabled="!can('update_company')">
                        </div>
                        <div>
                            <label class="label" for="company-website">Site web</label>
                            <input id="company-website" class="input" x-model="companyForm.website" :disabled="!can('update_company')">
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <div>
                            <label class="label" for="company-currency">Devise</label>
                            <input id="company-currency" class="input uppercase" maxlength="3" x-model="companyForm.default_currency" :disabled="!can('update_company')">
                        </div>
                        <div>
                            <label class="label" for="company-timezone">Fuseau horaire</label>
                            <input id="company-timezone" class="input" x-model="companyForm.timezone" :disabled="!can('update_company')">
                        </div>
                        <div>
                            <label class="label" for="company-tax">NIF / TVA</label>
                            <input id="company-tax" class="input" x-model="companyForm.tax_number" :disabled="!can('update_company')">
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="label" for="company-city">Ville</label>
                            <input id="company-city" class="input" x-model="companyForm.city" :disabled="!can('update_company')">
                        </div>
                        <div>
                            <label class="label" for="company-country">Pays</label>
                            <input id="company-country" class="input" x-model="companyForm.country" :disabled="!can('update_company')">
                        </div>
                    </div>

                    <x-console.alert tone="danger" x-show="companyError" x-cloak>
                        <span x-text="companyError"></span>
                    </x-console.alert>

                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary btn-sm" :disabled="saving || !can('update_company')">
                            Enregistrer l'entreprise
                        </button>
                    </div>
                </form>
            </div>

            {{-- Préférences --}}
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">Préférences</h2>
                </div>

                <form class="space-y-4 p-5" @submit.prevent="saveSettings()">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="label" for="settings-currency">Devise d'affichage</label>
                            <input id="settings-currency" class="input uppercase" maxlength="3" x-model="settingsForm.currency">
                        </div>
                        <div>
                            <label class="label" for="settings-language">Langue</label>
                            <select id="settings-language" class="input" x-model="settingsForm.language">
                                <option value="fr">Français</option>
                                <option value="en">English</option>
                                <option value="es">Español</option>
                                <option value="pt">Português</option>
                                <option value="ar">العربية</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="label" for="settings-theme">Thème</label>
                            <select id="settings-theme" class="input" x-model="settingsForm.theme">
                                <option value="light">Clair</option>
                                <option value="dark">Sombre</option>
                                <option value="auto">Automatique</option>
                            </select>
                        </div>
                        <div>
                            <label class="label" for="settings-timezone">Fuseau horaire</label>
                            <input id="settings-timezone" class="input" x-model="settingsForm.timezone">
                        </div>
                    </div>

                    <div>
                        <label class="label" for="settings-webhook">URL webhook par défaut</label>
                        <input id="settings-webhook" class="input font-mono text-xs" x-model="settingsForm.webhook_url" placeholder="https://exemple.bi/webhooks/payhub">
                    </div>

                    <div>
                        <label class="label" for="settings-callback">URL de retour après paiement</label>
                        <input id="settings-callback" class="input font-mono text-xs" x-model="settingsForm.callback_url" placeholder="https://exemple.bi/paiement/retour">
                    </div>

                    <label class="flex items-center gap-2 text-sm text-ink-700">
                        <input type="checkbox" class="h-4 w-4 rounded border-ink-300 text-brand-600" x-model="settingsForm.notifications_enabled">
                        Recevoir les notifications opérationnelles par e-mail
                    </label>

                    <x-console.alert tone="danger" x-show="settingsError" x-cloak>
                        <span x-text="settingsError"></span>
                    </x-console.alert>

                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary btn-sm" :disabled="saving">
                            Enregistrer les préférences
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Colonne latérale --}}
        <div class="space-y-4">
            <div class="card card-body">
                <h2 class="card-title">État de la plateforme</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex items-center justify-between">
                        <dt class="text-ink-500">Paiements possibles</dt>
                        <dd class="badge" :class="company?.can_process_payments ? 'bg-brand-100 text-brand-800' : 'bg-rose-100 text-rose-700'"
                            x-text="company?.can_process_payments ? 'Oui' : 'Non'"></dd>
                    </div>
                    <div class="flex items-center justify-between">
                        <dt class="text-ink-500">Entreprise bloquante</dt>
                        <dd class="badge" :class="company?.is_blocking ? 'bg-rose-100 text-rose-700' : 'bg-ink-100 text-ink-600'"
                            x-text="company?.is_blocking ? 'Oui' : 'Non'"></dd>
                    </div>
                    <div class="flex items-center justify-between">
                        <dt class="text-ink-500">Identifiant</dt>
                        <dd class="font-mono text-xs" x-text="company?.id ?? '—'"></dd>
                    </div>
                    <div class="flex items-center justify-between">
                        <dt class="text-ink-500">UUID</dt>
                        <dd class="max-w-[140px] truncate font-mono text-[11px]" x-text="company?.uuid ?? '—'"></dd>
                    </div>
                </dl>
            </div>

            <div class="card card-body">
                <h2 class="card-title">Notifications</h2>
                <p class="mt-1 text-xs text-ink-500">
                    Bascule immédiate côté API, sans réenregistrer le formulaire.
                </p>
                <button type="button" class="btn-secondary btn-sm mt-3 w-full" @click="toggleNotifications()">
                    <span x-text="settingsForm.notifications_enabled ? 'Désactiver les notifications' : 'Activer les notifications'"></span>
                </button>
            </div>

            <div class="card card-body bg-ink-900 text-white">
                <h2 class="text-sm font-semibold">Support</h2>
                <p class="mt-1 text-xs text-ink-300">
                    Une question sur votre intégration ou un incident de production ?
                </p>
                <a :href="`mailto:${supportEmail}`" class="mt-3 inline-flex text-xs font-medium text-brand-400 hover:underline"
                   x-text="supportEmail"></a>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    window.settingsPage = function () {
        const { companySettings } = window.PayHub.resources;
        const { badgeClass, statusLabel } = window.PayHub.format;

        return {
            company: null,
            loading: false,
            saving: false,
            error: '',
            companyError: '',
            settingsError: '',
            badgeClass,
            statusLabel,
            companyForm: {},
            settingsForm: {},

            async load() {
                this.loading = true;
                this.error = '';

                try {
                    const [company, settings] = await Promise.all([
                        this.track(companySettings.company(this.ctx)),
                        this.track(companySettings.show(this.ctx)),
                    ]);

                    this.company = company;
                    this.companyForm = {
                        name: company?.name ?? '',
                        email: company?.email ?? '',
                        phone: company?.phone ?? '',
                        website: company?.website ?? '',
                        default_currency: company?.default_currency ?? 'BIF',
                        timezone: company?.timezone ?? 'Africa/Bujumbura',
                        tax_number: company?.tax_number ?? '',
                        city: company?.city ?? '',
                        country: company?.country ?? '',
                    };

                    this.settingsForm = {
                        currency: settings?.currency ?? company?.default_currency ?? 'BIF',
                        language: settings?.language ?? 'fr',
                        theme: settings?.theme ?? 'light',
                        timezone: settings?.timezone ?? company?.timezone ?? 'Africa/Bujumbura',
                        webhook_url: settings?.webhook_url ?? '',
                        callback_url: settings?.callback_url ?? '',
                        notifications_enabled: Boolean(settings?.notifications_enabled),
                    };
                } catch (error) {
                    this.error = error?.message ?? 'Chargement impossible.';
                } finally {
                    this.loading = false;
                }
            },

            async saveCompany() {
                this.saving = true;
                this.companyError = '';

                try {
                    const response = await this.track(companySettings.updateCompany(this.ctx, this.companyForm));
                    this.notify(response?.message ?? 'Entreprise mise à jour.');
                    await this.load();
                } catch (error) {
                    this.companyError = error?.firstError?.() ?? error?.message ?? 'Enregistrement impossible.';
                } finally {
                    this.saving = false;
                }
            },

            async saveSettings() {
                this.saving = true;
                this.settingsError = '';

                try {
                    const response = await this.track(companySettings.update(this.ctx, this.settingsForm));
                    this.notify(response?.message ?? 'Préférences enregistrées.');
                    await this.load();
                } catch (error) {
                    this.settingsError = error?.firstError?.() ?? error?.message ?? 'Enregistrement impossible.';
                } finally {
                    this.saving = false;
                }
            },

            async toggleNotifications() {
                try {
                    const response = await this.track(companySettings.toggleNotifications(this.ctx));
                    this.settingsForm.notifications_enabled = Boolean(response?.data?.notifications_enabled);
                    this.notify(response?.message ?? 'Préférence mise à jour.');
                } catch (error) {
                    this.notifyError(error);
                }
            },
        };
    };
</script>
@endpush
