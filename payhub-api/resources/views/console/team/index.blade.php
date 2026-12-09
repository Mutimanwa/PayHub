@extends('console.layouts.app')

@section('content')
<div x-data="teamPage()" x-init="booted ? load() : $watch('booted', (ready) => ready && load())">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-ink-400">Organisation</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Équipe & rôles</h1>
            <p class="mt-1 max-w-2xl text-sm text-ink-600">
                Les rôles sont portés par l'appartenance à l'entreprise : un utilisateur peut avoir
                un rôle différent dans chaque entreprise.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="btn-secondary btn-sm" @click="load()" :disabled="loading">
                <x-console.icon name="refresh" class="h-4 w-4" />
                Actualiser
            </button>
            <button x-show="can('create_user')" x-cloak type="button" class="btn-primary btn-sm" @click="openCreate()">
                <x-console.icon name="plus" class="h-4 w-4" />
                Inviter / créer
            </button>
        </div>
    </div>

    <x-console.alert tone="danger" x-show="error" x-cloak class="mb-4">
        <span x-text="error"></span>
    </x-console.alert>

    <div class="grid gap-4 lg:grid-cols-3">
        {{-- Membres --}}
        <div class="card overflow-hidden lg:col-span-2">
            <div class="card-header">
                <h2 class="card-title">Membres</h2>
                <input class="input w-48 text-xs" placeholder="Rechercher…" x-model="search" @change="reload()">
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">Utilisateur</th>
                            <th scope="col">Rôle</th>
                            <th scope="col">Statut</th>
                            <th scope="col">Dernière connexion</th>
                            <th scope="col" class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-if="loading">
                            <tr><td colspan="5" class="py-10 text-center text-sm text-ink-400">Chargement…</td></tr>
                        </template>

                        <template x-if="!loading && users.length === 0">
                            <tr>
                                <td colspan="5">
                                    @include('console.partials.empty', [
                                        'icon' => 'users',
                                        'title' => 'Aucun membre',
                                        'message' => 'Invitez un collaborateur et attribuez-lui un rôle.',
                                    ])
                                </td>
                            </tr>
                        </template>

                        <template x-for="member in users" :key="member.id">
                            <tr>
                                <td>
                                    <p class="text-sm font-medium text-ink-900" x-text="member.full_name || '—'"></p>
                                    <p class="text-xs text-ink-500" x-text="member.email"></p>
                                </td>
                                <td>
                                    <span class="badge bg-ink-100 text-ink-700"
                                          x-text="member.role?.name ?? '—'"></span>
                                </td>
                                <td>
                                    <span class="badge" :class="badgeClass(member.status)"
                                          x-text="member.status_label ?? statusLabel(member.status)"></span>
                                </td>
                                <td class="whitespace-nowrap text-xs text-ink-500"
                                    x-text="member.last_login_at ? dateTime(member.last_login_at) : 'Jamais'"></td>
                                <td class="text-right">
                                    <div class="flex justify-end gap-1">
                                        <button x-show="can('update_user')" x-cloak type="button" class="btn-ghost btn-sm"
                                                @click="openRole(member)">
                                            Rôle
                                        </button>
                                        <button
                                            x-show="can('update_user') && member.id !== user?.id"
                                            x-cloak
                                            type="button"
                                            class="btn-ghost btn-sm"
                                            @click="toggleBlock(member)"
                                            x-text="member.status === 'active' ? 'Bloquer' : 'Débloquer'"
                                        ></button>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            @include('console.partials.pagination')
        </div>

        {{-- Rôles --}}
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Rôles disponibles</h2>
            </div>

            <div class="divide-y divide-ink-100">
                <template x-if="roles.length === 0">
                    <p class="px-5 py-6 text-center text-xs text-ink-500">Chargement des rôles…</p>
                </template>

                <template x-for="role in roles" :key="role.id">
                    <button type="button" class="flex w-full items-start justify-between gap-2 px-5 py-3 text-left hover:bg-ink-50"
                            @click="inspectRole(role)">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-ink-900" x-text="role.name"></p>
                            <p class="text-xs text-ink-500" x-text="role.description ?? ''"></p>
                        </div>
                        <span class="badge shrink-0 bg-ink-100 text-ink-600"
                              x-text="role.users_count ?? '—'"></span>
                    </button>
                </template>
            </div>

            <template x-if="inspectedRole">
                <div class="border-t border-ink-100 p-5">
                    <p class="text-xs font-semibold uppercase tracking-wide text-ink-400">
                        Permissions · <span x-text="inspectedRole.name"></span>
                    </p>
                    <div class="mt-2 flex flex-wrap gap-1">
                        <template x-for="permission in (inspectedRole.permissions ?? [])" :key="permission.id ?? permission.name">
                            <span class="badge bg-brand-50 text-[11px] text-brand-800"
                                  x-text="permission.label ?? permission.name"></span>
                        </template>
                        <span x-show="!inspectedRole.permissions || inspectedRole.permissions.length === 0"
                              class="text-xs text-ink-500">Aucune permission.</span>
                    </div>
                </div>
            </template>
        </div>
    </div>

    {{-- Invitation / création --}}
    <div x-show="createOpen" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-ink-950/50 sm:items-center sm:p-4"
         role="dialog" aria-modal="true" @keydown.escape.window="createOpen = false">
        <div class="w-full max-w-lg rounded-t-2xl bg-white shadow-xl sm:rounded-2xl" @click.outside="createOpen = false">
            <div class="border-b border-ink-100 px-5 py-4">
                <h2 class="text-base font-semibold text-ink-900">Ajouter un collaborateur</h2>
                <p class="mt-0.5 text-xs text-ink-500">
                    Deux options : invitation signée (l'utilisateur choisit son mot de passe) ou création directe.
                </p>
            </div>

            <div class="border-b border-ink-100 px-5 pt-3">
                <div class="flex gap-1">
                    <button type="button" class="rounded-t-lg px-3 py-2 text-xs font-medium"
                            :class="mode === 'invite' ? 'bg-ink-900 text-white' : 'text-ink-600 hover:bg-ink-50'"
                            @click="mode = 'invite'">Invitation</button>
                    <button type="button" class="rounded-t-lg px-3 py-2 text-xs font-medium"
                            :class="mode === 'direct' ? 'bg-ink-900 text-white' : 'text-ink-600 hover:bg-ink-50'"
                            @click="mode = 'direct'">Création directe</button>
                </div>
            </div>

            <form class="space-y-4 px-5 py-4" @submit.prevent="submitCreate()">
                <template x-if="mode === 'invite'">
                    <div class="space-y-4">
                        <div>
                            <label class="label" for="invite-email">Adresse e-mail</label>
                            <input id="invite-email" type="email" class="input" x-model="inviteForm.email" required>
                        </div>
                        <div>
                            <label class="label" for="invite-role">Rôle</label>
                            <select id="invite-role" class="input" x-model="inviteForm.role_id">
                                <template x-for="role in assignableRoles" :key="role.id">
                                    <option :value="role.id" x-text="role.name"></option>
                                </template>
                            </select>
                        </div>
                        <p class="text-xs text-ink-500">
                            L'invitation est un jeton signé à usage unique, à transmettre par un canal sûr.
                        </p>
                    </div>
                </template>

                <template x-if="mode === 'direct'">
                    <div class="space-y-4">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="label" for="user-first">Prénom</label>
                                <input id="user-first" class="input" x-model="directForm.first_name" required>
                            </div>
                            <div>
                                <label class="label" for="user-last">Nom</label>
                                <input id="user-last" class="input" x-model="directForm.last_name" required>
                            </div>
                        </div>
                        <div>
                            <label class="label" for="user-email">Adresse e-mail</label>
                            <input id="user-email" type="email" class="input" x-model="directForm.email" required>
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="label" for="user-password">Mot de passe provisoire</label>
                                <input id="user-password" type="password" class="input" x-model="directForm.password" required>
                            </div>
                            <div>
                                <label class="label" for="user-role">Rôle</label>
                                <select id="user-role" class="input" x-model="directForm.role_id">
                                    <template x-for="role in assignableRoles" :key="role.id">
                                        <option :value="role.id" x-text="role.name"></option>
                                    </template>
                                </select>
                            </div>
                        </div>
                    </div>
                </template>

                <x-console.alert tone="danger" x-show="createError" x-cloak>
                    <span x-text="createError"></span>
                </x-console.alert>

                <template x-if="invitationToken">
                    <div>
                        <x-console.alert tone="warning" title="Jeton d'invitation à transmettre">
                            Il ne sera plus affiché. L'invité devra fournir <span class="kbd">invitation_token</span>
                            lors de l'inscription.
                        </x-console.alert>
                        <code class="scroll-thin mt-2 block overflow-x-auto rounded-lg bg-ink-900 px-3 py-2 font-mono text-[11px] text-amber-300"
                              x-text="invitationToken"></code>
                    </div>
                </template>
            </form>

            <div class="flex justify-end gap-2 border-t border-ink-100 bg-ink-50/60 px-5 py-3">
                <button type="button" class="btn-secondary btn-sm" @click="createOpen = false">Fermer</button>
                <button type="button" class="btn-primary btn-sm" :disabled="saving" @click="submitCreate()">
                    <span x-text="saving ? 'Envoi…' : (mode === 'invite' ? 'Générer l\'invitation' : 'Créer le compte')"></span>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    window.teamPage = function () {
        const { team } = window.PayHub.resources;
        const { badgeClass, statusLabel } = window.PayHub.format;

        return {
            users: [],
            roles: [],
            meta: null,
            loading: false,
            saving: false,
            error: '',
            search: '',
            page: 1,
            badgeClass,
            statusLabel,
            createOpen: false,
            createError: '',
            mode: 'invite',
            invitationToken: null,
            inviteForm: { email: '', role_id: '' },
            directForm: { first_name: '', last_name: '', email: '', password: '', role_id: '' },
            inspectedRole: null,

            get assignableRoles() {
                // Les rôles plateforme (super_admin) ne sont jamais attribuables par un marchand.
                return this.roles.filter((role) => !['super_admin'].includes(role.name));
            },

            async load() {
                this.loading = true;
                this.error = '';

                try {
                    const [members, roles] = await Promise.all([
                        this.track(team.users(this.ctx, { search: this.search, page: this.page, per_page: 25 })),
                        this.track(team.roles({ per_page: 50 }).catch(() => ({ rows: [] }))),
                    ]);

                    this.users = members.rows;
                    this.meta = members.meta;
                    this.roles = roles.rows;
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

            async inspectRole(role) {
                if (this.inspectedRole?.id === role.id) {
                    this.inspectedRole = null;

                    return;
                }

                try {
                    const detail = await this.track(team.role(role.id));
                    this.inspectedRole = detail;
                } catch (error) {
                    this.notifyError(error);
                }
            },

            openCreate() {
                this.createError = '';
                this.invitationToken = null;
                this.inviteForm = { email: '', role_id: this.assignableRoles[0]?.id ?? '' };
                this.directForm = { first_name: '', last_name: '', email: '', password: '', role_id: this.assignableRoles[0]?.id ?? '' };
                this.createOpen = true;
            },

            async submitCreate() {
                this.saving = true;
                this.createError = '';

                try {
                    if (this.mode === 'invite') {
                        const response = await this.track(team.invite(this.ctx, {
                            email: this.inviteForm.email,
                            role_id: Number(this.inviteForm.role_id),
                        }));

                        this.invitationToken = response?.data?.invitation_token ?? null;
                        this.notify(response?.message ?? 'Invitation générée.');
                    } else {
                        const response = await this.track(team.createUser(this.ctx, {
                            ...this.directForm,
                            role_id: Number(this.directForm.role_id),
                        }));

                        this.notify(response?.message ?? 'Utilisateur créé.');
                        this.createOpen = false;
                    }

                    await this.load();
                } catch (error) {
                    this.createError = error?.firstError?.() ?? error?.message ?? 'Opération impossible.';
                } finally {
                    this.saving = false;
                }
            },

            async openRole(member) {
                const choices = this.assignableRoles
                    .map((role) => `${role.id}: ${role.name}`)
                    .join('\n');
                const input = window.prompt(`Nouveau rôle pour ${member.full_name || member.email}\n\n${choices}`, String(member.role?.id ?? ''));

                if (!input) {
                    return;
                }

                const roleId = Number(input.split(':')[0].trim());

                if (!Number.isFinite(roleId)) {
                    this.notify('Identifiant de rôle invalide.', 'amber');

                    return;
                }

                try {
                    const response = await this.track(team.updateUser(member.id, { role_id: roleId }));
                    this.notify(response?.message ?? 'Rôle mis à jour.');
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                }
            },

            async toggleBlock(member) {
                const blocking = member.status === 'active';
                const confirmed = await this.confirm({
                    title: blocking ? 'Bloquer cet utilisateur ?' : 'Débloquer cet utilisateur ?',
                    message: blocking
                        ? `${member.email} ne pourra plus se connecter jusqu'au déblocage.`
                        : `${member.email} pourra de nouveau se connecter.`,
                    confirmLabel: blocking ? 'Bloquer' : 'Débloquer',
                });

                if (!confirmed) {
                    return;
                }

                try {
                    const response = blocking
                        ? await this.track(team.blockUser(member.id))
                        : await this.track(team.unblockUser(member.id));

                    this.notify(response?.message ?? 'Statut mis à jour.');
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                }
            },
        };
    };
</script>
@endpush
