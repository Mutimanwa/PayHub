@extends('console.layouts.app')

@section('content')
<div x-data="subscriptionsPage()" x-init="booted ? load() : $watch('booted', (ready) => ready && load())">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-ink-400">Encaissement</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Abonnements & facturation</h1>
            <p class="mt-1 max-w-2xl text-sm text-ink-600">
                Abonnements récurrents, échéances et factures associées.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="btn-secondary btn-sm" @click="load()" :disabled="loading">
                <x-console.icon name="refresh" class="h-4 w-4" />
                Actualiser
            </button>
            <button x-show="can('create_payment')" x-cloak type="button" class="btn-primary btn-sm" @click="openCreate()">
                <x-console.icon name="plus" class="h-4 w-4" />
                Nouvel abonnement
            </button>
        </div>
    </div>

    <x-console.alert tone="danger" x-show="error" x-cloak class="mb-4">
        <span x-text="error"></span>
    </x-console.alert>

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <div class="card px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-ink-400">Abonnements actifs</p>
            <p class="mt-1 font-mono text-lg font-semibold tabular-nums text-ink-900"
               x-text="stats?.active ?? stats?.active_subscriptions ?? 0"></p>
        </div>
        <div class="card px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-ink-400">Revenu récurrent</p>
            <p class="mt-1 font-mono text-lg font-semibold tabular-nums text-ink-900"
               x-text="money(stats?.mrr ?? stats?.monthly_revenue ?? 0)"></p>
        </div>
        <div class="card px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-ink-400">Factures impayées</p>
            <p class="mt-1 font-mono text-lg font-semibold tabular-nums text-ink-900"
               x-text="stats?.unpaid_invoices ?? 0"></p>
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Client</th>
                        <th scope="col">Plan</th>
                        <th scope="col" class="text-right">Montant</th>
                        <th scope="col">Périodicité</th>
                        <th scope="col">Statut</th>
                        <th scope="col">Prochaine échéance</th>
                        <th scope="col" class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-if="loading">
                        <tr><td colspan="7" class="py-10 text-center text-sm text-ink-400">Chargement…</td></tr>
                    </template>

                    <template x-if="!loading && rows.length === 0">
                        <tr>
                            <td colspan="7">
                                @include('console.partials.empty', [
                                    'icon' => 'repeat',
                                    'title' => 'Aucun abonnement',
                                    'message' => 'Créez un abonnement pour facturer un client de façon récurrente.',
                                ])
                            </td>
                        </tr>
                    </template>

                    <template x-for="subscription in rows" :key="subscription.id">
                        <tr>
                            <td class="font-mono text-xs text-ink-600" x-text="subscription.customer_id"></td>
                            <td class="text-sm" x-text="subscription.plan_name ?? subscription.plan_id"></td>
                            <td class="text-right font-mono text-sm tabular-nums"
                                x-text="subscription.amount_formatted ?? money(subscription.amount, subscription.currency)"></td>
                            <td class="text-xs text-ink-600"
                                x-text="`${subscription.interval_label ?? subscription.interval} × ${subscription.interval_count ?? 1}`"></td>
                            <td>
                                <span class="badge" :class="badgeClass(subscription.status)"
                                      x-text="subscription.status_label ?? statusLabel(subscription.status)"></span>
                            </td>
                            <td class="whitespace-nowrap text-xs text-ink-500"
                                x-text="subscription.next_billing_date ? date(subscription.next_billing_date) : '—'"></td>
                            <td class="text-right">
                                <div class="flex justify-end gap-1">
                                    <button type="button" class="btn-ghost btn-sm" @click="openInvoices(subscription)">
                                        Factures
                                    </button>
                                    <button
                                        x-show="can('cancel_payment') && subscription.is_active"
                                        x-cloak
                                        type="button"
                                        class="btn-ghost btn-sm text-rose-600 hover:bg-rose-50"
                                        @click="cancel(subscription)"
                                    >
                                        Annuler
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        @include('console.partials.pagination')
    </div>

    {{-- Factures --}}
    <div x-show="invoicesOpen" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-ink-950/50 sm:items-center sm:p-4"
         role="dialog" aria-modal="true" @keydown.escape.window="invoicesOpen = false">
        <div class="flex max-h-[92vh] w-full max-w-2xl flex-col rounded-t-2xl bg-white shadow-xl sm:rounded-2xl"
             @click.outside="invoicesOpen = false">
            <div class="border-b border-ink-100 px-5 py-4">
                <h2 class="text-base font-semibold text-ink-900">
                    Factures · <span x-text="invoiceTarget?.plan_name ?? invoiceTarget?.plan_id"></span>
                </h2>
            </div>

            <div class="scroll-thin flex-1 overflow-y-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">Numéro</th>
                            <th scope="col" class="text-right">Montant</th>
                            <th scope="col">Statut</th>
                            <th scope="col">Échéance</th>
                            <th scope="col" class="text-right"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-if="invoices.length === 0">
                            <tr><td colspan="5" class="py-8 text-center text-xs text-ink-500">Aucune facture.</td></tr>
                        </template>

                        <template x-for="invoice in invoices" :key="invoice.id">
                            <tr>
                                <td class="font-mono text-xs" x-text="invoice.invoice_number"></td>
                                <td class="text-right font-mono text-sm tabular-nums"
                                    x-text="invoice.amount_formatted ?? money(invoice.amount, invoice.currency)"></td>
                                <td>
                                    <span class="badge" :class="badgeClass(invoice.status)"
                                          x-text="invoice.status_label ?? statusLabel(invoice.status)"></span>
                                </td>
                                <td class="whitespace-nowrap text-xs text-ink-500" x-text="date(invoice.due_date)"></td>
                                <td class="text-right">
                                    <button
                                        x-show="invoice.can_be_paid && can('create_payment')"
                                        x-cloak
                                        type="button"
                                        class="btn-ghost btn-sm"
                                        @click="payInvoice(invoice)"
                                    >
                                        Payer
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div class="flex justify-end border-t border-ink-100 bg-ink-50/60 px-5 py-3">
                <button type="button" class="btn-secondary btn-sm" @click="invoicesOpen = false">Fermer</button>
            </div>
        </div>
    </div>

    {{-- Création --}}
    <div x-show="createOpen" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-ink-950/50 sm:items-center sm:p-4"
         role="dialog" aria-modal="true" @keydown.escape.window="createOpen = false">
        <div class="w-full max-w-lg rounded-t-2xl bg-white shadow-xl sm:rounded-2xl" @click.outside="createOpen = false">
            <div class="border-b border-ink-100 px-5 py-4">
                <h2 class="text-base font-semibold text-ink-900">Nouvel abonnement</h2>
                <p class="mt-0.5 text-xs text-ink-500">
                    L'identifiant client est fourni par votre système ; l'API le crée au besoin.
                </p>
            </div>

            <form class="space-y-4 px-5 py-4" @submit.prevent="submitCreate()">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="sub-customer">Identifiant client</label>
                        <input id="sub-customer" class="input font-mono text-xs" x-model="createForm.customer_id" placeholder="CUS-1042" required>
                    </div>
                    <div>
                        <label class="label" for="sub-email">E-mail client</label>
                        <input id="sub-email" type="email" class="input" x-model="createForm.customer_email">
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="sub-plan">Identifiant du plan</label>
                        <input id="sub-plan" class="input font-mono text-xs" x-model="createForm.plan_id" placeholder="PLAN-PRO" required>
                    </div>
                    <div>
                        <label class="label" for="sub-plan-name">Nom du plan</label>
                        <input id="sub-plan-name" class="input" x-model="createForm.plan_name" placeholder="Offre Pro">
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="sub-amount">Montant (unités mineures)</label>
                        <input id="sub-amount" type="number" class="input font-mono" x-model.number="createForm.amount" required>
                    </div>
                    <div>
                        <label class="label" for="sub-interval">Périodicité</label>
                        <select id="sub-interval" class="input" x-model="createForm.interval">
                            <option value="daily">Quotidienne</option>
                            <option value="weekly">Hebdomadaire</option>
                            <option value="monthly">Mensuelle</option>
                            <option value="quarterly">Trimestrielle</option>
                            <option value="yearly">Annuelle</option>
                        </select>
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="sub-trial">Jours d'essai</label>
                        <input id="sub-trial" type="number" min="0" class="input" x-model.number="createForm.trial_days">
                    </div>
                    <div>
                        <label class="label" for="sub-currency">Devise</label>
                        <input id="sub-currency" class="input uppercase" maxlength="3" x-model="createForm.currency">
                    </div>
                </div>

                <x-console.alert tone="danger" x-show="createError" x-cloak>
                    <span x-text="createError"></span>
                </x-console.alert>
            </form>

            <div class="flex justify-end gap-2 border-t border-ink-100 bg-ink-50/60 px-5 py-3">
                <button type="button" class="btn-secondary btn-sm" @click="createOpen = false">Annuler</button>
                <button type="button" class="btn-primary btn-sm" :disabled="saving" @click="submitCreate()">
                    <span x-text="saving ? 'Création…' : 'Créer l\'abonnement'"></span>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    window.subscriptionsPage = function () {
        const { subscriptions } = window.PayHub.resources;
        const { badgeClass, statusLabel } = window.PayHub.format;

        return {
            rows: [],
            stats: null,
            meta: null,
            loading: false,
            saving: false,
            error: '',
            page: 1,
            badgeClass,
            statusLabel,
            invoicesOpen: false,
            invoiceTarget: null,
            invoices: [],
            createOpen: false,
            createError: '',
            createForm: {
                customer_id: '',
                customer_email: '',
                plan_id: '',
                plan_name: '',
                amount: 0,
                currency: '',
                interval: 'monthly',
                interval_count: 1,
                trial_days: 0,
                customer_name: '',
                customer_phone: '',
            },

            async load() {
                this.loading = true;
                this.error = '';

                try {
                    const [list, stats] = await Promise.all([
                        this.track(subscriptions.list(this.ctx, { page: this.page, per_page: 25 })),
                        this.track(subscriptions.stats(this.ctx).catch(() => null)),
                    ]);

                    this.rows = list.rows;
                    this.meta = list.meta;
                    this.stats = stats;
                } catch (error) {
                    this.error = error?.message ?? 'Chargement impossible.';
                } finally {
                    this.loading = false;
                }
            },

            reload() {
                this.page = 1;
                this.load();
            },

            goToPage(page) {
                if (!page || (this.meta && (page < 1 || page > this.meta.last_page))) {
                    return;
                }

                this.page = page;
                this.load();
            },

            openCreate() {
                this.createError = '';
                this.createForm = {
                    customer_id: '',
                    customer_email: '',
                    plan_id: '',
                    plan_name: '',
                    amount: 0,
                    currency: this.currency,
                    interval: 'monthly',
                    interval_count: 1,
                    trial_days: 0,
                    customer_name: '',
                    customer_phone: '',
                };
                this.createOpen = true;
            },

            async submitCreate() {
                this.saving = true;
                this.createError = '';

                try {
                    const response = await this.track(subscriptions.create(this.ctx, {
                        ...this.createForm,
                        currency: (this.createForm.currency || this.currency).toUpperCase(),
                    }));

                    this.notify(response?.message ?? 'Abonnement créé.');
                    this.createOpen = false;
                    await this.load();
                } catch (error) {
                    this.createError = error?.firstError?.() ?? error?.message ?? 'Création impossible.';
                } finally {
                    this.saving = false;
                }
            },

            async openInvoices(subscription) {
                this.invoiceTarget = subscription;
                this.invoices = [];
                this.invoicesOpen = true;

                try {
                    const invoices = await this.track(subscriptions.invoices(this.ctx, subscription.id));
                    this.invoices = Array.isArray(invoices) ? invoices : [];
                } catch (error) {
                    this.notifyError(error);
                }
            },

            async payInvoice(invoice) {
                const confirmed = await this.confirm({
                    title: 'Payer cette facture ?',
                    message: `La facture ${invoice.invoice_number} sera réglée immédiatement.`,
                    confirmLabel: 'Payer',
                    tone: 'brand',
                });

                if (!confirmed) {
                    return;
                }

                try {
                    const response = await this.track(subscriptions.payInvoice(this.ctx, this.invoiceTarget.id, invoice.id));
                    this.notify(response?.message ?? 'Facture payée.');
                    await this.openInvoices(this.invoiceTarget);
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                }
            },

            async cancel(subscription) {
                const confirmed = await this.confirm({
                    title: 'Annuler cet abonnement ?',
                    message: 'La facturation récurrente s\'arrête ; les factures déjà émises restent dues.',
                    confirmLabel: 'Annuler l\'abonnement',
                });

                if (!confirmed) {
                    return;
                }

                try {
                    const response = await this.track(subscriptions.cancel(this.ctx, subscription.id));
                    this.notify(response?.message ?? 'Abonnement annulé.');
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                }
            },
        };
    };
</script>
@endpush
