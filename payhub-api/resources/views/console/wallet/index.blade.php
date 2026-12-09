@extends('console.layouts.app')

@section('content')
<div x-data="walletPage()" x-init="booted ? load() : $watch('booted', (ready) => ready && load())">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-ink-400">Finance</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Portefeuille</h1>
            <p class="mt-1 max-w-2xl text-sm text-ink-600">
                Soldes par devise, mouvements et gel. Le grand livre reste la source comptable de vérité.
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

    {{-- Soldes --}}
    <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <template x-if="!loading && wallets.length === 0">
            <div class="card card-body sm:col-span-2 xl:col-span-3">
                @include('console.partials.empty', [
                    'icon' => 'wallet',
                    'title' => 'Aucun portefeuille',
                    'message' => 'Un portefeuille est créé automatiquement au premier encaissement, ou manuellement ci-dessous.',
                ])
                <div class="text-center">
                    <button x-show="can('create_payment')" x-cloak type="button" class="btn-primary btn-sm" @click="createWallet()">
                        <x-console.icon name="plus" class="h-4 w-4" />
                        Créer un portefeuille <span x-text="currency"></span>
                    </button>
                </div>
            </div>
        </template>

        <template x-for="walletRow in wallets" :key="walletRow.currency">
            <div class="card card-body">
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-ink-400" x-text="walletRow.currency"></p>
                        <p class="mt-1 font-mono text-2xl font-semibold tabular-nums text-ink-900"
                           x-text="walletRow.balance_formatted ?? money(walletRow.balance, walletRow.currency)"></p>
                    </div>
                    <span class="badge" :class="badgeClass(walletRow.status === 'Gelé' ? 'frozen' : 'active')"
                          x-text="walletRow.status ?? 'Actif'"></span>
                </div>

                <dl class="mt-4 space-y-1.5 text-xs">
                    <div class="flex justify-between">
                        <dt class="text-ink-500">Disponible</dt>
                        <dd class="font-mono font-medium text-ink-800"
                            x-text="walletRow.available_balance_formatted ?? money(walletRow.available_balance, walletRow.currency)"></dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-ink-500">Gelé</dt>
                        <dd class="font-mono font-medium text-ink-800"
                            x-text="money(walletRow.frozen_amount, walletRow.currency)"></dd>
                    </div>
                </dl>

                <div class="mt-4 flex flex-wrap gap-2">
                    <button type="button" class="btn-secondary btn-sm" @click="openTransactions(walletRow.currency)">
                        Mouvements
                    </button>
                    <button
                        x-show="can('create_payment')"
                        x-cloak
                        type="button"
                        class="btn-ghost btn-sm"
                        @click="toggleFreeze(walletRow)"
                    >
                        <span x-text="frozenCurrencies.includes(walletRow.currency) ? 'Dégeler' : 'Geler'"></span>
                    </button>
                </div>
            </div>
        </template>
    </div>

    {{-- Transactions --}}
    <div class="card" x-show="activeCurrency" x-cloak>
        <div class="card-header">
            <div>
                <h2 class="card-title">Mouvements <span class="font-mono" x-text="activeCurrency"></span></h2>
                <p class="mt-0.5 text-xs text-ink-500">
                    Chaque ligne indique le solde avant/après : la somme doit toujours rester cohérente.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <select class="input w-auto text-xs" x-model="typeFilter" @change="reloadTransactions()">
                    <option value="">Tous types</option>
                    <option value="credit">Crédits</option>
                    <option value="debit">Débits</option>
                    <option value="refund">Remboursements</option>
                    <option value="payout">Payouts</option>
                </select>
            </div>
        </div>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Type</th>
                        <th scope="col" class="text-right">Montant</th>
                        <th scope="col" class="text-right">Solde après</th>
                        <th scope="col">Description</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-if="transactions.loading">
                        <tr><td colspan="5" class="py-8 text-center text-sm text-ink-400">Chargement…</td></tr>
                    </template>

                    <template x-if="!transactions.loading && transactions.rows.length === 0">
                        <tr>
                            <td colspan="5">
                                @include('console.partials.empty', [
                                    'icon' => 'wallet',
                                    'title' => 'Aucun mouvement',
                                    'message' => 'Les crédits apparaissent après le premier paiement réussi.',
                                ])
                            </td>
                        </tr>
                    </template>

                    <template x-for="tx in transactions.rows" :key="tx.id">
                        <tr>
                            <td class="whitespace-nowrap text-xs text-ink-500" x-text="dateTime(tx.created_at)"></td>
                            <td class="text-xs" x-text="tx.type_label ?? tx.type"></td>
                            <td class="text-right font-mono text-sm tabular-nums"
                                :class="tx.is_credit ? 'text-brand-700' : 'text-rose-600'">
                                <span x-text="tx.is_credit ? '+' : '−'"></span>
                                <span x-text="tx.amount_formatted ?? money(tx.absolute_amount, tx.currency)"></span>
                            </td>
                            <td class="text-right font-mono text-xs tabular-nums text-ink-600"
                                x-text="money(tx.balance_after, tx.currency)"></td>
                            <td class="max-w-[280px] truncate text-xs text-ink-600" x-text="tx.description || '—'"></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        @include('console.partials.pagination')
    </div>
</div>
@endsection

@push('scripts')
<script>
    window.walletPage = function () {
        const { wallet } = window.PayHub.resources;
        const { badgeClass } = window.PayHub.format;

        return {
            wallets: [],
            stats: null,
            loading: false,
            error: '',
            badgeClass,
            activeCurrency: null,
            frozenCurrencies: [],
            typeFilter: '',
            transactions: { rows: [], meta: null, loading: false },

            get meta() {
                return this.transactions.meta;
            },

            async load() {
                this.loading = true;
                this.error = '';

                try {
                    const [wallets, stats] = await Promise.all([
                        this.track(wallet.balances(this.ctx)),
                        this.track(wallet.stats(this.ctx).catch(() => null)),
                    ]);

                    this.wallets = Array.isArray(wallets) ? wallets : [];
                    this.stats = stats;
                    this.frozenCurrencies = this.wallets
                        .filter((row) => String(row.status ?? '').toLowerCase().includes('gel'))
                        .map((row) => row.currency);

                    if (!this.activeCurrency && this.wallets.length > 0) {
                        this.activeCurrency = this.wallets[0].currency;
                        await this.loadTransactions();
                    }
                } catch (error) {
                    this.error = error?.message ?? 'Chargement impossible.';
                } finally {
                    this.loading = false;
                }
            },

            async createWallet() {
                try {
                    const payload = await this.track(wallet.create(this.ctx, { currency: this.currency }));
                    this.notify(payload?.message ?? 'Portefeuille créé.');
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                }
            },

            async openTransactions(currency) {
                this.activeCurrency = currency;
                this.typeFilter = '';
                await this.loadTransactions();
            },

            async loadTransactions() {
                if (!this.activeCurrency) {
                    return;
                }

                this.transactions.loading = true;

                try {
                    const result = await this.track(wallet.transactions(this.ctx, this.activeCurrency, {
                        type: this.typeFilter,
                        per_page: 25,
                        page: this.page ?? 1,
                    }));

                    this.transactions = { rows: result.rows, meta: result.meta, loading: false };
                } catch (error) {
                    this.transactions.loading = false;
                    this.notifyError(error);
                }
            },

            reloadTransactions() {
                this.page = 1;
                this.loadTransactions();
            },

            goToPage(page) {
                this.page = page;
                this.loadTransactions();
            },

            async toggleFreeze(row) {
                const isFrozen = this.frozenCurrencies.includes(row.currency);
                const confirmed = await this.confirm({
                    title: isFrozen ? 'Dégeler le portefeuille ?' : 'Geler le portefeuille ?',
                    message: isFrozen
                        ? `Les mouvements sortants en ${row.currency} seront de nouveau autorisés.`
                        : `Les mouvements sortants en ${row.currency} seront bloqués jusqu'au dégel.`,
                    confirmLabel: isFrozen ? 'Dégeler' : 'Geler',
                    tone: isFrozen ? 'brand' : 'rose',
                });

                if (!confirmed) {
                    return;
                }

                try {
                    const payload = isFrozen
                        ? await this.track(wallet.unfreeze(this.ctx, row.currency))
                        : await this.track(wallet.freeze(this.ctx, row.currency));

                    this.notify(payload?.message ?? (isFrozen ? 'Portefeuille dégelé.' : 'Portefeuille gelé.'));
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                }
            },
        };
    };
</script>
@endpush
