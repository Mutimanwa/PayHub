@extends('console.layouts.app')

@section('content')
<div x-data="notificationsPage()" x-init="booted ? load() : $watch('booted', (ready) => ready && load())">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-ink-400">Organisation</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Notifications</h1>
            <p class="mt-1 max-w-2xl text-sm text-ink-600">
                Journal des envois (e-mail, SMS, webhook) et modèles réutilisables.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="btn-secondary btn-sm" @click="load()" :disabled="loading">
                <x-console.icon name="refresh" class="h-4 w-4" />
                Actualiser
            </button>
            <button x-show="can('send_notifications')" x-cloak type="button" class="btn-primary btn-sm" @click="openSend()">
                <x-console.icon name="send" class="h-4 w-4" />
                Envoyer
            </button>
        </div>
    </div>

    <x-console.alert tone="danger" x-show="error" x-cloak class="mb-4">
        <span x-text="error"></span>
    </x-console.alert>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="card overflow-hidden lg:col-span-2">
            <div class="card-header">
                <h2 class="card-title">Historique des envois</h2>
                <div class="flex items-center gap-2">
                    <select class="input w-auto text-xs" x-model="statusFilter" @change="reload()">
                        <option value="">Tous</option>
                        <option value="sent">Envoyées</option>
                        <option value="delivered">Livrées</option>
                        <option value="failed">Échouées</option>
                        <option value="pending">En attente</option>
                    </select>
                </div>
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">Type</th>
                            <th scope="col">Canal</th>
                            <th scope="col">Destinataire</th>
                            <th scope="col">Statut</th>
                            <th scope="col" class="text-right">Essais</th>
                            <th scope="col">Date</th>
                            <th scope="col" class="text-right"></th>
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
                                        'icon' => 'bell',
                                        'title' => 'Aucune notification',
                                        'message' => 'Les notifications de paiement apparaissent ici une fois envoyées.',
                                    ])
                                </td>
                            </tr>
                        </template>

                        <template x-for="notification in rows" :key="notification.id">
                            <tr>
                                <td>
                                    <p class="text-xs font-medium text-ink-800" x-text="notification.type_label ?? notification.type"></p>
                                    <p class="max-w-[200px] truncate text-[11px] text-ink-500" x-text="notification.subject ?? ''"></p>
                                </td>
                                <td class="text-xs" x-text="notification.channel_label ?? notification.channel"></td>
                                <td class="max-w-[180px] truncate font-mono text-xs text-ink-600" x-text="notification.recipient"></td>
                                <td>
                                    <span class="badge" :class="badgeClass(notification.status)"
                                          x-text="notification.status_label ?? statusLabel(notification.status)"></span>
                                </td>
                                <td class="text-right font-mono text-xs"
                                    x-text="`${notification.attempts ?? 0}/${notification.max_attempts ?? 0}`"></td>
                                <td class="whitespace-nowrap text-xs text-ink-500" x-text="dateTime(notification.created_at)"></td>
                                <td class="text-right">
                                    <button
                                        x-show="notification.is_failed && can('send_notifications')"
                                        x-cloak
                                        type="button"
                                        class="btn-ghost btn-sm"
                                        @click="retry(notification)"
                                    >
                                        Relancer
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            @include('console.partials.pagination')
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Modèles</h2>
                <span class="badge bg-ink-100 text-ink-600" x-text="templates.length"></span>
            </div>

            <div class="divide-y divide-ink-100">
                <template x-if="templates.length === 0">
                    <p class="px-5 py-6 text-center text-xs text-ink-500">
                        Aucun modèle personnalisé ; les modèles système s'appliquent.
                    </p>
                </template>

                <template x-for="template in templates" :key="template.id">
                    <div class="px-5 py-3">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-sm font-medium text-ink-900" x-text="template.name ?? template.code"></p>
                            <span class="badge bg-ink-100 text-ink-600" x-text="template.channel ?? '—'"></span>
                        </div>
                        <p class="mt-0.5 max-w-full truncate text-xs text-ink-500" x-text="template.subject ?? ''"></p>
                    </div>
                </template>
            </div>
        </div>
    </div>

    {{-- Envoi manuel --}}
    <div x-show="sendOpen" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-ink-950/50 sm:items-center sm:p-4"
         role="dialog" aria-modal="true" @keydown.escape.window="sendOpen = false">
        <div class="w-full max-w-lg rounded-t-2xl bg-white shadow-xl sm:rounded-2xl" @click.outside="sendOpen = false">
            <div class="border-b border-ink-100 px-5 py-4">
                <h2 class="text-base font-semibold text-ink-900">Envoyer une notification</h2>
                <p class="mt-0.5 text-xs text-ink-500">Notification transactionnelle adressée à un destinataire précis.</p>
            </div>

            <form class="space-y-4 px-5 py-4" @submit.prevent="submitSend()">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="notif-channel">Canal</label>
                        <select id="notif-channel" class="input" x-model="sendForm.channel">
                            <option value="email">E-mail</option>
                            <option value="sms">SMS</option>
                            <option value="webhook">Webhook</option>
                            <option value="push">Push</option>
                        </select>
                    </div>
                    <div>
                        <label class="label" for="notif-type">Type</label>
                        <input id="notif-type" class="input" x-model="sendForm.type" placeholder="payment_success">
                    </div>
                </div>

                <div>
                    <label class="label" for="notif-recipient">Destinataire</label>
                    <input id="notif-recipient" class="input" x-model="sendForm.recipient" placeholder="client@exemple.bi">
                </div>

                <div>
                    <label class="label" for="notif-subject">Objet</label>
                    <input id="notif-subject" class="input" x-model="sendForm.subject">
                </div>

                <div>
                    <label class="label" for="notif-message">Message</label>
                    <textarea id="notif-message" rows="4" class="input" x-model="sendForm.message"></textarea>
                </div>

                <x-console.alert tone="danger" x-show="sendError" x-cloak>
                    <span x-text="sendError"></span>
                </x-console.alert>
            </form>

            <div class="flex justify-end gap-2 border-t border-ink-100 bg-ink-50/60 px-5 py-3">
                <button type="button" class="btn-secondary btn-sm" @click="sendOpen = false">Annuler</button>
                <button type="button" class="btn-primary btn-sm" :disabled="saving" @click="submitSend()">
                    <span x-text="saving ? 'Envoi…' : 'Envoyer'"></span>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    window.notificationsPage = function () {
        const { notifications } = window.PayHub.resources;
        const { badgeClass, statusLabel } = window.PayHub.format;

        return {
            rows: [],
            templates: [],
            meta: null,
            loading: false,
            saving: false,
            error: '',
            statusFilter: '',
            page: 1,
            badgeClass,
            statusLabel,
            sendOpen: false,
            sendError: '',
            sendForm: { channel: 'email', type: 'manual_notification', recipient: '', subject: '', message: '' },

            async load() {
                this.loading = true;
                this.error = '';

                try {
                    const [list, templates] = await Promise.all([
                        this.track(notifications.list(this.ctx, { status: this.statusFilter, page: this.page, per_page: 25 })),
                        this.track(notifications.templates(this.ctx).catch(() => [])),
                    ]);

                    this.rows = list.rows;
                    this.meta = list.meta;
                    this.templates = Array.isArray(templates) ? templates : [];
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

            openSend() {
                this.sendError = '';
                this.sendForm = { channel: 'email', type: 'manual_notification', recipient: '', subject: '', message: '' };
                this.sendOpen = true;
            },

            async submitSend() {
                this.saving = true;
                this.sendError = '';

                try {
                    const response = await this.track(notifications.send(this.ctx, this.sendForm));
                    this.notify(response?.message ?? 'Notification envoyée.');
                    this.sendOpen = false;
                    await this.load();
                } catch (error) {
                    this.sendError = error?.firstError?.() ?? error?.message ?? 'Envoi impossible.';
                } finally {
                    this.saving = false;
                }
            },

            async retry(notification) {
                try {
                    const response = await this.track(notifications.retry(this.ctx, notification.id));
                    this.notify(response?.message ?? 'Notification relancée.');
                    await this.load();
                } catch (error) {
                    this.notifyError(error);
                }
            },
        };
    };
</script>
@endpush
