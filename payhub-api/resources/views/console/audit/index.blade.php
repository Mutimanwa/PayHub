@extends('console.layouts.app')

@section('content')
<div x-data="auditPage()" x-init="booted ? load() : $watch('booted', (ready) => ready && load())">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-ink-400">Organisation</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Journal d'audit</h1>
            <p class="mt-1 max-w-2xl text-sm text-ink-600">
                Traçabilité des actions sensibles : qui a fait quoi, depuis quelle IP et à quel moment.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="btn-secondary btn-sm" @click="load()" :disabled="loading">
                <x-console.icon name="refresh" class="h-4 w-4" />
                Actualiser
            </button>
            <button x-show="can('export_audit_logs')" x-cloak type="button" class="btn-secondary btn-sm" @click="exportLogs()" :disabled="exporting">
                <x-console.icon name="download" class="h-4 w-4" />
                Exporter
            </button>
        </div>
    </div>

    <x-console.alert tone="danger" x-show="error" x-cloak class="mb-4">
        <span x-text="error"></span>
    </x-console.alert>

    <div class="card mb-4">
        <div class="grid gap-3 p-4 md:grid-cols-2 xl:grid-cols-4">
            <div>
                <label class="label" for="audit-search">Recherche</label>
                <input id="audit-search" class="input" placeholder="action, ressource…" x-model="search" @change="reload()">
            </div>
            <div>
                <label class="label" for="audit-only-critical">Filtre</label>
                <select id="audit-only-critical" class="input" x-model="scope" @change="reload()">
                    <option value="all">Toutes les entrées</option>
                    <option value="critical">Actions critiques uniquement</option>
                </select>
            </div>
            <div>
                <label class="label" for="audit-from">Du</label>
                <input id="audit-from" type="date" class="input" x-model="filters.start" @change="reload()">
            </div>
            <div>
                <label class="label" for="audit-to">Au</label>
                <input id="audit-to" type="date" class="input" x-model="filters.end" @change="reload()">
            </div>
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Action</th>
                        <th scope="col">Utilisateur</th>
                        <th scope="col">Ressource</th>
                        <th scope="col">IP</th>
                        <th scope="col" class="text-right"></th>
                    </tr>
                </thead>
                <tbody>
                    <template x-if="loading">
                        <tr><td colspan="6" class="py-10 text-center text-sm text-ink-400">Chargement…</td></tr>
                    </template>

                    <template x-if="!loading && rows.length === 0">
                        <tr>
                            <td colspan="6">
                                @include('console.partials.empty', [
                                    'icon' => 'shield',
                                    'title' => 'Aucune entrée d\'audit',
                                    'message' => 'Les actions sensibles (connexion, clés API, permissions…) seront tracées ici.',
                                ])
                            </td>
                        </tr>
                    </template>

                    <template x-for="log in rows" :key="log.id">
                        <tr>
                            <td class="whitespace-nowrap text-xs text-ink-500" x-text="dateTime(log.created_at)"></td>
                            <td>
                                <div class="flex items-center gap-1.5">
                                    <span x-show="log.is_critical" class="badge bg-rose-100 text-rose-700">Critique</span>
                                    <span class="text-xs font-medium text-ink-900"
                                          x-text="log.action_label ?? log.action"></span>
                                </div>
                                <p class="text-[11px] text-ink-400" x-text="log.category ?? ''"></p>
                            </td>
                            <td class="max-w-[180px]">
                                <p class="truncate text-xs" x-text="log.user?.name ?? 'Système'"></p>
                                <p class="truncate text-[11px] text-ink-400" x-text="log.user?.email ?? ''"></p>
                            </td>
                            <td class="text-xs text-ink-600">
                                <span x-text="log.resource_type_label ?? log.resource_type ?? '—'"></span>
                                <template x-if="log.resource_id">
                                    <span class="font-mono text-ink-400"> #<span x-text="log.resource_id"></span></span>
                                </template>
                            </td>
                            <td class="font-mono text-[11px] text-ink-500" x-text="log.ip_address ?? '—'"></td>
                            <td class="text-right">
                                <button type="button" class="btn-ghost btn-sm" @click="inspect(log)">Détail</button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        @include('console.partials.pagination')
    </div>

    {{-- Détail --}}
    <div x-show="detailOpen" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-ink-950/50 sm:items-center sm:p-4"
         role="dialog" aria-modal="true" @keydown.escape.window="detailOpen = false">
        <div class="flex max-h-[92vh] w-full max-w-2xl flex-col rounded-t-2xl bg-white shadow-xl sm:rounded-2xl"
             @click.outside="detailOpen = false">
            <div class="border-b border-ink-100 px-5 py-4">
                <h2 class="text-base font-semibold text-ink-900" x-text="selected?.action_label ?? selected?.action"></h2>
                <p class="mt-0.5 text-xs text-ink-500">
                    <span x-text="selected ? dateTime(selected.created_at) : ''"></span>
                    · <span x-text="selected?.user?.email ?? 'Système'"></span>
                </p>
            </div>

            <div class="scroll-thin flex-1 overflow-y-auto p-5">
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-ink-400">Action</dt>
                        <dd class="mt-0.5 font-mono text-xs" x-text="selected?.action"></dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-ink-400">Catégorie</dt>
                        <dd class="mt-0.5" x-text="selected?.category ?? '—'"></dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-ink-400">IP</dt>
                        <dd class="mt-0.5 font-mono text-xs" x-text="selected?.ip_address ?? '—'"></dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-ink-400">Ressource</dt>
                        <dd class="mt-0.5 font-mono text-xs">
                            <span x-text="selected?.resource_type ?? '—'"></span>
                            <template x-if="selected?.resource_id">
                                <span> #<span x-text="selected.resource_id"></span></span>
                            </template>
                        </dd>
                    </div>
                </dl>

                <p class="mt-4 text-xs uppercase tracking-wide text-ink-400">Charge utile</p>
                <pre class="scroll-thin mt-1 max-h-72 overflow-auto rounded-lg bg-ink-900 p-4 font-mono text-[11px] text-ink-100"
                     x-text="selected?.payload ? JSON.stringify(selected.payload, null, 2) : '—'"></pre>

                <p class="mt-3 break-all text-[11px] text-ink-400" x-text="selected?.user_agent"></p>
            </div>

            <div class="flex justify-end border-t border-ink-100 bg-ink-50/60 px-5 py-3">
                <button type="button" class="btn-secondary btn-sm" @click="detailOpen = false">Fermer</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    window.auditPage = function () {
        const { audit } = window.PayHub.resources;

        return {
            rows: [],
            meta: null,
            loading: false,
            exporting: false,
            error: '',
            page: 1,
            search: '',
            scope: 'all',
            filters: { start: '', end: '' },
            detailOpen: false,
            selected: null,

            async load() {
                this.loading = true;
                this.error = '';

                try {
                    const params = { search: this.search, page: this.page, per_page: 25 };

                    const result = this.scope === 'critical'
                        ? await this.track(audit.critical(this.ctx, params))
                        : await this.track(audit.list(this.ctx, params));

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

            inspect(log) {
                this.selected = log;
                this.detailOpen = true;
            },

            async exportLogs() {
                this.exporting = true;

                try {
                    const response = await this.track(audit.export(this.ctx, {
                        start: this.filters.start || null,
                        end: this.filters.end || null,
                        format: 'json',
                    }));

                    this.notify(response?.message ?? 'Export généré.');
                    this.result = response?.data ?? null;
                } catch (error) {
                    this.notifyError(error);
                } finally {
                    this.exporting = false;
                }
            },
        };
    };
</script>
@endpush
