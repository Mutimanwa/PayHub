{{-- Formulaire de création d'un paiement (POST /api/v1/payments). --}}
<div
    x-show="createOpen"
    x-cloak
    class="fixed inset-0 z-50 flex items-end justify-center bg-ink-950/50 sm:items-center sm:p-4"
    role="dialog"
    aria-modal="true"
    @keydown.escape.window="createOpen = false"
>
    <div class="flex max-h-[92vh] w-full max-w-xl flex-col rounded-t-2xl bg-white shadow-xl sm:rounded-2xl" @click.outside="createOpen = false">
        <div class="flex items-start justify-between gap-3 border-b border-ink-100 px-5 py-4">
            <div>
                <h2 class="text-base font-semibold text-ink-900">Nouveau paiement</h2>
                <p class="mt-0.5 text-xs text-ink-500">
                    La requête est envoyée avec une clé d'idempotence générée automatiquement.
                </p>
            </div>
            <button type="button" class="text-ink-400 hover:text-ink-700" @click="createOpen = false" aria-label="Fermer">
                <x-console.icon name="x" class="h-5 w-5" />
            </button>
        </div>

        <form class="scroll-thin flex-1 space-y-4 overflow-y-auto px-5 py-4" @submit.prevent="submitCreate()">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="create-amount">Montant</label>
                    <input
                        id="create-amount"
                        class="input font-mono"
                        inputmode="decimal"
                        placeholder="10000"
                        x-model="form.amount"
                        required
                    >
                    <p class="hint" x-text="`Saisie en unités majeures : « 10000 » = 10 000 ${form.currency || currency}.`"></p>
                </div>
                <div>
                    <label class="label" for="create-currency">Devise</label>
                    <input id="create-currency" class="input uppercase" maxlength="3" x-model="form.currency" required>
                </div>
            </div>

            <div>
                <label class="label" for="create-environment">Environnement</label>
                <select id="create-environment" class="input" x-model="form.environment">
                    <option value="sandbox">Sandbox (test)</option>
                    <option value="production">Production</option>
                </select>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="create-customer">Nom du client</label>
                    <input id="create-customer" class="input" x-model="form.customer_name" placeholder="Alice Ndayishimiye">
                </div>
                <div>
                    <label class="label" for="create-email">E-mail du client</label>
                    <input id="create-email" type="email" class="input" x-model="form.customer_email" placeholder="alice@exemple.bi">
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="create-phone">Téléphone</label>
                    <input id="create-phone" class="input" x-model="form.customer_phone" placeholder="+257 79 000 000">
                </div>
                <div>
                    <label class="label" for="create-ref">Référence externe</label>
                    <input id="create-ref" class="input" x-model="form.external_reference" placeholder="CMD-1042">
                    <p class="hint">Votre identifiant interne, rappelé dans les webhooks.</p>
                </div>
            </div>

            <div>
                <label class="label" for="create-description">Description</label>
                <textarea id="create-description" class="input" rows="2" x-model="form.description" placeholder="Commande #1042 — 2 articles"></textarea>
            </div>

            <x-console.alert tone="danger" x-show="createError" x-cloak>
                <span x-text="createError"></span>
            </x-console.alert>

            <p class="text-xs text-ink-500">
                Une erreur <span class="kbd">422</span> affichera le détail des champs concernés ;
                un rejeu identique renvoie le paiement existant avec l'en-tête <span class="kbd">Idempotent-Replay: true</span>.
            </p>
        </form>

        <div class="flex flex-wrap items-center justify-end gap-2 border-t border-ink-100 bg-ink-50/60 px-5 py-3">
            <button type="button" class="btn-secondary btn-sm" @click="createOpen = false">Annuler</button>
            <button type="button" class="btn-primary btn-sm" :disabled="creating" @click="submitCreate()">
                <span x-text="creating ? 'Création…' : 'Créer le paiement'"></span>
            </button>
        </div>
    </div>
</div>
