@extends('console.layouts.app')

@section('content')
<div x-data="paymentDetailPage({{ (int) $consoleParams['payment'] }})" x-init="booted ? load() : $watch('booted', (ready) => ready && load())">
    <a href="{{ route('console.payments') }}" class="btn-ghost btn-sm mb-3 -ml-2">
        <x-console.icon name="chevron-left" class="h-4 w-4" />
        Paiements
    </a>

    <template x-if="payment">
        <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-ink-400">Paiement</p>
                <div class="mt-1 flex flex-wrap items-center gap-2">
                    <h1 class="font-mono text-xl font-semibold tracking-tight text-ink-900" x-text="payment.reference"></h1>
                    <span class="badge" :class="badgeClass(payment.status)"
                          x-text="payment.status_label ?? statusLabel(payment.status)"></span>
                    <span class="badge bg-ink-100 text-ink-600" x-text="payment.environment_label ?? payment.environment"></span>
                </div>
                <p class="mt-1 text-sm text-ink-600">
                    Créé le <span x-text="dateTime(payment.created_at)"></span>
                    <template x-if="payment.paid_at">
                        <span> · payé le <span x-text="dateTime(payment.paid_at)"></span></span>
                    </template>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    x-show="can('refund_payment') && payment.can_be_refunded"
                    x-cloak
                    type="button"
                    class="btn-secondary btn-sm"
                    @click="openRefund()"
                >
                    <x-console.icon name="undo" class="h-4 w-4" />
                    Rembourser
                </button>
                <button
                    x-show="can('cancel_payment') && payment.can_be_cancelled"
                    x-cloak
                    type="button"
                    class="btn-danger btn-sm"
                    @click="cancel()"
                >
                    Annuler
                </button>
                <button type="button" class="btn-ghost btn-sm" @click="load()" :disabled="loading">
                    <x-console.icon name="refresh" class="h-4 w-4" />
                </button>
            </div>
        </div>
    </template>

    <x-console.alert tone="danger" x-show="error" x-cloak class="mb-4">
        <span x-text="error"></span>
    </x-console.alert>

    <div x-show="!payment && loading" class="card card-body text-sm text-ink-500">Chargement du paiement…</div>

    <div x-show="payment" x-cloak class="grid gap-4 lg:grid-cols-3">
        {{-- Montants --}}
        <div class="card card-body lg:col-span-2">
            <h2 class="card-title">Montants</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                <div class="rounded-xl bg-ink-50 p-4">
                    <p class="text-xs uppercase tracking-wide text-ink-400">Montant</p>
                    <p class="mt-1 font-mono text-xl font-semibold tabular-nums text-ink-900"
                       x-text="payment?.amount_formatted ?? money(payment?.amount ?? 0, payment?.currency)"></p>
                </div>
                <div class="rounded-xl bg-ink-50 p-4">
                    <p class="text-xs uppercase tracking-wide text-ink-400">Frais</p>
                    <p class="mt-1 font-mono text-xl font-semibold tabular-nums text-ink-700"
                       x-text="payment?.fee_formatted ?? money(payment?.fee ?? 0, payment?.currency)"></p>
                </div>
                <div class="rounded-xl bg-brand-50 p-4">
                    <p class="text-xs uppercase tracking-wide text-brand-700">Net marchand</p>
                    <p class="mt-1 font-mono text-xl font-semibold tabular-nums text-brand-800"
                       x-text="payment?.net_amount_formatted ?? money(payment?.net_amount ?? 0, payment?.currency)"></p>
                </div>
            </div>

            <dl class="mt-5 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs uppercase tracking-wide text-ink-400">Client</dt>
                    <dd class="mt-0.5" x-text="payment?.customer?.name || '—'"></dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-ink-400">E-mail</dt>
                    <dd class="mt-0.5 break-all" x-text="payment?.customer?.email || '—'"></dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-ink-400">Téléphone</dt>
                    <dd class="mt-0.5" x-text="payment?.customer?.phone || '—'"></dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-ink-400">Référence externe</dt>
                    <dd class="mt-0.5 font-mono text-xs" x-text="payment?.external_reference || '—'"></dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-ink-400">Fournisseur</dt>
                    <dd class="mt-0.5" x-text="payment?.provider?.name || '—'"></dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-ink-400">Moyen de paiement</dt>
                    <dd class="mt-0.5" x-text="payment?.payment_method?.name || '—'"></dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-ink-400">Identifiant PSP</dt>
                    <dd class="mt-0.5 break-all font-mono text-xs" x-text="payment?.provider_transaction_id || '—'"></dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-ink-400">Expire le</dt>
                    <dd class="mt-0.5" x-text="payment?.expires_at ? dateTime(payment.expires_at) : '—'"></dd>
                </div>
            </dl>

            <template x-if="payment?.payment_url">
                <a :href="payment.payment_url" target="_blank" rel="noopener" class="btn-secondary btn-sm mt-4">
                    <x-console.icon name="external" class="h-4 w-4" />
                    Ouvrir la page de paiement du PSP
                </a>
            </template>
        </div>

        {{-- Remboursements --}}
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Remboursements</h2>
                <span class="badge bg-ink-100 text-ink-600" x-text="refundList.length"></span>
            </div>

            <div class="divide-y divide-ink-100">
                <p x-show="refundList.length === 0" class="px-5 py-6 text-center text-xs text-ink-500">
                    Aucun remboursement sur ce paiement.
                </p>

                <template x-for="refund in refundList" :key="refund.id">
                    <div class="px-5 py-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-mono text-xs text-ink-700" x-text="refund.reference"></span>
                            <span class="badge" :class="badgeClass(refund.status)"
                                  x-text="refund.status_label ?? statusLabel(refund.status)"></span>
                        </div>
                        <p class="mt-1 font-mono text-sm font-medium" x-text="refund.amount_formatted ?? money(refund.amount, refund.currency)"></p>
                        <p class="mt-0.5 text-xs text-ink-500" x-text="refund.reason || '—'"></p>
                        <div class="mt-2 flex gap-1">
                            <button
                                x-show="refund.can_be_cancelled && can('refund_payment')"
                                type="button"
                                class="btn-ghost btn-sm text-rose-600 hover:bg-rose-50"
                                @click="cancelRefund(refund)"
                            >
                                Annuler
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    {{-- Métadonnées --}}
    <template x-if="payment?.metadata">
        <div class="card card-body mt-4">
            <h2 class="card-title">Métadonnées</h2>
            <pre class="scroll-thin mt-3 overflow-x-auto rounded-lg bg-ink-900 p-4 font-mono text-xs text-ink-100"
                 x-text="JSON.stringify(payment.metadata, null, 2)"></pre>
        </div>
    </template>

    {{-- Modale de remboursement --}}
    <div
        x-show="refundOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-end justify-center bg-ink-950/50 sm:items-center sm:p-4"
        role="dialog"
        aria-modal="true"
        @keydown.escape.window="refundOpen = false"
    >
        <div class="w-full max-w-md rounded-t-2xl bg-white shadow-xl sm:rounded-2xl" @click.outside="refundOpen = false">
            <div class="border-b border-ink-100 px-5 py-4">
                <h2 class="text-base font-semibold text-ink-900">Rembourser le paiement</h2>
                <p class="mt-0.5 text-xs text-ink-500">
                    Le montant est saisi en unités majeures ; il est converti en unités mineures avant envoi.
                </p>
            </div>

            <form class="space-y-4 px-5 py-4" @submit.prevent="submitRefund()">
                <div>
                    <label class="label" for="refund-amount">Montant à rembourser</label>
                    <input id="refund-amount" class="input font-mono" x-model="refundForm.amount" required>
                    <p class="hint" x-text="`Maximum : ${money(payment?.amount ?? 0, payment?.currency)}`"></p>
                </div>
                <div>
                    <label class="label" for="refund-reason">Motif</label>
                    <input id="refund-reason" class="input" x-model="refundForm.reason" placeholder="Demande client">
                </div>
                <label class="flex items-center gap-2 text-sm text-ink-700">
                    <input type="checkbox" x-model="refundForm.process" class="h-4 w-4 rounded border-ink-300 text-brand-600 focus:ring-brand-500">
                    Traiter immédiatement auprès du fournisseur
                </label>

                <x-console.alert tone="danger" x-show="refundError" x-cloak>
                    <span x-text="refundError"></span>
                </x-console.alert>
            </form>

            <div class="flex justify-end gap-2 border-t border-ink-100 bg-ink-50/60 px-5 py-3">
                <button type="button" class="btn-secondary btn-sm" @click="refundOpen = false">Annuler</button>
                <button type="button" class="btn-primary btn-sm" :disabled="refunding" @click="submitRefund()">
                    <span x-text="refunding ? 'Envoi…' : 'Rembourser'"></span>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    window.paymentDetailPage = function (paymentId) {
        const { payments, refunds } = window.PayHub.resources;
        const { badgeClass, statusLabel } = window.PayHub.format;

        return {
            paymentId,
            payment: null,
            refundList: [],
            loading: false,
            error: '',
            badgeClass,
            statusLabel,
            refundOpen: false,
            refunding: false,
            refundError: '',
            refundForm: { amount: '', reason: '', process: true },

            async load() {
                this.loading = true;
                this.error = '';

                try {
                    const [payment, refundList] = await Promise.all([
                        this.track(payments.show(this.paymentId)),
                        this.track(refunds.forPayment(this.paymentId).catch(() => [])),
                    ]);

                    this.payment = payment;
                    this.refundList = Array.isArray(refundList) ? refundList : [];
                } catch (error) {
                    this.error = error?.message ?? 'Paiement introuvable.';
                } finally {
                    this.loading = false;
                }
            },

            openRefund() {
                this.refundError = '';
                this.refundForm = {
                    amount: window.PayHub.format.toMinorInput(this.payment?.amount ?? 0, this.payment?.currency ?? this.currency),
                    reason: '',
                    process: true,
                };
                this.refundOpen = true;
            },

            async submitRefund() {
                this.refunding = true;
                this.refundError = '';

                const amount = this.parseMinor(this.refundForm.amount, this.payment?.currency ?? this.currency);

                if (amount === null || amount <= 0) {
                    this.refundError = 'Montant invalide.';
                    this.refunding = false;

                    return;
                }

                try {
                    const payload = await this.track(refunds.create(this.paymentId, {
                        amount,
                        reason: this.refundForm.reason || null,
                        process: this.refundForm.process,
                    }));

                    this.notify(payload?.message ?? 'Remboursement enregistré.');
                    this.refundOpen = false;
                    await this.load();
                } catch (error) {
                    this.refundError = error?.firstError?.() ?? error?.message ?? 'Remboursement impossible.';
                } finally {
                    this.refunding = false;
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
                    const payload = await this.track(refunds.cancel(this.paymentId, refund.id, 'Annulation depuis la console'));
                    this.notify(payload?.message ?? 'Remboursement annulé.');
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                }
            },

            async cancel() {
                const confirmed = await this.confirm({
                    title: 'Annuler ce paiement ?',
                    message: `Le paiement ${this.payment?.reference} passera au statut « annulé ».`,
                    confirmLabel: 'Annuler le paiement',
                });

                if (!confirmed) {
                    return;
                }

                try {
                    const payload = await this.track(payments.cancel(this.paymentId, 'Annulé depuis la console marchand'));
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
