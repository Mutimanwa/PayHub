@extends('console.layouts.app')

@section('content')
<div x-data="reportsPage()" x-init="booted ? load() : $watch('booted', (ready) => ready && load())">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-ink-400">Finance</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Rapports</h1>
            <p class="mt-1 max-w-2xl text-sm text-ink-600">
                Synthèse du tableau de bord, résumés journaliers et exports CSV/JSON.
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

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="card card-body">
            <h2 class="card-title">Aujourd'hui</h2>
            <p class="mt-3 font-mono text-2xl font-semibold tabular-nums text-ink-900"
               x-text="money(summary?.today?.amount ?? 0)"></p>
            <p class="mt-1 text-xs text-ink-500">
                <span x-text="summary?.today?.payments ?? 0"></span> paiements ·
                taux <span x-text="`${summary?.today?.success_rate ?? 0} %`"></span> ·
                <span x-text="summary?.today?.pending ?? 0"></span> en attente
            </p>
        </div>

        <div class="card card-body">
            <h2 class="card-title">7 derniers jours</h2>
            <p class="mt-3 font-mono text-2xl font-semibold tabular-nums text-ink-900"
               x-text="money(summary?.week?.amount ?? 0)"></p>
            <p class="mt-1 text-xs text-ink-500">
                <span x-text="summary?.week?.payments ?? 0"></span> paiements ·
                taux <span x-text="`${summary?.week?.success_rate ?? 0} %`"></span>
            </p>
        </div>

        <div class="card card-body">
            <h2 class="card-title">30 derniers jours</h2>
            <p class="mt-3 font-mono text-2xl font-semibold tabular-nums text-ink-900"
               x-text="money(summary?.month?.amount ?? 0)"></p>
            <p class="mt-1 text-xs text-ink-500">
                <span x-text="summary?.month?.payments ?? 0"></span> paiements ·
                taux <span x-text="`${summary?.month?.success_rate ?? 0} %`"></span>
            </p>
        </div>
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-3">
        {{-- Génération --}}
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Générer un rapport</h2>
            </div>

            <form class="space-y-4 p-5" @submit.prevent="generate()">
                <div>
                    <label class="label" for="report-type">Type</label>
                    <select id="report-type" class="input" x-model="form.type">
                        <option value="payments_summary">Synthèse des paiements</option>
                        <option value="payments_detailed">Paiements détaillés</option>
                        <option value="revenue">Revenus</option>
                        <option value="provider_analytics">Analyse par fournisseur</option>
                        <option value="refunds">Remboursements</option>
                        <option value="payouts">Payouts</option>
                        <option value="customer_analytics">Analyse clients</option>
                        <option value="fraud_analytics">Analyse fraude</option>
                    </select>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="label" for="report-start">Du</label>
                        <input id="report-start" type="date" class="input" x-model="form.start">
                    </div>
                    <div>
                        <label class="label" for="report-end">Au</label>
                        <input id="report-end" type="date" class="input" x-model="form.end">
                    </div>
                </div>

                <div>
                    <label class="label" for="report-format">Format</label>
                    <select id="report-format" class="input" x-model="form.format">
                        <option value="json">JSON (aperçu)</option>
                        <option value="csv">CSV (export)</option>
                    </select>
                </div>

                <button type="submit" class="btn-primary w-full" :disabled="generating">
                    <span x-text="generating ? 'Génération…' : 'Générer'"></span>
                </button>
            </form>
        </div>

        {{-- Résultats --}}
        <div class="card lg:col-span-2">
            <div class="card-header">
                <h2 class="card-title">Résultat</h2>
                <button
                    x-show="result"
                    x-cloak
                    type="button"
                    class="btn-secondary btn-sm"
                    @click="downloadResult()"
                >
                    <x-console.icon name="download" class="h-4 w-4" />
                    Télécharger
                </button>
            </div>

            <div class="p-5">
                <template x-if="!result">
                    <div class="py-10 text-center">
                        <span class="mx-auto grid h-12 w-12 place-items-center rounded-full bg-ink-100 text-ink-400">
                            <x-console.icon name="chart" class="h-6 w-6" />
                        </span>
                        <p class="mt-3 text-sm font-medium text-ink-800">Aucun rapport généré</p>
                        <p class="mt-1 text-xs text-ink-500">Choisissez une période puis lancez la génération.</p>
                    </div>
                </template>

                <pre
                    x-show="result"
                    x-cloak
                    class="scroll-thin max-h-[420px] overflow-auto rounded-lg bg-ink-900 p-4 font-mono text-[11px] leading-relaxed text-ink-100"
                    x-text="result"
                ></pre>
            </div>
        </div>
    </div>

    {{-- Résumés journaliers --}}
    <div class="card mt-4 overflow-hidden">
        <div class="card-header">
            <div>
                <h2 class="card-title">Résumés journaliers</h2>
                <p class="mt-0.5 text-xs text-ink-500">Agrégats mis en cache par le service de reporting.</p>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" class="btn-secondary btn-sm" @click="generateDaily()" :disabled="generating">
                    Générer les manquants
                </button>
                <button type="button" class="btn-ghost btn-sm" @click="cleanCache()" :disabled="generating">
                    Vider le cache
                </button>
            </div>
        </div>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col" class="text-right">Paiements</th>
                        <th scope="col" class="text-right">Montant</th>
                        <th scope="col" class="text-right">Frais</th>
                        <th scope="col" class="text-right">Remboursements</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-if="daily.length === 0">
                        <tr><td colspan="5" class="py-8 text-center text-xs text-ink-500">Aucun résumé disponible.</td></tr>
                    </template>

                    <template x-for="day in daily" :key="day.date ?? day.id">
                        <tr>
                            <td class="text-xs text-ink-700" x-text="day.date ?? day.summary_date"></td>
                            <td class="text-right font-mono text-xs" x-text="day.total_payments ?? day.payments ?? 0"></td>
                            <td class="text-right font-mono text-xs" x-text="money(day.total_amount ?? day.amount ?? 0)"></td>
                            <td class="text-right font-mono text-xs" x-text="money(day.total_fees ?? day.fees ?? 0)"></td>
                            <td class="text-right font-mono text-xs" x-text="money(day.total_refunds ?? day.refunds ?? 0)"></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    window.reportsPage = function () {
        const { reports } = window.PayHub.resources;

        return {
            summary: null,
            daily: [],
            loading: false,
            generating: false,
            error: '',
            result: null,
            resultFormat: 'json',
            form: {
                type: 'payments_summary',
                start: '',
                end: '',
                format: 'json',
            },

            async load() {
                this.loading = true;
                this.error = '';

                const today = new Date();
                const monthAgo = new Date();
                monthAgo.setDate(monthAgo.getDate() - 30);
                const iso = (date) => date.toISOString().slice(0, 10);

                if (!this.form.start) {
                    this.form.start = iso(monthAgo);
                }

                if (!this.form.end) {
                    this.form.end = iso(today);
                }

                try {
                    const [summary, daily] = await Promise.all([
                        this.track(reports.dashboard(this.ctx)),
                        this.track(reports.daily(this.ctx, { days: 30 }).catch(() => [])),
                    ]);

                    this.summary = summary;
                    this.daily = Array.isArray(daily) ? daily : (daily?.data ?? []);
                } catch (error) {
                    this.error = error?.message ?? 'Chargement impossible.';
                } finally {
                    this.loading = false;
                }
            },

            async generate() {
                this.generating = true;
                this.result = null;

                try {
                    const response = await this.track(reports.generate(this.ctx, {
                        type: this.form.type,
                        start: this.form.start,
                        end: this.form.end,
                        format: this.form.format,
                    }));

                    const data = response?.data ?? null;
                    this.resultFormat = this.form.format;
                    this.result = typeof data === 'string' ? data : JSON.stringify(data, null, 2);
                    this.notify(response?.message ?? 'Rapport généré.');
                } catch (error) {
                    this.notifyError(error);
                } finally {
                    this.generating = false;
                }
            },

            downloadResult() {
                if (!this.result) {
                    return;
                }

                const isCsv = this.resultFormat === 'csv';
                const blob = new Blob([this.result], { type: isCsv ? 'text/csv' : 'application/json' });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = `payhub-${this.form.type}-${this.form.start}-${this.form.end}.${isCsv ? 'csv' : 'json'}`;
                link.click();
                URL.revokeObjectURL(url);
            },

            async generateDaily() {
                this.generating = true;

                try {
                    const response = await this.track(reports.generateDaily(this.ctx, 30));
                    this.notify(response?.message ?? 'Résumés générés.');
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                } finally {
                    this.generating = false;
                }
            },

            async cleanCache() {
                this.generating = true;

                try {
                    const response = await this.track(reports.cleanCache(this.ctx));
                    this.notify(response?.message ?? 'Cache nettoyé.');
                } catch (error) {
                    this.notifyError(error);
                } finally {
                    this.generating = false;
                }
            },
        };
    };
</script>
@endpush
