@extends('console.layouts.app')

@section('content')
<div x-data="webhooksPage()" x-init="booted ? load() : $watch('booted', (ready) => ready && load())">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-ink-400">Développement</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Webhooks</h1>
            <p class="mt-1 max-w-2xl text-sm text-ink-600">
                Chaque livraison est signée (<span class="kbd">X-PayHub-Signature</span>) et rejouée avec backoff
                en cas d'échec.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="btn-secondary btn-sm" @click="load()" :disabled="loading">
                <x-console.icon name="refresh" class="h-4 w-4" />
                Actualiser
            </button>
            <button x-show="can('create_webhook')" x-cloak type="button" class="btn-primary btn-sm" @click="openCreate()">
                <x-console.icon name="plus" class="h-4 w-4" />
                Ajouter un endpoint
            </button>
        </div>
    </div>

    <x-console.alert tone="danger" x-show="error" x-cloak class="mb-4">
        <span x-text="error"></span>
    </x-console.alert>

    <template x-if="revealedSecret">
        <div class="mb-4">
            <x-console.alert tone="warning" title="Secret de signature affiché une seule fois">
                Vérifiez <span class="kbd">X-PayHub-Signature</span> en HMAC-SHA256 du corps brut avec ce secret.
            </x-console.alert>
            <div class="card card-body mt-3 flex items-center gap-2">
                <code class="scroll-thin flex-1 overflow-x-auto rounded-lg bg-ink-900 px-3 py-2 font-mono text-xs text-amber-300"
                      x-text="revealedSecret"></code>
                <button type="button" class="btn-secondary btn-sm" @click="copy(revealedSecret)">
                    <x-console.icon name="copy" class="h-3.5 w-3.5" />
                </button>
                <button type="button" class="btn-ghost btn-sm" @click="revealedSecret = null">Fermer</button>
            </div>
        </div>
    </template>

    <div class="grid gap-4 lg:grid-cols-5">
        {{-- Endpoints --}}
        <div class="card overflow-hidden lg:col-span-2">
            <div class="card-header">
                <h2 class="card-title">Endpoints</h2>
                <span class="badge bg-ink-100 text-ink-600" x-text="endpoints.length"></span>
            </div>

            <div class="divide-y divide-ink-100">
                <template x-if="!loading && endpoints.length === 0">
                    <div class="px-5">
                        @include('console.partials.empty', [
                            'icon' => 'signal',
                            'title' => 'Aucun endpoint',
                            'message' => 'Déclarez l\'URL HTTPS qui recevra les événements de paiement.',
                        ])
                    </div>
                </template>

                <template x-for="endpoint in endpoints" :key="endpoint.id">
                    <div class="px-5 py-4">
                        <div class="flex items-start justify-between gap-2">
                            <p class="break-all font-mono text-xs text-ink-800" x-text="endpoint.url"></p>
                            <span class="badge shrink-0"
                                  :class="endpoint.is_active ? 'bg-brand-100 text-brand-800' : 'bg-ink-100 text-ink-600'"
                                  x-text="endpoint.is_active ? 'Actif' : 'Inactif'"></span>
                        </div>

                        <div class="mt-2 flex flex-wrap gap-1">
                            <template x-for="event in (endpoint.events ?? [])" :key="event">
                                <span class="badge bg-ink-100 text-[11px] text-ink-600" x-text="event"></span>
                            </template>
                            <span x-show="!endpoint.events || endpoint.events.length === 0"
                                  class="badge bg-ink-100 text-[11px] text-ink-600">Tous les événements</span>
                        </div>

                        <div class="mt-3 flex flex-wrap items-center gap-1">
                            <span class="badge"
                                  :class="endpoint.environment === 'production' ? 'bg-ink-900 text-white' : 'bg-sky-100 text-sky-800'"
                                  x-text="endpoint.environment"></span>
                            <button
                                x-show="can('update_webhook')"
                                x-cloak
                                type="button"
                                class="btn-ghost btn-sm"
                                @click="toggle(endpoint)"
                                x-text="endpoint.is_active ? 'Désactiver' : 'Activer'"
                            ></button>
                            <button
                                x-show="can('update_webhook')"
                                x-cloak
                                type="button"
                                class="btn-ghost btn-sm"
                                @click="openEdit(endpoint)"
                            >
                                Modifier
                            </button>
                            <button
                                x-show="can('delete_webhook')"
                                x-cloak
                                type="button"
                                class="btn-ghost btn-sm text-rose-600 hover:bg-rose-50"
                                @click="destroy(endpoint)"
                            >
                                Supprimer
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        {{-- Livraisons --}}
        <div class="card overflow-hidden lg:col-span-3">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Livraisons</h2>
                    <p class="mt-0.5 text-xs text-ink-500">Tentatives, codes de réponse et prochains essais.</p>
                </div>
                <select class="input w-auto text-xs" x-model="deliveryStatus" @change="reloadDeliveries()">
                    <option value="">Tous statuts</option>
                    <option value="pending">En attente</option>
                    <option value="retry">À rejouer</option>
                    <option value="delivered">Livrées</option>
                    <option value="failed">Échouées</option>
                </select>
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">Événement</th>
                            <th scope="col">Statut</th>
                            <th scope="col" class="text-right">Code</th>
                            <th scope="col" class="text-right">Essais</th>
                            <th scope="col">Créée le</th>
                            <th scope="col" class="text-right"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-if="deliveries.loading">
                            <tr><td colspan="6" class="py-8 text-center text-sm text-ink-400">Chargement…</td></tr>
                        </template>

                        <template x-if="!deliveries.loading && deliveries.rows.length === 0">
                            <tr>
                                <td colspan="6">
                                    @include('console.partials.empty', [
                                        'icon' => 'send',
                                        'title' => 'Aucune livraison',
                                        'message' => 'Les livraisons apparaissent dès le premier paiement traité.',
                                    ])
                                </td>
                            </tr>
                        </template>

                        <template x-for="delivery in deliveries.rows" :key="delivery.id">
                            <tr>
                                <td>
                                    <p class="font-mono text-xs text-ink-800" x-text="delivery.event"></p>
                                    <p class="text-[11px] text-ink-400" x-text="delivery.uuid?.slice(0, 8)"></p>
                                </td>
                                <td>
                                    <span class="badge" :class="badgeClass(delivery.status)"
                                          x-text="delivery.status_label ?? statusLabel(delivery.status)"></span>
                                </td>
                                <td class="text-right font-mono text-xs"
                                    x-text="delivery.response_code ?? '—'"></td>
                                <td class="text-right font-mono text-xs" x-text="delivery.attempts ?? 0"></td>
                                <td class="whitespace-nowrap text-xs text-ink-500" x-text="dateTime(delivery.created_at)"></td>
                                <td class="text-right">
                                    <button
                                        x-show="(delivery.is_failed || delivery.status === 'retry') && can('retry_webhook')"
                                        x-cloak
                                        type="button"
                                        class="btn-ghost btn-sm"
                                        @click="retry(delivery)"
                                    >
                                        Rejouer
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            @include('console.partials.pagination')
        </div>
    </div>

    {{-- Formulaire endpoint --}}
    <div
        x-show="formOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-end justify-center bg-ink-950/50 sm:items-center sm:p-4"
        role="dialog"
        aria-modal="true"
        @keydown.escape.window="formOpen = false"
    >
        <div class="w-full max-w-lg rounded-t-2xl bg-white shadow-xl sm:rounded-2xl" @click.outside="formOpen = false">
            <div class="border-b border-ink-100 px-5 py-4">
                <h2 class="text-base font-semibold text-ink-900"
                    x-text="editingId ? 'Modifier l\'endpoint' : 'Nouvel endpoint webhook'"></h2>
            </div>

            <form class="space-y-4 px-5 py-4" @submit.prevent="submitForm()">
                <div>
                    <label class="label" for="webhook-url">URL de réception</label>
                    <input id="webhook-url" type="url" class="input font-mono text-xs"
                           x-model="form.url" placeholder="https://exemple.bi/webhooks/payhub" required>
                    <p class="hint">HTTPS obligatoire en production.</p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="webhook-env">Environnement</label>
                        <select id="webhook-env" class="input" x-model="form.environment">
                            <option value="sandbox">Sandbox</option>
                            <option value="production">Production</option>
                        </select>
                    </div>
                    <div>
                        <label class="label" for="webhook-secret">Secret de signature</label>
                        <input id="webhook-secret" class="input font-mono text-xs" x-model="form.secret" placeholder="Laisser vide pour générer">
                        <p class="hint">16 caractères minimum s'il est fourni.</p>
                    </div>
                </div>

                <div>
                    <p class="label">Événements</p>
                    <div class="flex flex-wrap gap-2">
                        <template x-for="event in availableEvents" :key="event">
                            <label class="flex items-center gap-1.5 rounded-lg border border-ink-200 px-2 py-1 text-xs">
                                <input type="checkbox" class="h-3.5 w-3.5 rounded border-ink-300 text-brand-600"
                                       :value="event" x-model="form.events">
                                <span x-text="event"></span>
                            </label>
                        </template>
                    </div>
                </div>

                <label class="flex items-center gap-2 text-sm text-ink-700">
                    <input type="checkbox" class="h-4 w-4 rounded border-ink-300 text-brand-600" x-model="form.is_active">
                    Endpoint actif
                </label>

                <x-console.alert tone="danger" x-show="formError" x-cloak>
                    <span x-text="formError"></span>
                </x-console.alert>
            </form>

            <div class="flex justify-end gap-2 border-t border-ink-100 bg-ink-50/60 px-5 py-3">
                <button type="button" class="btn-secondary btn-sm" @click="formOpen = false">Annuler</button>
                <button type="button" class="btn-primary btn-sm" :disabled="saving" @click="submitForm()">
                    <span x-text="saving ? 'Enregistrement…' : 'Enregistrer'"></span>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    window.webhooksPage = function () {
        const { webhooks } = window.PayHub.resources;
        const { badgeClass, statusLabel } = window.PayHub.format;

        return {
            endpoints: [],
            deliveries: { rows: [], meta: null, loading: false },
            loading: false,
            error: '',
            badgeClass,
            statusLabel,
            deliveryStatus: '',
            revealedSecret: null,
            formOpen: false,
            saving: false,
            formError: '',
            editingId: null,
            availableEvents: [
                'payment.created',
                'payment.pending',
                'payment.success',
                'payment.failed',
                'payment.cancelled',
                'payment.refunded',
                'refund.created',
                'refund.processed',
                'payout.processed',
                'subscription.renewed',
            ],
            form: { url: '', environment: 'sandbox', secret: '', events: [], is_active: true },

            get meta() {
                return this.deliveries.meta;
            },

            async load() {
                this.loading = true;
                this.error = '';

                try {
                    const [endpoints] = await Promise.all([
                        this.track(webhooks.endpoints(this.ctx)),
                        this.loadDeliveries(),
                    ]);

                    this.endpoints = Array.isArray(endpoints) ? endpoints : [];
                } catch (error) {
                    this.error = error?.message ?? 'Chargement impossible.';
                } finally {
                    this.loading = false;
                }
            },

            async loadDeliveries() {
                this.deliveries.loading = true;

                try {
                    const result = await this.track(webhooks.deliveries(this.ctx, {
                        status: this.deliveryStatus,
                        page: this.page ?? 1,
                        per_page: 15,
                    }));

                    this.deliveries = { rows: result.rows, meta: result.meta, loading: false };
                } catch (error) {
                    this.deliveries.loading = false;
                    this.notifyError(error);
                }
            },

            reloadDeliveries() {
                this.page = 1;
                this.loadDeliveries();
            },

            goToPage(page) {
                this.page = page;
                this.loadDeliveries();
            },

            openCreate() {
                this.editingId = null;
                this.formError = '';
                this.form = { url: '', environment: 'sandbox', secret: '', events: [], is_active: true };
                this.formOpen = true;
            },

            openEdit(endpoint) {
                this.editingId = endpoint.id;
                this.formError = '';
                this.form = {
                    url: endpoint.url,
                    environment: endpoint.environment,
                    secret: '',
                    events: [...(endpoint.events ?? [])],
                    is_active: Boolean(endpoint.is_active),
                };
                this.formOpen = true;
            },

            async submitForm() {
                this.saving = true;
                this.formError = '';

                const body = {
                    url: this.form.url,
                    environment: this.form.environment,
                    events: this.form.events,
                    is_active: this.form.is_active,
                };

                if (this.form.secret) {
                    body.secret = this.form.secret;
                }

                try {
                    const response = this.editingId
                        ? await this.track(webhooks.updateEndpoint(this.ctx, this.editingId, body))
                        : await this.track(webhooks.createEndpoint(this.ctx, body));

                    if (!this.editingId && response?.data?.secret) {
                        this.revealedSecret = response.data.secret;
                    }

                    this.notify(response?.message ?? 'Endpoint enregistré.');
                    this.formOpen = false;
                    await this.load();
                } catch (error) {
                    this.formError = error?.firstError?.() ?? error?.message ?? 'Enregistrement impossible.';
                } finally {
                    this.saving = false;
                }
            },

            async toggle(endpoint) {
                try {
                    const response = endpoint.is_active
                        ? await this.track(webhooks.deactivate(this.ctx, endpoint.id))
                        : await this.track(webhooks.activate(this.ctx, endpoint.id));

                    this.notify(response?.message ?? 'Endpoint mis à jour.');
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                }
            },

            async destroy(endpoint) {
                const confirmed = await this.confirm({
                    title: 'Supprimer cet endpoint ?',
                    message: `Les événements ne seront plus envoyés à ${endpoint.url}.`,
                    confirmLabel: 'Supprimer',
                });

                if (!confirmed) {
                    return;
                }

                try {
                    const response = await this.track(webhooks.deleteEndpoint(this.ctx, endpoint.id));
                    this.notify(response?.message ?? 'Endpoint supprimé.');
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                }
            },

            async retry(delivery) {
                try {
                    const response = await this.track(webhooks.retryDelivery(this.ctx, delivery.id));
                    this.notify(response?.message ?? 'Livraison relancée.');
                    await this.loadDeliveries();
                } catch (error) {
                    this.notifyError(error);
                }
            },

            async copy(value) {
                try {
                    await navigator.clipboard.writeText(value ?? '');
                    this.notify('Copié dans le presse-papiers.');
                } catch {
                    this.notify('Copie impossible : sélectionnez le texte manuellement.', 'amber');
                }
            },
        };
    };
</script>
@endpush
