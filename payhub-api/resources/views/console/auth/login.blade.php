@extends('console.layouts.base')

@section('body')
<div class="flex min-h-full flex-col lg:flex-row">
    @include('console.auth.partials.aside')

    <main class="flex flex-1 items-center justify-center px-4 py-10 sm:px-8">
        <div class="w-full max-w-sm" x-data="loginForm()">
            <h1 class="text-2xl font-semibold tracking-tight text-ink-900">Connexion</h1>
            <p class="mt-1 text-sm text-ink-600">
                Accédez à la console marchande PayHub.
            </p>

            @if (request('expired'))
                <x-console.alert tone="warning" class="mt-5">
                    Votre session a expiré. Reconnectez-vous pour continuer.
                </x-console.alert>
            @endif

            <form class="mt-6 space-y-4" @submit.prevent="submit()" novalidate>
                <div>
                    <label for="email" class="label">Adresse e-mail</label>
                    <input
                        id="email"
                        type="email"
                        class="input"
                        x-model="form.email"
                        autocomplete="username"
                        required
                        :aria-invalid="Boolean(errors.email)"
                    >
                    <p class="field-error" x-show="errors.email" x-text="errors.email?.[0]" x-cloak></p>
                </div>

                <div>
                    <div class="flex items-center justify-between">
                        <label for="password" class="label">Mot de passe</label>
                        <a href="/console/mot-de-passe-oublie" class="mb-1.5 text-xs font-medium text-brand-700 hover:underline">
                            Mot de passe oublié ?
                        </a>
                    </div>
                    <input
                        id="password"
                        type="password"
                        class="input"
                        x-model="form.password"
                        autocomplete="current-password"
                        required
                        :aria-invalid="Boolean(errors.password)"
                    >
                    <p class="field-error" x-show="errors.password" x-text="errors.password?.[0]" x-cloak></p>
                </div>

                <x-console.alert tone="danger" x-show="message" x-cloak>
                    <span x-text="message"></span>
                </x-console.alert>

                <button type="submit" class="btn-primary w-full" :disabled="submitting">
                    <svg x-show="submitting" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z"/>
                    </svg>
                    <span x-text="submitting ? 'Connexion…' : 'Se connecter'"></span>
                </button>
            </form>

            <p class="mt-6 text-center text-sm text-ink-600">
                Pas encore de compte ?
                <a href="{{ route('console.register') }}" class="font-medium text-brand-700 hover:underline">Créer un compte marchand</a>
            </p>

            <p class="mt-8 text-center text-xs text-ink-400">
                En vous connectant, un jeton d'accès est conservé en mémoire de l'onglet et un
                refresh token dans la session du navigateur — aucun cookie d'authentification.
            </p>
        </div>
    </main>
</div>
@endsection

@push('scripts')
<script>
    function loginForm() {
        return {
            form: { email: '', password: '' },
            errors: {},
            message: '',
            submitting: false,

            async submit() {
                this.errors = {};
                this.message = '';
                this.submitting = true;

                try {
                    await window.PayHub.api.login(this.form.email, this.form.password);
                    window.location.assign('{{ route('console.dashboard') }}');
                } catch (error) {
                    this.errors = error?.errors ?? {};
                    this.message = error?.message ?? 'Connexion impossible.';
                } finally {
                    this.submitting = false;
                }
            },
        };
    }
</script>
@endpush
