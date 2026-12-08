@extends('console.layouts.app')

@section('content')
<div x-data="profilePage()">
    <div class="mb-6">
        <p class="text-xs font-semibold uppercase tracking-widest text-ink-400">Compte</p>
        <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Mon profil</h1>
        <p class="mt-1 max-w-2xl text-sm text-ink-600">
            Informations de session, entreprises accessibles et renouvellement du mot de passe.
        </p>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="card card-body">
            <div class="flex items-center gap-3">
                <span class="grid h-12 w-12 place-items-center rounded-full bg-ink-900 text-sm font-semibold text-white"
                      x-text="initials"></span>
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-ink-900" x-text="displayName"></p>
                    <p class="truncate text-xs text-ink-500" x-text="user?.email"></p>
                </div>
            </div>

            <dl class="mt-4 space-y-2 text-sm">
                <div class="flex items-center justify-between">
                    <dt class="text-ink-500">Rôle (entreprise active)</dt>
                    <dd class="badge bg-ink-100 text-ink-700" x-text="roleName ?? '—'"></dd>
                </div>
                <div class="flex items-center justify-between">
                    <dt class="text-ink-500">Statut</dt>
                    <dd class="badge" :class="badgeClass(user?.status)"
                        x-text="user?.status_label ?? statusLabel(user?.status)"></dd>
                </div>
                <div class="flex items-center justify-between">
                    <dt class="text-ink-500">2FA</dt>
                    <dd class="text-xs font-medium"
                        :class="user?.two_factor_enabled ? 'text-brand-700' : 'text-ink-500'"
                        x-text="user?.two_factor_enabled ? 'Activée' : 'Désactivée'"></dd>
                </div>
                <div class="flex items-center justify-between">
                    <dt class="text-ink-500">Dernière connexion</dt>
                    <dd class="text-xs" x-text="user?.last_login_at ? dateTime(user.last_login_at) : '—'"></dd>
                </div>
            </dl>
        </div>

        <div class="card lg:col-span-2">
            <div class="card-header">
                <h2 class="card-title">Mot de passe</h2>
            </div>

            <form class="space-y-4 p-5" @submit.prevent="changePassword()">
                <div>
                    <label class="label" for="current-password">Mot de passe actuel</label>
                    <input id="current-password" type="password" class="input" x-model="form.current_password"
                           autocomplete="current-password" required>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="new-password">Nouveau mot de passe</label>
                        <input id="new-password" type="password" class="input" x-model="form.password"
                               autocomplete="new-password" required>
                        <p class="hint">8 caractères minimum.</p>
                    </div>
                    <div>
                        <label class="label" for="confirm-password">Confirmation</label>
                        <input id="confirm-password" type="password" class="input" x-model="form.password_confirmation"
                               autocomplete="new-password" required>
                    </div>
                </div>

                <x-console.alert tone="danger" x-show="error" x-cloak>
                    <span x-text="error"></span>
                </x-console.alert>

                <div class="flex justify-end">
                    <button type="submit" class="btn-primary btn-sm" :disabled="saving">
                        <span x-text="saving ? 'Enregistrement…' : 'Changer le mot de passe'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="card mt-4">
        <div class="card-header">
            <h2 class="card-title">Entreprises accessibles</h2>
            <span class="badge bg-ink-100 text-ink-600" x-text="companies.length"></span>
        </div>

        <div class="divide-y divide-ink-100">
            <template x-if="companies.length === 0">
                <p class="px-5 py-6 text-center text-xs text-ink-500">Aucune entreprise rattachée à ce compte.</p>
            </template>

            <template x-for="company in companies" :key="company.id">
                <div class="flex items-center justify-between gap-3 px-5 py-3">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium text-ink-900" x-text="company.name"></p>
                        <p class="text-xs text-ink-500">
                            Rôle : <span class="font-medium" x-text="company.role ?? '—'"></span>
                            · statut <span x-text="company.status ?? '—'"></span>
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <span x-show="Number(company.id) === Number(companyId)"
                              class="badge bg-brand-100 text-brand-800">Active</span>
                        <button
                            x-show="Number(company.id) !== Number(companyId)"
                            type="button"
                            class="btn-ghost btn-sm"
                            @click="switchCompany(company.id)"
                        >
                            Basculer
                        </button>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <div class="card card-body mt-4">
        <h2 class="card-title">Session</h2>
        <p class="mt-1 text-xs text-ink-500">
            Le jeton d'accès est conservé en mémoire de l'onglet ; le refresh token dans la session du
            navigateur. Se déconnecter révoque le jeton côté API.
        </p>
        <button type="button" class="btn-danger btn-sm mt-3 self-start" @click="logout()">
            Se déconnecter
        </button>
    </div>
</div>
@endsection

@push('scripts')
<script>
    window.profilePage = function () {
        const { badgeClass, statusLabel } = window.PayHub.format;

        return {
            badgeClass,
            statusLabel,
            saving: false,
            error: '',
            form: { current_password: '', password: '', password_confirmation: '' },

            async changePassword() {
                this.saving = true;
                this.error = '';

                try {
                    const response = await this.track(window.PayHub.api.changePassword(
                        this.form.current_password,
                        this.form.password,
                        this.form.password_confirmation,
                    ));

                    this.notify(response?.message ?? 'Mot de passe modifié.');
                    this.form = { current_password: '', password: '', password_confirmation: '' };
                } catch (error) {
                    this.error = error?.firstError?.() ?? error?.message ?? 'Modification impossible.';
                } finally {
                    this.saving = false;
                }
            },
        };
    };
</script>
@endpush
