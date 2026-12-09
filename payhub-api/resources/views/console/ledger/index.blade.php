@extends('console.layouts.app')

@section('content')
<div x-data="ledgerPage()" x-init="booted ? load() : $watch('booted', (ready) => ready && load())">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-ink-400">Finance</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Grand livre</h1>
            <p class="mt-1 max-w-2xl text-sm text-ink-600">
                Écritures en partie double : chaque transaction est équilibrée (débit = crédit).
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

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-ink-400">Total débits</p>
            <p class="mt-1 font-mono text-lg font-semibold tabular-nums text-ink-900" x-text="money(totals.debit)"></p>
        </div>
        <div class="card px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-ink-400">Total crédits</p>
            <p class="mt-1 font-mono text-lg font-semibold tabular-nums text-ink-900" x-text="money(totals.credit)"></p>
        </div>
        <div class="card px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-ink-400">Équilibre</p>
            <p class="mt-1 text-lg font-semibold"
               :class="totals.debit === totals.credit ? 'text-brand-700' : 'text-rose-600'"
               x-text="totals.debit === totals.credit ? 'Équilibré' : 'Déséquilibre détecté'"></p>
        </div>
        <div class="card px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-ink-400">Écritures (page)</p>
            <p class="mt-1 font-mono text-lg font-semibold tabular-nums text-ink-900" x-text="rows.length"></p>
        </div>
    </div>

    <div class="card mb-4">
        <div class="grid gap-3 p-4 md:grid-cols-2 xl:grid-cols-4">
            <div>
                <label class="label" for="ledger-type">Type</label>
                <input id="ledger-type" class="input" placeholder="payment, refund, adjustment…" x-model="filters.type" @change="reload()">
            </div>
            <div>
                <label class="label" for="ledger-currency">Devise</label>
                <input id="ledger-currency" class="input uppercase" maxlength="3" x-model="filters.currency" @change="reload()">
            </div>
            <div>
                <label class="label" for="ledger-from">Du</label>
                <input id="ledger-from" type="date" class="input" x-model="filters.date_from" @change="reload()">
            </div>
            <div>
                <label class="label" for="ledger-to">Au</label>
                <input id="ledger-to" type="date" class="input" x-model="filters.date_to" @change="reload()">
            </div>
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Compte</th>
                        <th scope="col">Type</th>
                        <th scope="col" class="text-right">Débit</th>
                        <th scope="col" class="text-right">Crédit</th>
                        <th scope="col">Transaction</th>
                        <th scope="col">Statut</th>
                        <th scope="col" class="text-right"></th>
                    </tr>
                </thead>
                <tbody>
                    <template x-if="loading">
                        <tr><td colspan="8" class="py-10 text-center text-sm text-ink-400">Chargement…</td></tr>
                    </template>

                    <template x-if="!loading && rows.length === 0">
                        <tr>
                            <td colspan="8">
                                @include('console.partials.empty', [
                                    'icon' => 'book',
                                    'title' => 'Aucune écriture',
                                    'message' => 'Les écritures sont générées automatiquement lors des paiements et remboursements.',
                                ])
                            </td>
                        </tr>
                    </template>

                    <template x-for="entry in rows" :key="entry.id">
                        <tr>
                            <td class="whitespace-nowrap text-xs text-ink-500" x-text="dateTime(entry.created_at)"></td>
                            <td>
                                <p class="font-mono text-xs text-ink-800" x-text="entry.account?.code ?? entry.account ?? '—'"></p>
                                <p class="text-[11px] text-ink-500" x-text="entry.account?.name ?? ''"></p>
                            </td>
                            <td class="text-xs" x-text="entry.type"></td>
                            <td class="text-right font-mono text-sm tabular-nums"
                                :class="entry.debit_minor > 0 ? 'text-ink-900' : 'text-ink-300'"
                                x-text="entry.debit_minor > 0 ? (entry.amount_formatted ?? money(entry.debit_minor, entry.currency)) : '—'"></td>
                            <td class="text-right font-mono text-sm tabular-nums"
                                :class="entry.credit_minor > 0 ? 'text-brand-700' : 'text-ink-300'"
                                x-text="entry.credit_minor > 0 ? (entry.amount_formatted ?? money(entry.credit_minor, entry.currency)) : '—'"></td>
                            <td class="font-mono text-[11px] text-ink-500" x-text="entry.transaction_uuid?.slice(0, 8) ?? '—'"></td>
                            <td>
                                <span class="badge" :class="badgeClass(entry.status)"
                                      x-text="statusLabel(entry.status)"></span>
                            </td>
                            <td class="text-right">
                                <button
                                    x-show="entry.is_posted && can('update_company')"
                                    x-cloak
                                    type="button"
                                    class="btn-ghost btn-sm text-rose-600 hover:bg-rose-50"
                                    @click="voidEntry(entry)"
                                >
                                    Annuler
                                </button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        @include('console.partials.pagination')
    </div>

    <div class="card card-body mt-4">
        <h2 class="card-title">Solde comptable</h2>
        <div class="mt-3 flex flex-wrap items-end gap-3">
            <div>
                <label class="label" for="balance-currency">Devise</label>
                <input id="balance-currency" class="input w-28 uppercase" maxlength="3" x-model="balanceCurrency">
            </div>
            <button type="button" class="btn-secondary btn-sm" @click="loadBalance()" :disabled="balanceLoading">
                Calculer
            </button>
        </div>
        <pre x-show="balance" x-cloak class="scroll-thin mt-4 overflow-x-auto rounded-lg bg-ink-900 p-4 font-mono text-xs text-ink-100"
             x-text="JSON.stringify(balance, null, 2)"></pre>
    </div>
</div>
@endsection

@push('scripts')
<script>
    window.ledgerPage = function () {
        const { ledger } = window.PayHub.resources;
        const { badgeClass, statusLabel } = window.PayHub.format;

        return {
            rows: [],
            meta: null,
            loading: false,
            error: '',
            page: 1,
            badgeClass,
            statusLabel,
            filters: { type: '', currency: '', date_from: '', date_to: '' },
            balance: null,
            balanceLoading: false,
            balanceCurrency: '',

            get totals() {
                const sum = (key) => this.rows.reduce((acc, entry) => acc + Number(entry[key] ?? 0), 0);

                return { debit: sum('debit_minor'), credit: sum('credit_minor') };
            },

            async load() {
                this.loading = true;
                this.error = '';

                try {
                    const result = await this.track(ledger.list(this.ctx, {
                        ...this.filters,
                        page: this.page,
                        per_page: 25,
                    }));

                    this.rows = result.rows;
                    this.meta = result.meta;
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

            async voidEntry(entry) {
                const confirmed = await this.confirm({
                    title: 'Annuler cette écriture ?',
                    message: 'Une écriture d\'annulation inverse sera générée ; l\'écriture d\'origine reste dans le grand livre.',
                    confirmLabel: 'Générer l\'annulation',
                });

                if (!confirmed) {
                    return;
                }

                try {
                    const payload = await this.track(ledger.void(this.ctx, entry.id, 'Annulation depuis la console'));
                    this.notify(payload?.message ?? 'Écriture annulée.');
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                }
            },

            async loadBalance() {
                this.balanceLoading = true;

                try {
                    this.balance = await this.track(ledger.balance(this.ctx, this.balanceCurrency || null));
                } catch (error) {
                    this.notifyError(error);
                } finally {
                    this.balanceLoading = false;
                }
            },
        };
    };
</script>
@endpush
