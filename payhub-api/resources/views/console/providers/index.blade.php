@extends('console.layouts.app')

@section('content')
<div x-data="providersPage()" x-init="booted ? load() : $watch('booted', (ready) => ready && load())">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-ink-400">Développement</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Fournisseurs & frais</h1>
            <p class="mt-1 max-w-2xl text-sm text-ink-600">
                Activez les PSP de l'entreprise et pilotez les règles de frais appliquées à chaque paiement.
            </p>
        </div>
        <button type="button" class="btn-secondary btn-sm" @click="load()" :disabled="loading">
            <x-console.icon name="refresh" class="h-4 w-4" />
            Actualiser
        </button>
    </div>

    <x-console.alert tone="danger" x-show="error" x-cloak class="mb-4">
        <span x-text="error"></span>
    </x-console.alert>

    <div class="grid gap-4 lg:grid-cols-2">
        {{-- Fournisseurs configurés --}}
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Fournisseurs de l'entreprise</h2>
                    <p class="mt-0.5 text-xs text-ink-500">Mode, priorité et état de santé.</p>
                </div>
            </div>

            <div class="divide-y divide-ink-100">
                <template x-if="!loading && configured.length === 0">
                    <div class="px-5">
                        @include('console.partials.empty', [
                            'icon' => 'plug',
                            'title' => 'Aucun fournisseur configuré',
                            'message' => 'Sélectionnez un PSP dans le catalogue pour activer l\'encaissement.',
                        ])
                    </div>
                </template>

                <template x-for="item in configured" :key="item.id">
                    <div class="flex items-start justify-between gap-3 px-5 py-4">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="text-sm font-medium text-ink-900" x-text="item.provider?.name ?? '—'"></p>
                                <span x-show="item.is_default" class="badge bg-brand-100 text-brand-800">Par défaut</span>
                                <span class="badge"
                                      :class="item.is_available ? 'bg-brand-100 text-brand-800' : 'bg-rose-100 text-rose-700'"
                                      x-text="item.health_status ?? (item.is_available ? 'Disponible' : 'Indisponible')"></span>
                            </div>
                            <p class="mt-1 text-xs text-ink-500">
                                Mode <span class="font-medium" x-text="item.mode ?? '—'"></span>
                                · priorité <span class="font-mono" x-text="item.priority ?? 0"></span>
                            </p>
                        </div>

                        <div class="flex shrink-0 flex-wrap justify-end gap-1">
                            <button x-show="can('configure_provider')" x-cloak type="button" class="btn-ghost btn-sm"
                                    @click="checkHealth(item)">
                                Tester
                            </button>
                            <button
                                x-show="can('configure_provider') && !item.is_default"
                                x-cloak
                                type="button"
                                class="btn-ghost btn-sm"
                                @click="setDefault(item)"
                            >
                                Définir par défaut
                            </button>
                            <button x-show="can('configure_provider')" x-cloak type="button"
                                    class="btn-ghost btn-sm text-rose-600 hover:bg-rose-50"
                                    @click="removeProvider(item)">
                                Retirer
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        {{-- Catalogue --}}
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Catalogue disponible</h2>
                    <p class="mt-0.5 text-xs text-ink-500">Fournisseurs actifs sur la plateforme.</p>
                </div>
            </div>

            <div class="divide-y divide-ink-100">
                <template x-if="!loading && catalog.length === 0">
                    <div class="px-5 py-8 text-center text-xs text-ink-500">Aucun fournisseur disponible.</div>
                </template>

                <template x-for="provider in catalog" :key="provider.id">
                    <div class="flex items-center justify-between gap-3 px-5 py-3">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-ink-900" x-text="provider.name"></p>
                            <p class="text-xs text-ink-500">
                                <span x-text="provider.type_label ?? provider.type"></span>
                                <template x-if="provider.supports_refund">
                                    <span> · remboursement</span>
                                </template>
                                <template x-if="provider.supports_recurring">
                                    <span> · récurrent</span>
                                </template>
                            </p>
                        </div>
                        <button
                            x-show="can('configure_provider') && !isConfigured(provider.id)"
                            x-cloak
                            type="button"
                            class="btn-secondary btn-sm shrink-0"
                            @click="openConfigure(provider)"
                        >
                            Configurer
                        </button>
                        <span x-show="isConfigured(provider.id)" class="badge shrink-0 bg-ink-100 text-ink-600">Configuré</span>
                    </div>
                </template>
            </div>
        </div>
    </div>

    {{-- Règles de frais --}}
    <div class="card mt-4 overflow-hidden">
        <div class="card-header">
            <div>
                <h2 class="card-title">Règles de frais</h2>
                <p class="mt-0.5 text-xs text-ink-500">
                    Les montants fixes sont des entiers en unités mineures (échelle 12 en interne via bcmath).
                </p>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" class="btn-secondary btn-sm" @click="openSimulator()">Simuler</button>
                <button x-show="can('configure_provider')" x-cloak type="button" class="btn-primary btn-sm" @click="openFee()">
                    <x-console.icon name="plus" class="h-4 w-4" />
                    Nouvelle règle
                </button>
            </div>
        </div>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Type</th>
                        <th scope="col">Devise</th>
                        <th scope="col" class="text-right">Pourcentage</th>
                        <th scope="col" class="text-right">Fixe</th>
                        <th scope="col" class="text-right">Bornes</th>
                        <th scope="col">Fournisseur</th>
                        <th scope="col">État</th>
                        <th scope="col" class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-if="feesLoading">
                        <tr><td colspan="8" class="py-8 text-center text-sm text-ink-400">Chargement…</td></tr>
                    </template>

                    <template x-if="!feesLoading && fees.length === 0">
                        <tr>
                            <td colspan="8">
                                @include('console.partials.empty', [
                                    'icon' => 'chart',
                                    'title' => 'Aucune règle de frais',
                                    'message' => 'À défaut, les frais par défaut de la plateforme s\'appliquent.',
                                ])
                            </td>
                        </tr>
                    </template>

                    <template x-for="fee in fees" :key="fee.id">
                        <tr>
                            <td class="text-xs font-medium" x-text="fee.fee_type"></td>
                            <td class="font-mono text-xs" x-text="fee.currency"></td>
                            <td class="text-right font-mono text-sm tabular-nums" x-text="`${fee.percentage} %`"></td>
                            <td class="text-right font-mono text-sm tabular-nums"
                                x-text="fee.fixed_amount_formatted ?? money(fee.fixed_amount, fee.currency)"></td>
                            <td class="text-right text-xs text-ink-500">
                                <span x-text="fee.min_amount_formatted ?? '—'"></span>
                                <span class="mx-0.5 text-ink-300">→</span>
                                <span x-text="fee.max_amount_formatted ?? '∞'"></span>
                            </td>
                            <td class="text-xs text-ink-600" x-text="fee.provider?.name ?? 'Tous'"></td>
                            <td>
                                <span class="badge"
                                      :class="fee.is_active ? 'bg-brand-100 text-brand-800' : 'bg-ink-100 text-ink-600'"
                                      x-text="fee.is_active ? 'Active' : 'Inactive'"></span>
                            </td>
                            <td class="text-right">
                                <div class="flex justify-end gap-1">
                                    <button x-show="can('configure_provider')" x-cloak type="button" class="btn-ghost btn-sm"
                                            @click="toggleFee(fee)" x-text="fee.is_active ? 'Désactiver' : 'Activer'"></button>
                                    <button x-show="can('configure_provider')" x-cloak type="button"
                                            class="btn-ghost btn-sm text-rose-600 hover:bg-rose-50"
                                            @click="deleteFee(fee)">
                                        Supprimer
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Configuration d'un fournisseur --}}
    <div x-show="configureOpen" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-ink-950/50 sm:items-center sm:p-4"
         role="dialog" aria-modal="true" @keydown.escape.window="configureOpen = false">
        <div class="w-full max-w-lg rounded-t-2xl bg-white shadow-xl sm:rounded-2xl" @click.outside="configureOpen = false">
            <div class="border-b border-ink-100 px-5 py-4">
                <h2 class="text-base font-semibold text-ink-900">
                    Configurer <span x-text="configureTarget?.name"></span>
                </h2>
                <p class="mt-0.5 text-xs text-ink-500">Les identifiants sont chiffrés au repos par l'API.</p>
            </div>

            <form class="space-y-4 px-5 py-4" @submit.prevent="submitConfigure()">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="provider-mode">Mode</label>
                        <select id="provider-mode" class="input" x-model="configureForm.mode">
                            <option value="sandbox">Sandbox</option>
                            <option value="production">Production</option>
                        </select>
                    </div>
                    <div>
                        <label class="label" for="provider-priority">Priorité</label>
                        <input id="provider-priority" type="number" min="0" class="input" x-model.number="configureForm.priority">
                    </div>
                </div>

                <div>
                    <label class="label" for="provider-client-id">Client ID / API key</label>
                    <input id="provider-client-id" class="input font-mono text-xs" x-model="configureForm.credentials.api_key">
                </div>
                <div>
                    <label class="label" for="provider-secret">Secret / API secret</label>
                    <input id="provider-secret" type="password" class="input font-mono text-xs" x-model="configureForm.credentials.api_secret">
                </div>
                <div>
                    <label class="label" for="provider-webhook-secret">Secret webhook PSP</label>
                    <input id="provider-webhook-secret" type="password" class="input font-mono text-xs" x-model="configureForm.credentials.webhook_secret">
                </div>

                <label class="flex items-center gap-2 text-sm text-ink-700">
                    <input type="checkbox" class="h-4 w-4 rounded border-ink-300 text-brand-600" x-model="configureForm.is_default">
                    Définir comme fournisseur par défaut
                </label>

                <x-console.alert tone="danger" x-show="configureError" x-cloak>
                    <span x-text="configureError"></span>
                </x-console.alert>
            </form>

            <div class="flex justify-end gap-2 border-t border-ink-100 bg-ink-50/60 px-5 py-3">
                <button type="button" class="btn-secondary btn-sm" @click="configureOpen = false">Annuler</button>
                <button type="button" class="btn-primary btn-sm" :disabled="saving" @click="submitConfigure()">
                    <span x-text="saving ? 'Enregistrement…' : 'Enregistrer'"></span>
                </button>
            </div>
        </div>
    </div>

    {{-- Nouvelle règle de frais --}}
    <div x-show="feeOpen" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-ink-950/50 sm:items-center sm:p-4"
         role="dialog" aria-modal="true" @keydown.escape.window="feeOpen = false">
        <div class="w-full max-w-lg rounded-t-2xl bg-white shadow-xl sm:rounded-2xl" @click.outside="feeOpen = false">
            <div class="border-b border-ink-100 px-5 py-4">
                <h2 class="text-base font-semibold text-ink-900">Nouvelle règle de frais</h2>
            </div>

            <form class="space-y-4 px-5 py-4" @submit.prevent="submitFee()">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="fee-type">Type</label>
                        <select id="fee-type" class="input" x-model="feeForm.fee_type">
                            <option value="transaction">Transaction</option>
                            <option value="refund">Remboursement</option>
                            <option value="payout">Payout</option>
                            <option value="subscription">Abonnement</option>
                        </select>
                    </div>
                    <div>
                        <label class="label" for="fee-currency">Devise</label>
                        <input id="fee-currency" class="input uppercase" maxlength="3" x-model="feeForm.currency">
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="fee-percentage">Pourcentage</label>
                        <input id="fee-percentage" type="number" step="0.01" min="0" max="100" class="input" x-model.number="feeForm.percentage">
                    </div>
                    <div>
                        <label class="label" for="fee-fixed">Montant fixe (unités mineures)</label>
                        <input id="fee-fixed" type="number" min="0" class="input font-mono" x-model.number="feeForm.fixed_amount">
                        <p class="hint">250 = 250 BIF (devise sans décimale).</p>
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="fee-min">Montant minimum</label>
                        <input id="fee-min" type="number" min="0" class="input font-mono" x-model.number="feeForm.min_amount">
                    </div>
                    <div>
                        <label class="label" for="fee-max">Montant maximum</label>
                        <input id="fee-max" type="number" min="0" class="input font-mono" x-model.number="feeForm.max_amount">
                    </div>
                </div>

                <div>
                    <label class="label" for="fee-provider">Fournisseur (optionnel)</label>
                    <select id="fee-provider" class="input" x-model="feeForm.provider_id">
                        <option value="">Tous les fournisseurs</option>
                        <template x-for="provider in catalog" :key="provider.id">
                            <option :value="provider.id" x-text="provider.name"></option>
                        </template>
                    </select>
                </div>

                <x-console.alert tone="danger" x-show="feeError" x-cloak>
                    <span x-text="feeError"></span>
                </x-console.alert>
            </form>

            <div class="flex justify-end gap-2 border-t border-ink-100 bg-ink-50/60 px-5 py-3">
                <button type="button" class="btn-secondary btn-sm" @click="feeOpen = false">Annuler</button>
                <button type="button" class="btn-primary btn-sm" :disabled="saving" @click="submitFee()">
                    <span x-text="saving ? 'Enregistrement…' : 'Créer la règle'"></span>
                </button>
            </div>
        </div>
    </div>

    {{-- Simulateur --}}
    <div x-show="simulatorOpen" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-ink-950/50 sm:items-center sm:p-4"
         role="dialog" aria-modal="true" @keydown.escape.window="simulatorOpen = false">
        <div class="w-full max-w-md rounded-t-2xl bg-white shadow-xl sm:rounded-2xl" @click.outside="simulatorOpen = false">
            <div class="border-b border-ink-100 px-5 py-4">
                <h2 class="text-base font-semibold text-ink-900">Simuler des frais</h2>
                <p class="mt-0.5 text-xs text-ink-500">Calcul serveur, sans effet comptable.</p>
            </div>

            <form class="space-y-4 px-5 py-4" @submit.prevent="runSimulation()">
                <div>
                    <label class="label" for="sim-amount">Montant (unités mineures)</label>
                    <input id="sim-amount" type="number" class="input font-mono" x-model.number="simForm.amount">
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="sim-currency">Devise</label>
                        <input id="sim-currency" class="input uppercase" maxlength="3" x-model="simForm.currency">
                    </div>
                    <div>
                        <label class="label" for="sim-type">Type</label>
                        <select id="sim-type" class="input" x-model="simForm.fee_type">
                            <option value="transaction">Transaction</option>
                            <option value="refund">Remboursement</option>
                            <option value="payout">Payout</option>
                        </select>
                    </div>
                </div>

                <template x-if="simulation">
                    <div class="rounded-lg bg-ink-50 p-3 font-mono text-xs text-ink-800">
                        <pre class="scroll-thin overflow-x-auto" x-text="JSON.stringify(simulation, null, 2)"></pre>
                    </div>
                </template>
            </form>

            <div class="flex justify-end gap-2 border-t border-ink-100 bg-ink-50/60 px-5 py-3">
                <button type="button" class="btn-secondary btn-sm" @click="simulatorOpen = false">Fermer</button>
                <button type="button" class="btn-primary btn-sm" :disabled="saving" @click="runSimulation()">Calculer</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    window.providersPage = function () {
        const { providers } = window.PayHub.resources;

        return {
            configured: [],
            catalog: [],
            fees: [],
            loading: false,
            feesLoading: false,
            saving: false,
            error: '',
            configureOpen: false,
            configureTarget: null,
            configureError: '',
            configureForm: { mode: 'sandbox', priority: 0, is_default: false, credentials: {} },
            feeOpen: false,
            feeError: '',
            feeForm: { fee_type: 'transaction', currency: '', percentage: 2.5, fixed_amount: 0, min_amount: null, max_amount: null, provider_id: '' },
            simulatorOpen: false,
            simForm: { amount: 10000, currency: '', fee_type: 'transaction' },
            simulation: null,

            isConfigured(providerId) {
                return this.configured.some((item) => Number(item.provider?.id) === Number(providerId));
            },

            async load() {
                this.loading = true;
                this.error = '';

                try {
                    const [configured, catalog] = await Promise.all([
                        this.track(providers.configured(this.ctx).catch(() => [])),
                        this.track(providers.catalog(this.ctx)),
                    ]);

                    this.configured = Array.isArray(configured) ? configured : [];
                    this.catalog = Array.isArray(catalog) ? catalog : [];
                    await this.loadFees();
                } catch (error) {
                    this.error = error?.message ?? 'Chargement impossible.';
                } finally {
                    this.loading = false;
                }
            },

            async loadFees() {
                this.feesLoading = true;

                try {
                    const fees = await this.track(providers.fees(this.ctx));
                    this.fees = Array.isArray(fees) ? fees : [];
                } catch {
                    this.fees = [];
                } finally {
                    this.feesLoading = false;
                }
            },

            openConfigure(provider) {
                this.configureTarget = provider;
                this.configureError = '';
                this.configureForm = {
                    mode: 'sandbox',
                    priority: 0,
                    is_default: this.configured.length === 0,
                    credentials: {},
                };
                this.configureOpen = true;
            },

            async submitConfigure() {
                this.saving = true;
                this.configureError = '';

                try {
                    const response = await this.track(providers.configure(this.ctx, {
                        provider_id: this.configureTarget.id,
                        ...this.configureForm,
                    }));

                    this.notify(response?.message ?? 'Fournisseur configuré.');
                    this.configureOpen = false;
                    await this.load();
                } catch (error) {
                    this.configureError = error?.firstError?.() ?? error?.message ?? 'Configuration impossible.';
                } finally {
                    this.saving = false;
                }
            },

            async setDefault(item) {
                try {
                    const response = await this.track(providers.setDefault(this.ctx, item.provider.id));
                    this.notify(response?.message ?? 'Fournisseur par défaut défini.');
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                }
            },

            async checkHealth(item) {
                try {
                    const response = await this.track(providers.health(this.ctx, item.provider.id));
                    this.notify(`État : ${response?.data?.label ?? response?.data?.health_status ?? 'inconnu'}`, 'sky');
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                }
            },

            async removeProvider(item) {
                const confirmed = await this.confirm({
                    title: 'Retirer ce fournisseur ?',
                    message: `« ${item.provider?.name} » ne pourra plus être utilisé pour encaisser.`,
                    confirmLabel: 'Retirer',
                });

                if (!confirmed) {
                    return;
                }

                try {
                    const response = await this.track(providers.remove(this.ctx, item.provider.id));
                    this.notify(response?.message ?? 'Fournisseur retiré.');
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                }
            },

            openFee() {
                this.feeError = '';
                this.feeForm = {
                    fee_type: 'transaction',
                    currency: this.currency,
                    percentage: 2.5,
                    fixed_amount: 0,
                    min_amount: null,
                    max_amount: null,
                    provider_id: '',
                };
                this.feeOpen = true;
            },

            async submitFee() {
                this.saving = true;
                this.feeError = '';

                const body = { ...this.feeForm };
                body.currency = (body.currency || this.currency).toUpperCase();
                body.provider_id = body.provider_id === '' ? null : Number(body.provider_id);
                body.min_amount = body.min_amount === '' ? null : body.min_amount;
                body.max_amount = body.max_amount === '' ? null : body.max_amount;
                body.is_active = true;

                try {
                    const response = await this.track(providers.createFee(this.ctx, body));
                    this.notify(response?.message ?? 'Règle créée.');
                    this.feeOpen = false;
                    await this.loadFees();
                } catch (error) {
                    this.feeError = error?.firstError?.() ?? error?.message ?? 'Création impossible.';
                } finally {
                    this.saving = false;
                }
            },

            async toggleFee(fee) {
                try {
                    const response = await this.track(providers.toggleFee(this.ctx, fee.id, !fee.is_active));
                    this.notify(response?.message ?? 'Règle mise à jour.');
                    await this.loadFees();
                } catch (error) {
                    this.notifyError(error);
                }
            },

            async deleteFee(fee) {
                const confirmed = await this.confirm({
                    title: 'Supprimer cette règle ?',
                    message: 'Les paiements futurs utiliseront la règle suivante ou les frais par défaut.',
                    confirmLabel: 'Supprimer',
                });

                if (!confirmed) {
                    return;
                }

                try {
                    const response = await this.track(providers.deleteFee(this.ctx, fee.id));
                    this.notify(response?.message ?? 'Règle supprimée.');
                    await this.loadFees();
                } catch (error) {
                    this.notifyError(error);
                }
            },

            openSimulator() {
                this.simulation = null;
                this.simForm.currency = this.currency;
                this.simulatorOpen = true;
            },

            async runSimulation() {
                this.saving = true;

                try {
                    this.simulation = await this.track(providers.simulateFee(this.ctx, {
                        ...this.simForm,
                        currency: (this.simForm.currency || this.currency).toUpperCase(),
                    }));
                } catch (error) {
                    this.notifyError(error);
                } finally {
                    this.saving = false;
                }
            },
        };
    };
</script>
@endpush
