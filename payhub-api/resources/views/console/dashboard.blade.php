@extends('console.layouts.app')

@section('content')
<div x-data="dashboardPage()" x-init="booted ? load() : $watch('booted', (ready) => ready && load())">
    {{-- En-tête --}}
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-ink-400">Pilotage</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Tableau de bord</h1>
            <p class="mt-1 text-sm text-ink-600">
                Activité de <span class="font-medium text-ink-800" x-text="companyName"></span>
                <template x-if="summary?.generated_at">
                    <span> · actualisé <span x-text="dateTime(summary.generated_at)"></span></span>
                </template>
            </p>
        </div>

        <div class="flex items-center gap-2">
            <button type="button" class="btn-secondary btn-sm" @click="load()" :disabled="loading">
                <x-console.icon name="refresh" class="h-4 w-4" />
                Actualiser
            </button>
            <a x-show="can('create_payment')" x-cloak href="{{ route('console.payments') }}" class="btn-primary btn-sm">
                <x-console.icon name="plus" class="h-4 w-4" />
                Nouveau paiement
            </a>
        </div>
    </div>

    <x-console.alert tone="danger" x-show="error" x-cloak class="mb-4">
        <span x-text="error"></span>
    </x-console.alert>

    {{-- Indicateurs --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <template x-for="card in cards" :key="card.key">
            <div class="card card-body">
                <div class="flex items-start justify-between">
                    <p class="text-xs font-semibold uppercase tracking-wide text-ink-400" x-text="card.label"></p>
                    <span class="grid h-8 w-8 place-items-center rounded-lg" :class="card.iconClass">
                        <x-console.icon name="chart" class="h-4 w-4" />
                    </span>
                </div>
                <p class="stat-value mt-3" x-text="card.loading ? '—' : card.value"></p>
                <p class="mt-1 text-xs text-ink-500" x-text="card.hint"></p>
            </div>
        </template>
    </div>

    {{-- Portefeuille & fraude --}}
    <div class="mt-4 grid gap-4 lg:grid-cols-3">
        <div class="card lg:col-span-2">
            <div class="card-header">
                <h2 class="card-title">Activité récente</h2>
                <a href="{{ route('console.payments') }}" class="text-xs font-medium text-brand-700 hover:underline">
                    Voir tous les paiements
                </a>
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">Référence</th>
                            <th scope="col">Client</th>
                            <th scope="col" class="text-right">Montant</th>
                            <th scope="col">Statut</th>
                            <th scope="col">Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-if="recent.loading">
                            <tr>
                                <td colspan="5" class="py-8 text-center text-sm text-ink-400">Chargement…</td>
                            </tr>
                        </template>

                        <template x-if="!recent.loading && recent.rows.length === 0">
                            <tr>
                                <td colspan="5" class="py-10 text-center">
                                    <p class="text-sm font-medium text-ink-700">Aucun paiement pour le moment</p>
                                    <p class="mt-1 text-xs text-ink-500">
                                        Créez un paiement de test ou appelez <span class="kbd">POST /api/v1/payments</span>.
                                    </p>
                                </td>
                            </tr>
                        </template>

                        <template x-for="payment in recent.rows" :key="payment.id">
                            <tr>
                                <td>
                                    <a :href="`{{ url('/console/paiements') }}/${payment.id}`"
                                       class="font-mono text-xs font-medium text-brand-700 hover:underline"
                                       x-text="payment.reference"></a>
                                    <p class="text-[11px] uppercase tracking-wide text-ink-400" x-text="payment.environment_label ?? payment.environment"></p>
                                </td>
                                <td class="max-w-[180px] truncate" x-text="payment.customer?.name || payment.customer?.email || '—'"></td>
                                <td class="text-right font-mono text-sm tabular-nums" x-text="payment.amount_formatted ?? money(payment.amount, payment.currency)"></td>
                                <td>
                                    <span class="badge" :class="badgeClass(payment.status)" x-text="payment.status_label ?? statusLabel(payment.status)"></span>
                                </td>
                                <td class="whitespace-nowrap text-xs text-ink-500" x-text="dateTime(payment.created_at)"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="space-y-4">
            <div class="card card-body">
                <div class="flex items-center justify-between">
                    <h2 class="card-title">Portefeuille</h2>
                    <a href="{{ route('console.wallet') }}" class="text-xs font-medium text-brand-700 hover:underline">Détail</a>
                </div>
                <p class="mt-3 stat-value" x-text="money(summary?.wallet?.balance ?? 0)"></p>
                <p class="mt-1 text-xs text-ink-500">
                    Disponible : <span class="font-medium text-ink-700" x-text="money(summary?.wallet?.available ?? 0)"></span>
                </p>
                <div class="mt-4 flex flex-wrap gap-2" x-show="can('create_payment')" x-cloak>
                    <button type="button" class="btn-secondary btn-sm" @click="createWallet()" :disabled="busy">
                        <x-console.icon name="plus" class="h-4 w-4" />
                        Créer un portefeuille <span x-text="currency"></span>
                    </button>
                </div>
            </div>

            <div class="card card-body">
                <div class="flex items-center justify-between">
                    <h2 class="card-title">Surveillance fraude</h2>
                    <a href="{{ route('console.audit') }}" class="text-xs font-medium text-brand-700 hover:underline">Audit</a>
                </div>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex items-center justify-between">
                        <dt class="text-ink-500">Alertes</dt>
                        <dd class="font-mono font-medium" x-text="summary?.fraud?.alerts ?? 0"></dd>
                    </div>
                    <div class="flex items-center justify-between">
                        <dt class="text-ink-500">En attente</dt>
                        <dd class="font-mono font-medium text-amber-600" x-text="summary?.fraud?.pending ?? 0"></dd>
                    </div>
                    <div class="flex items-center justify-between">
                        <dt class="text-ink-500">Confirmées</dt>
                        <dd class="font-mono font-medium text-rose-600" x-text="summary?.fraud?.confirmed ?? 0"></dd>
                    </div>
                </dl>
            </div>

            <div class="card card-body bg-ink-900 text-white">
                <h2 class="text-sm font-semibold">Intégration</h2>
                <p class="mt-1 text-xs text-ink-300">
                    Clés API, webhooks signés et exemples cURL pour brancher votre boutique.
                </p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <a href="{{ route('console.api-keys') }}" class="btn-sm rounded-lg bg-white/10 text-white hover:bg-white/20">Clés API</a>
                    <a href="{{ $documentationUrl }}" target="_blank" rel="noopener" class="btn-sm rounded-lg bg-brand-500 text-ink-950 hover:bg-brand-400">OpenAPI</a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    window.dashboardPage = function () {
        // Ressources API et formatage fournis par `resources/js/app.js`.
        const { payments, wallet, reports } = window.PayHub.resources;
        const { badgeClass } = window.PayHub.format;

        return {
            summary: null,
            recent: { rows: [], meta: null, loading: true },
            loading: false,
            busy: false,
            error: '',
            badgeClass,

            get cards() {
                const today = this.summary?.today ?? {};
                const week = this.summary?.week ?? {};
                const month = this.summary?.month ?? {};

                return [
                    {
                        key: 'today',
                        label: "Aujourd'hui",
                        value: this.money(today.amount ?? 0),
                        hint: `${today.payments ?? 0} paiement(s) · taux ${today.success_rate ?? 0} %`,
                        iconClass: 'bg-brand-100 text-brand-700',
                        loading: this.loading,
                    },
                    {
                        key: 'week',
                        label: '7 derniers jours',
                        value: this.money(week.amount ?? 0),
                        hint: `${week.payments ?? 0} paiement(s) · taux ${week.success_rate ?? 0} %`,
                        iconClass: 'bg-sky-100 text-sky-700',
                        loading: this.loading,
                    },
                    {
                        key: 'month',
                        label: '30 derniers jours',
                        value: this.money(month.amount ?? 0),
                        hint: `${month.payments ?? 0} paiement(s) · taux ${month.success_rate ?? 0} %`,
                        iconClass: 'bg-violet-100 text-violet-700',
                        loading: this.loading,
                    },
                    {
                        key: 'pending',
                        label: 'En attente',
                        value: String(today.pending ?? 0),
                        hint: 'Paiements non finalisés aujourd\'hui',
                        iconClass: 'bg-amber-100 text-amber-700',
                        loading: this.loading,
                    },
                ];
            },

            async load() {
                this.loading = true;
                this.error = '';

                try {
                    const [summary, recent] = await Promise.all([
                        this.track(reports.dashboard(this.ctx)),
                        this.track(payments.list(this.ctx, { per_page: 8 })),
                    ]);

                    this.summary = summary;
                    this.recent = { ...recent, loading: false };
                } catch (error) {
                    this.recent.loading = false;
                    this.error = error?.message ?? 'Chargement impossible.';
                } finally {
                    this.loading = false;
                }
            },

            async createWallet() {
                this.busy = true;

                try {
                    await this.track(wallet.create(this.ctx, { currency: this.currency }));
                    this.notify(`Portefeuille ${this.currency} disponible.`);
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                } finally {
                    this.busy = false;
                }
            },
        };
    };
</script>
@endpush
