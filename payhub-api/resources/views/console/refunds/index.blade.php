@extends('console.layouts.app')

@section('content')
<div x-data="refundsPage()" x-init="booted ? load() : $watch('booted', (ready) => ready && load())">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-ink-400">Encaissement</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Remboursements</h1>
            <p class="mt-1 max-w-2xl text-sm text-ink-600">
                Suivi des remboursements de l'entreprise, quelle que soit leur origine (console, API, PSP).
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

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <div class="card px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-ink-400">Total remboursé</p>
            <p class="mt-1 font-mono text-lg font-semibold tabular-nums text-ink-900"
               x-text="money(stats?.total_refunded ?? stats?.total_amount ?? 0)"></p>
        </div>
        <div class="card px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-ink-400">Nombre</p>
            <p class="mt-1 font-mono text-lg font-semibold tabular-nums text-ink-900"
               x-text="stats?.total_refunds ?? stats?.count ?? 0"></p>
        </div>
        <div class="card px-4 py-3">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-ink-400">Taux de remboursement</p>
            <p class="mt-1 font-mono text-lg font-semibold tabular-nums text-ink-900"
               x-text="`${stats?.refund_rate ?? stats?.rate ?? 0} %`"></p>
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="card-header">
            <h2 class="card-title">Historique</h2>
            <select class="input w-auto text-xs" x-model="status" @change="reload()">
                <option value="">Tous les statuts</option>
                <option value="pending">En attente</option>
                <option value="processing">En cours</option>
                <option value="success">Réussi</option>
                <option value="failed">Échoué</option>
                <option value="cancelled">Annulé</option>
            </select>
        </div>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Référence</th>
                        <th scope="col">Paiement</th>
                        <th scope="col" class="text-right">Montant</th>
                        <th scope="col">Motif</th>
                        <th scope="col">Statut</th>
                        <th scope="col">Créé le</th>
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
                                    'icon' => 'undo',
                                    'title' => 'Aucun remboursement',
                                    'message' => 'Les remboursements se créent depuis la fiche d\'un paiement.',
                                ])
                            </td>
                        </tr>
                    </template>

                    <template x-for="refund in rows" :key="refund.id">
                        <tr>
                            <td class="font-mono text-xs text-ink-700" x-text="refund.reference"></td>
                            <td>
                                <a :href="`/console/paiements/${refund.payment?.id}`"
                                   class="font-mono text-xs text-brand-700 hover:underline"
                                   x-text="refund.payment?.reference ?? '—'"></a>
                            </td>
                            <td class="text-right font-mono text-sm tabular-nums"
                                x-text="refund.amount_formatted ?? money(refund.amount, refund.currency)"></td>
                            <td class="max-w-[220px] truncate text-xs text-ink-600" x-text="refund.reason || '—'"></td>
                            <td>
                                <span class="badge" :class="badgeClass(refund.status)"
                                      x-text="refund.status_label ?? statusLabel(refund.status)"></span>
                            </td>
                            <td class="whitespace-nowrap text-xs text-ink-500" x-text="dateTime(refund.created_at)"></td>
                            <td class="text-right">
                                <div class="flex justify-end gap-1">
                                    <button
                                        x-show="!refund.is_final && can('refund_payment')"
                                        type="button"
                                        class="btn-ghost btn-sm"
                                        @click="processRefund(refund)"
                                    >
                                        Traiter
                                    </button>
                                    <button
                                        x-show="refund.can_be_cancelled && can('refund_payment')"
                                        type="button"
                                        class="btn-ghost btn-sm text-rose-600 hover:bg-rose-50"
                                        @click="cancelRefund(refund)"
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
</div>
@endsection

@push('scripts')
<script>
    window.refundsPage = function () {
        const { refunds } = window.PayHub.resources;
        const { badgeClass, statusLabel } = window.PayHub.format;

        return {
            rows: [],
            meta: null,
            stats: null,
            loading: false,
            error: '',
            status: '',
            page: 1,
            badgeClass,
            statusLabel,

            async load() {
                this.loading = true;
                this.error = '';

                try {
                    const [list, stats] = await Promise.all([
                        this.track(refunds.list(this.ctx, { status: this.status, page: this.page, per_page: 25 })),
                        this.track(refunds.stats(this.ctx).catch(() => null)),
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

            async processRefund(refund) {
                const confirmed = await this.confirm({
                    title: 'Traiter ce remboursement ?',
                    message: `Le remboursement ${refund.reference} sera envoyé au fournisseur.`,
                    confirmLabel: 'Traiter',
                    tone: 'brand',
                });

                if (!confirmed) {
                    return;
                }

                try {
                    const payload = await this.track(refunds.process(refund.payment.id, refund.id));
                    this.notify(payload?.message ?? 'Remboursement en cours de traitement.');
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                }
            },

            async cancelRefund(refund) {
                const confirmed = await this.confirm({
                    title: 'Annuler ce remboursement ?',
                    message: `Le remboursement ${refund.reference} sera annulé.`,
                    confirmLabel: 'Annuler le remboursement',
                });

                if (!confirmed) {
                    return;
                }

                try {
                    const payload = await this.track(refunds.cancel(refund.payment.id, refund.id, 'Annulation depuis la console'));
                    this.notify(payload?.message ?? 'Remboursement annulé.');
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                }
            },
        };
    };
</script>
@endpush
