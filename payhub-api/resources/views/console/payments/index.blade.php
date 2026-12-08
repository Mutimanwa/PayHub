@extends('console.layouts.app')

@section('content')
<div x-data="paymentsPage()" x-init="booted ? load() : $watch('booted', (ready) => ready && load())">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-ink-400">Encaissement</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Paiements</h1>
            <p class="mt-1 max-w-2xl text-sm text-ink-600">
                L'API renvoie des entiers en unités mineures ; la console affiche les montants formatés.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="btn-secondary btn-sm" @click="load()" :disabled="loading">
                <x-console.icon name="refresh" class="h-4 w-4" />
                Actualiser
            </button>
            <button x-show="can('create_payment')" x-cloak type="button" class="btn-primary btn-sm" @click="openCreate()">
                <x-console.icon name="plus" class="h-4 w-4" />
                Nouveau paiement
            </button>
        </div>
    </div>

    {{-- Indicateurs --}}
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <template x-for="stat in statCards" :key="stat.key">
            <div class="card px-4 py-3">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-ink-400" x-text="stat.label"></p>
                <p class="mt-1 font-mono text-lg font-semibold tabular-nums text-ink-900" x-text="stat.value"></p>
            </div>
        </template>
    </div>

    <x-console.alert tone="danger" x-show="error" x-cloak class="mb-4">
        <span x-text="error"></span>
    </x-console.alert>

    {{-- Filtres --}}
    <div class="card mb-4">
        <div class="grid gap-3 p-4 md:grid-cols-2 xl:grid-cols-5">
            <div>
                <label class="label" for="filter-search">Référence / client</label>
                <input id="filter-search" class="input" placeholder="PAY-… ou e-mail" x-model="filters.reference" @change="reload()">
            </div>
            <div>
                <label class="label" for="filter-status">Statut</label>
                <select id="filter-status" class="input" x-model="filters.status" @change="reload()">
                    <option value="">Tous</option>
                    <template x-for="status in statuses" :key="status">
                        <option :value="status" x-text="statusLabel(status)"></option>
                    </template>
                </select>
            </div>
            <div>
                <label class="label" for="filter-from">Du</label>
                <input id="filter-from" type="date" class="input" x-model="filters.date_from" @change="reload()">
            </div>
            <div>
                <label class="label" for="filter-to">Au</label>
                <input id="filter-to" type="date" class="input" x-model="filters.date_to" @change="reload()">
            </div>
            <div class="flex items-end">
                <button type="button" class="btn-secondary w-full" @click="resetFilters()">
                    Réinitialiser
                </button>
            </div>
        </div>
    </div>

    {{-- Tableau --}}
    <div class="card overflow-hidden">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Référence</th>
                        <th scope="col">Client</th>
                        <th scope="col">Fournisseur</th>
                        <th scope="col" class="text-right">Montant</th>
                        <th scope="col" class="text-right">Frais / net</th>
                        <th scope="col">Statut</th>
                        <th scope="col">Créé le</th>
                        <th scope="col" class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-if="loading">
                        <tr>
                            <td colspan="8" class="py-10 text-center text-sm text-ink-400">Chargement des paiements…</td>
                        </tr>
                    </template>

                    <template x-if="!loading && rows.length === 0">
                        <tr>
                            <td colspan="8">
                                @include('console.partials.empty', [
                                    'icon' => 'card',
                                    'title' => 'Aucun paiement trouvé',
                                    'message' => 'Ajustez les filtres ou créez un paiement pour démarrer.',
                                ])
                            </td>
                        </tr>
                    </template>

                    <template x-for="payment in rows" :key="payment.id">
                        <tr>
                            <td>
                                <a :href="`/console/paiements/${payment.id}`"
                                   class="font-mono text-xs font-medium text-brand-700 hover:underline"
                                   x-text="payment.reference"></a>
                                <p class="mt-0.5 text-[11px] uppercase tracking-wide text-ink-400"
                                   x-text="payment.environment_label ?? payment.environment"></p>
                            </td>
                            <td class="max-w-[200px]">
                                <p class="truncate text-sm" x-text="payment.customer?.name || '—'"></p>
                                <p class="truncate text-xs text-ink-500" x-text="payment.customer?.email || ''"></p>
                            </td>
                            <td class="text-xs text-ink-600" x-text="payment.provider?.name || '—'"></td>
                            <td class="text-right">
                                <p class="font-mono text-sm font-medium tabular-nums"
                                   x-text="payment.amount_formatted ?? money(payment.amount, payment.currency)"></p>
                                <p class="text-[11px] text-ink-400" x-text="payment.currency"></p>
                            </td>
                            <td class="text-right text-xs text-ink-500">
                                <span x-text="payment.fee_formatted ?? money(payment.fee, payment.currency)"></span>
                                <span class="mx-0.5 text-ink-300">/</span>
                                <span class="font-medium text-ink-700" x-text="payment.net_amount_formatted ?? money(payment.net_amount, payment.currency)"></span>
                            </td>
                            <td>
                                <span class="badge" :class="badgeClass(payment.status)"
                                      x-text="payment.status_label ?? statusLabel(payment.status)"></span>
                            </td>
                            <td class="whitespace-nowrap text-xs text-ink-500" x-text="dateTime(payment.created_at)"></td>
                            <td class="text-right">
                                <div class="flex justify-end gap-1">
                                    <a :href="`/console/paiements/${payment.id}`" class="btn-ghost btn-sm">Détail</a>
                                    <button
                                        x-show="payment.can_be_cancelled && can('cancel_payment')"
                                        type="button"
                                        class="btn-ghost btn-sm text-rose-600 hover:bg-rose-50"
                                        @click="cancel(payment)"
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

    {{-- Création --}}
    @include('console.payments.partials.create-modal')
</div>
@endsection

@push('scripts')
<script>
    window.paymentsPage = function () {
        const { payments } = window.PayHub.resources;
        const { badgeClass, statusLabel } = window.PayHub.format;

        return {
            rows: [],
            meta: null,
            stats: null,
            loading: false,
            error: '',
            badgeClass,
            statusLabel,
            statuses: ['created', 'validating', 'pending', 'processing', 'success', 'failed', 'cancelled', 'expired', 'refunded', 'partially_refunded'],
            page: 1,
            filters: { reference: '', status: '', date_from: '', date_to: '' },
            createOpen: false,
            creating: false,
            createError: '',
            form: {
                amount: '',
                currency: '',
                environment: 'sandbox',
                customer_name: '',
                customer_email: '',
                customer_phone: '',
                external_reference: '',
                description: '',
            },

            get statCards() {
                const s = this.stats ?? {};

                return [
                    { key: 'total', label: 'Paiements', value: String(s.total_payments ?? 0) },
                    { key: 'ok', label: 'Réussis', value: String(s.successful_payments ?? 0) },
                    { key: 'rate', label: 'Taux de réussite', value: `${s.success_rate ?? 0} %` },
                    { key: 'net', label: 'Net encaissé', value: this.money(s.net_amount ?? 0) },
                ];
            },

            async load() {
                this.loading = true;
                this.error = '';

                try {
                    const [list, stats] = await Promise.all([
                        this.track(payments.list(this.ctx, { ...this.filters, page: this.page, per_page: 25 })),
                        this.track(payments.stats().catch(() => null)),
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

            resetFilters() {
                this.filters = { reference: '', status: '', date_from: '', date_to: '' };
                this.reload();
            },

            openCreate() {
                this.createError = '';
                this.form.currency = this.currency;
                this.createOpen = true;
            },

            async submitCreate() {
                this.creating = true;
                this.createError = '';

                const amount = this.parseMinor(this.form.amount, this.form.currency || this.currency);

                if (amount === null || amount <= 0) {
                    this.createError = 'Montant invalide pour la devise sélectionnée.';
                    this.creating = false;

                    return;
                }

                try {
                    const payload = await this.track(payments.create(this.ctx, {
                        ...this.form,
                        amount,
                        currency: this.form.currency || this.currency,
                    }));

                    const created = payload?.data ?? {};
                    this.notify(payload?.message ?? `Paiement ${created.reference ?? ''} créé.`);
                    this.createOpen = false;
                    this.form.amount = '';
                    this.form.customer_name = '';
                    this.form.customer_email = '';
                    this.form.external_reference = '';
                    await this.load();
                } catch (error) {
                    this.createError = error?.firstError?.() ?? error?.message ?? 'Création impossible.';
                } finally {
                    this.creating = false;
                }
            },

            async cancel(payment) {
                const confirmed = await this.confirm({
                    title: 'Annuler ce paiement ?',
                    message: `Le paiement ${payment.reference} passera au statut « annulé ». Cette action est irréversible.`,
                    confirmLabel: 'Annuler le paiement',
                });

                if (!confirmed) {
                    return;
                }

                try {
                    const payload = await this.track(payments.cancel(payment.id, 'Annulé depuis la console marchand'));
                    this.notify(payload?.message ?? 'Paiement annulé.');
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                }
            },
        };
    };
</script>
@endpush
