@extends('console.layouts.app')

@section('content')
<div x-data="apiKeysPage()" x-init="booted ? load() : $watch('booted', (ready) => ready && load())">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-ink-400">Développement</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Clés API</h1>
            <p class="mt-1 max-w-2xl text-sm text-ink-600">
                Authentifiez vos appels serveur avec <span class="kbd">X-PUBLIC-KEY</span> et
                <span class="kbd">X-SECRET-KEY</span>. La clé secrète n'est affichée qu'une seule fois.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="btn-secondary btn-sm" @click="load()" :disabled="loading">
                <x-console.icon name="refresh" class="h-4 w-4" />
                Actualiser
            </button>
            <button x-show="can('create_api_key')" x-cloak type="button" class="btn-primary btn-sm" @click="openCreate()">
                <x-console.icon name="plus" class="h-4 w-4" />
                Créer une clé
            </button>
        </div>
    </div>

    <x-console.alert tone="danger" x-show="error" x-cloak class="mb-4">
        <span x-text="error"></span>
    </x-console.alert>

    {{-- Révélation unique du secret --}}
    <template x-if="revealed">
        <div class="mb-4">
            <x-console.alert tone="warning" title="Conservez cette clé secrète maintenant">
                Elle ne pourra plus être affichée par la suite. Si vous la perdez, effectuez une rotation.
            </x-console.alert>

            <div class="card card-body mt-3">
                <div class="space-y-3">
                    <div>
                        <p class="label">Clé publique</p>
                        <div class="flex items-center gap-2">
                            <code class="scroll-thin flex-1 overflow-x-auto rounded-lg bg-ink-900 px-3 py-2 font-mono text-xs text-brand-300"
                                  x-text="revealed.public_key"></code>
                            <button type="button" class="btn-secondary btn-sm" @click="copy(revealed.public_key)">
                                <x-console.icon name="copy" class="h-3.5 w-3.5" />
                            </button>
                        </div>
                    </div>
                    <div>
                        <p class="label">Clé secrète</p>
                        <div class="flex items-center gap-2">
                            <code class="scroll-thin flex-1 overflow-x-auto rounded-lg bg-ink-900 px-3 py-2 font-mono text-xs text-amber-300"
                                  x-text="revealed.secret"></code>
                            <button type="button" class="btn-secondary btn-sm" @click="copy(revealed.secret)">
                                <x-console.icon name="copy" class="h-3.5 w-3.5" />
                            </button>
                        </div>
                        <p class="hint">Stockez-la dans un gestionnaire de secrets, jamais dans un dépôt Git.</p>
                    </div>
                </div>
                <button type="button" class="btn-ghost btn-sm mt-3 self-start" @click="revealed = null">
                    J'ai enregistré la clé
                </button>
            </div>
        </div>
    </template>

    <div class="card overflow-hidden">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Nom</th>
                        <th scope="col">Clé publique</th>
                        <th scope="col">Environnement</th>
                        <th scope="col">Statut</th>
                        <th scope="col">Dernier usage</th>
                        <th scope="col">Limite</th>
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
                                    'icon' => 'key',
                                    'title' => 'Aucune clé API',
                                    'message' => 'Créez une paire de clés sandbox pour tester votre intégration.',
                                ])
                            </td>
                        </tr>
                    </template>

                    <template x-for="key in rows" :key="key.id">
                        <tr>
                            <td class="text-sm font-medium text-ink-900" x-text="key.name || '—'"></td>
                            <td class="font-mono text-xs text-ink-600" x-text="key.public_key"></td>
                            <td>
                                <span class="badge"
                                      :class="key.environment === 'production' ? 'bg-ink-900 text-white' : 'bg-sky-100 text-sky-800'"
                                      x-text="key.environment_label ?? key.environment"></span>
                            </td>
                            <td>
                                <span class="badge" :class="badgeClass(key.status)"
                                      x-text="key.status_label ?? statusLabel(key.status)"></span>
                            </td>
                            <td class="whitespace-nowrap text-xs text-ink-500"
                                x-text="key.last_used_at ? dateTime(key.last_used_at) : 'Jamais'"></td>
                            <td class="text-xs text-ink-600" x-text="key.rate_limit ? `${key.rate_limit} req/min` : 'Défaut'"></td>
                            <td class="text-right">
                                <div class="flex justify-end gap-1">
                                    <button
                                        x-show="can('rotate_api_key')"
                                        x-cloak
                                        type="button"
                                        class="btn-ghost btn-sm"
                                        @click="rotate(key)"
                                    >
                                        Rotation
                                    </button>
                                    <button
                                        x-show="can('revoke_api_key')"
                                        x-cloak
                                        type="button"
                                        class="btn-ghost btn-sm text-rose-600 hover:bg-rose-50"
                                        @click="revoke(key)"
                                    >
                                        Révoquer
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Exemple d'appel --}}
    <div class="card card-body mt-4">
        <h2 class="card-title">Exemple d'appel authentifié</h2>
        <pre class="scroll-thin mt-3 overflow-x-auto rounded-lg bg-ink-900 p-4 font-mono text-xs leading-relaxed text-ink-100">curl -X POST "{{ $apiUrl }}/payments" \
  -H "X-PUBLIC-KEY: pk_test_…" \
  -H "X-SECRET-KEY: sk_test_…" \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: $(uuidgen)" \
  -d '{"company_id": <span x-text="companyId"></span>, "amount": 10000, "currency": "BIF", "environment": "sandbox"}'</pre>
    </div>

    {{-- Création --}}
    <div
        x-show="createOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-end justify-center bg-ink-950/50 sm:items-center sm:p-4"
        role="dialog"
        aria-modal="true"
        @keydown.escape.window="createOpen = false"
    >
        <div class="w-full max-w-lg rounded-t-2xl bg-white shadow-xl sm:rounded-2xl" @click.outside="createOpen = false">
            <div class="border-b border-ink-100 px-5 py-4">
                <h2 class="text-base font-semibold text-ink-900">Nouvelle clé API</h2>
                <p class="mt-0.5 text-xs text-ink-500">
                    Les restrictions se cumulent : environnement, adresses IP autorisées, permissions et quota.
                </p>
            </div>

            <form class="space-y-4 px-5 py-4" @submit.prevent="submitCreate()">
                <div>
                    <label class="label" for="key-name">Nom</label>
                    <input id="key-name" class="input" x-model="form.name" placeholder="Backend boutique">
                </div>

                <div>
                    <label class="label" for="key-env">Environnement</label>
                    <select id="key-env" class="input" x-model="form.environment">
                        <option value="sandbox">Sandbox (test)</option>
                        <option value="production">Production</option>
                    </select>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="key-rate">Quota (req/min)</label>
                        <input id="key-rate" type="number" min="1" max="10000" class="input" x-model.number="form.rate_limit" placeholder="100">
                    </div>
                    <div>
                        <label class="label" for="key-expires">Expire le</label>
                        <input id="key-expires" type="date" class="input" x-model="form.expires_at">
                    </div>
                </div>

                <div>
                    <label class="label" for="key-ips">Adresses IP autorisées</label>
                    <input id="key-ips" class="input" x-model="form.ip_whitelist" placeholder="41.79.0.0/24, 102.22.10.4">
                    <p class="hint">Séparées par des virgules. Vide = aucune restriction d'IP.</p>
                </div>

                <div>
                    <p class="label">Permissions</p>
                    <div class="max-h-40 space-y-1 overflow-y-auto rounded-lg border border-ink-200 p-2">
                        <label class="flex items-center gap-2 text-xs">
                            <input type="checkbox" class="h-3.5 w-3.5 rounded border-ink-300 text-brand-600" x-model="allPermissions">
                            <span class="font-semibold text-ink-800">Toutes les permissions (*)</span>
                        </label>
                        <template x-for="permission in permissions" :key="permission.name">
                            <label class="flex items-center gap-2 text-xs">
                                <input
                                    type="checkbox"
                                    class="h-3.5 w-3.5 rounded border-ink-300 text-brand-600"
                                    :value="permission.name"
                                    x-model="form.permissions"
                                >
                                <span x-text="permission.label || permission.name"></span>
                            </label>
                        </template>
                    </div>
                </div>

                <x-console.alert tone="danger" x-show="createError" x-cloak>
                    <span x-text="createError"></span>
                </x-console.alert>
            </form>

            <div class="flex justify-end gap-2 border-t border-ink-100 bg-ink-50/60 px-5 py-3">
                <button type="button" class="btn-secondary btn-sm" @click="createOpen = false">Annuler</button>
                <button type="button" class="btn-primary btn-sm" :disabled="creating" @click="submitCreate()">
                    <span x-text="creating ? 'Création…' : 'Créer la clé'"></span>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    window.apiKeysPage = function () {
        const { apiKeys, team } = window.PayHub.resources;
        const { badgeClass, statusLabel } = window.PayHub.format;

        return {
            rows: [],
            permissions: [],
            loading: false,
            error: '',
            badgeClass,
            statusLabel,
            createOpen: false,
            creating: false,
            createError: '',
            revealed: null,
            allPermissions: false,
            form: {
                name: '',
                environment: 'sandbox',
                rate_limit: 100,
                expires_at: '',
                ip_whitelist: '',
                permissions: [],
            },

            async load() {
                this.loading = true;
                this.error = '';

                try {
                    const result = await this.track(apiKeys.list(this.ctx, { per_page: 50 }));
                    this.rows = result.rows;
                } catch (error) {
                    this.error = error?.message ?? 'Chargement impossible.';
                } finally {
                    this.loading = false;
                }
            },

            async openCreate() {
                this.createError = '';
                this.form = {
                    name: '',
                    environment: 'sandbox',
                    rate_limit: 100,
                    expires_at: '',
                    ip_whitelist: '',
                    permissions: [],
                };

                if (this.permissions.length === 0) {
                    try {
                        const result = await this.track(team.permissions());
                        this.permissions = result.rows;
                    } catch {
                        this.permissions = [];
                    }
                }

                this.createOpen = true;
            },

            async submitCreate() {
                this.creating = true;
                this.createError = '';

                const payloadBody = {
                    name: this.form.name || null,
                    environment: this.form.environment,
                    rate_limit: this.form.rate_limit || null,
                    expires_at: this.form.expires_at || null,
                    ip_whitelist: this.form.ip_whitelist
                        ? this.form.ip_whitelist.split(',').map((ip) => ip.trim()).filter(Boolean)
                        : null,
                    permissions: this.allPermissions ? ['*'] : this.form.permissions,
                };

                try {
                    const response = await this.track(apiKeys.create(this.ctx, payloadBody));
                    const data = response?.data ?? {};

                    this.revealed = {
                        public_key: data.api_key?.public_key,
                        secret: data.secret_key,
                    };

                    this.notify(response?.message ?? 'Clé API créée.');
                    this.createOpen = false;
                    await this.load();
                } catch (error) {
                    this.createError = error?.firstError?.() ?? error?.message ?? 'Création impossible.';
                } finally {
                    this.creating = false;
                }
            },

            async rotate(key) {
                const confirmed = await this.confirm({
                    title: 'Effectuer une rotation de clé ?',
                    message: `La clé secrète de « ${key.name || key.public_key} » sera remplacée immédiatement. Les intégrations utilisant l'ancienne clé cesseront de fonctionner.`,
                    confirmLabel: 'Rotation',
                });

                if (!confirmed) {
                    return;
                }

                try {
                    const response = await this.track(apiKeys.rotate(key.id));
                    this.revealed = {
                        public_key: response?.data?.api_key?.public_key ?? key.public_key,
                        secret: response?.data?.new_secret_key,
                    };
                    this.notify(response?.message ?? 'Clé renouvelée.');
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                }
            },

            async revoke(key) {
                const confirmed = await this.confirm({
                    title: 'Révoquer cette clé ?',
                    message: `Les appels authentifiés avec « ${key.name || key.public_key} » seront rejetés immédiatement. Cette action est irréversible.`,
                    confirmLabel: 'Révoquer',
                });

                if (!confirmed) {
                    return;
                }

                try {
                    const response = await this.track(apiKeys.revoke(key.id));
                    this.notify(response?.message ?? 'Clé révoquée.');
                    await this.load();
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
