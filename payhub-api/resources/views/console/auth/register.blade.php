@extends('console.layouts.base')

@section('body')
<div class="flex min-h-full flex-col lg:flex-row">
    @include('console.auth.partials.aside')

    <main class="flex flex-1 items-start justify-center px-4 py-10 sm:px-8">
        <div class="w-full max-w-md" x-data="registerForm()">
            <div class="lg:hidden">
                <a href="{{ route('console.login') }}" class="btn-ghost btn-sm mb-4 -ml-2">
                    <x-console.icon name="chevron-left" class="h-4 w-4" />
                    Connexion
                </a>
            </div>

            <h1 class="text-2xl font-semibold tracking-tight text-ink-900">Créer un compte marchand</h1>
            <p class="mt-1 text-sm text-ink-600">
                Votre entreprise est créée en même temps que votre compte ; vous en devenez propriétaire.
            </p>

            <div x-show="done" x-cloak class="mt-6">
                <x-console.alert tone="success" title="Compte créé">
                    Vous pouvez maintenant vous connecter avec vos identifiants.
                </x-console.alert>
                <a href="{{ route('console.login') }}" class="btn-primary mt-4 w-full">Aller à la connexion</a>
            </div>

            <form x-show="!done" class="mt-6 space-y-4" @submit.prevent="submit()" novalidate>
                <fieldset class="space-y-4">
                    <legend class="text-xs font-semibold uppercase tracking-wide text-ink-400">Votre identité</legend>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="first_name" class="label">Prénom</label>
                            <input id="first_name" class="input" x-model="form.first_name" autocomplete="given-name" required>
                            <p class="field-error" x-show="errors.first_name" x-text="errors.first_name?.[0]" x-cloak></p>
                        </div>
                        <div>
                            <label for="last_name" class="label">Nom</label>
                            <input id="last_name" class="input" x-model="form.last_name" autocomplete="family-name" required>
                            <p class="field-error" x-show="errors.last_name" x-text="errors.last_name?.[0]" x-cloak></p>
                        </div>
                    </div>

                    <div>
                        <label for="email" class="label">Adresse e-mail</label>
                        <input id="email" type="email" class="input" x-model="form.email" autocomplete="email" required>
                        <p class="field-error" x-show="errors.email" x-text="errors.email?.[0]" x-cloak></p>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="password" class="label">Mot de passe</label>
                            <input id="password" type="password" class="input" x-model="form.password" autocomplete="new-password" required>
                            <p class="hint">8 caractères minimum.</p>
                            <p class="field-error" x-show="errors.password" x-text="errors.password?.[0]" x-cloak></p>
                        </div>
                        <div>
                            <label for="password_confirmation" class="label">Confirmation</label>
                            <input id="password_confirmation" type="password" class="input" x-model="form.password_confirmation" autocomplete="new-password" required>
                        </div>
                    </div>
                </fieldset>

                <fieldset class="space-y-4 border-t border-ink-100 pt-4">
                    <legend class="text-xs font-semibold uppercase tracking-wide text-ink-400">Votre entreprise</legend>

                    <div>
                        <label for="company_name" class="label">Nom de l'entreprise</label>
                        <input id="company_name" class="input" x-model="form.company_name" placeholder="Boutique Gitega" required>
                        <p class="field-error" x-show="errors.company_name" x-text="errors.company_name?.[0]" x-cloak></p>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="company_email" class="label">E-mail de facturation</label>
                            <input id="company_email" type="email" class="input" x-model="form.company_email">
                            <p class="field-error" x-show="errors.company_email" x-text="errors.company_email?.[0]" x-cloak></p>
                        </div>
                        <div>
                            <label for="default_currency" class="label">Devise par défaut</label>
                            <select id="default_currency" class="input" x-model="form.default_currency">
                                <option value="BIF">BIF — Franc burundais</option>
                                <option value="EUR">EUR — Euro</option>
                                <option value="USD">USD — Dollar américain</option>
                                <option value="KES">KES — Shilling kényan</option>
                                <option value="RWF">RWF — Franc rwandais</option>
                            </select>
                            <p class="field-error" x-show="errors.default_currency" x-text="errors.default_currency?.[0]" x-cloak></p>
                        </div>
                    </div>

                    <div>
                        <label for="country" class="label">Pays</label>
                        <input id="country" class="input" x-model="form.country" placeholder="Burundi">
                    </div>
                </fieldset>

                <x-console.alert tone="danger" x-show="message" x-cloak>
                    <span x-text="message"></span>
                </x-console.alert>

                <button type="submit" class="btn-primary w-full" :disabled="submitting">
                    <span x-text="submitting ? 'Création…' : 'Créer mon compte'"></span>
                </button>
            </form>

            <p class="mt-6 text-center text-sm text-ink-600">
                Déjà inscrit ?
                <a href="{{ route('console.login') }}" class="font-medium text-brand-700 hover:underline">Se connecter</a>
            </p>
        </div>
    </main>
</div>
@endsection

@push('scripts')
<script>
    function registerForm() {
        return {
            form: {
                first_name: '',
                last_name: '',
                email: '',
                password: '',
                password_confirmation: '',
                company_name: '',
                company_email: '',
                default_currency: 'BIF',
                country: '',
            },
            errors: {},
            message: '',
            submitting: false,
            done: false,

            async submit() {
                this.errors = {};
                this.message = '';
                this.submitting = true;

                try {
                    await window.PayHub.api.register(this.form);
                    this.done = true;
                } catch (error) {
                    this.errors = error?.errors ?? {};
                    this.message = error?.message ?? 'Inscription impossible.';
                } finally {
                    this.submitting = false;
                }
            },
        };
    }
</script>
@endpush
