@extends('console.layouts.base')

@section('body')
<div class="flex min-h-full flex-col lg:flex-row">
    @include('console.auth.partials.aside')

    <main class="flex flex-1 items-center justify-center px-4 py-10 sm:px-8">
        <div class="w-full max-w-sm" x-data="forgotForm()">
            <a href="{{ route('console.login') }}" class="btn-ghost btn-sm mb-4 -ml-2">
                <x-console.icon name="chevron-left" class="h-4 w-4" />
                Connexion
            </a>

            <h1 class="text-2xl font-semibold tracking-tight text-ink-900">Mot de passe oublié</h1>
            <p class="mt-1 text-sm text-ink-600">
                Indiquez votre adresse e-mail : si un compte existe, un lien de réinitialisation est envoyé.
            </p>

            <div x-show="sent" x-cloak class="mt-6">
                <x-console.alert tone="info" title="Demande enregistrée">
                    <span x-text="confirmation"></span>
                </x-console.alert>
            </div>

            <form x-show="!sent" class="mt-6 space-y-4" @submit.prevent="submit()" novalidate>
                <div>
                    <label for="email" class="label">Adresse e-mail</label>
                    <input id="email" type="email" class="input" x-model="email" autocomplete="email" required>
                    <p class="field-error" x-show="errors.email" x-text="errors.email?.[0]" x-cloak></p>
                </div>

                <x-console.alert tone="danger" x-show="message" x-cloak>
                    <span x-text="message"></span>
                </x-console.alert>

                <button type="submit" class="btn-primary w-full" :disabled="submitting">
                    <span x-text="submitting ? 'Envoi…' : 'Envoyer le lien'"></span>
                </button>
            </form>

            <p class="mt-6 text-xs text-ink-500">
                En environnement local, la réponse API contient `data.reset_token` : utilisez-le sur
                <span class="font-mono">POST /api/v1/auth/password/reset</span> pour terminer la procédure.
            </p>
        </div>
    </main>
</div>
@endsection

@push('scripts')
<script>
    function forgotForm() {
        return {
            email: '',
            errors: {},
            message: '',
            confirmation: '',
            submitting: false,
            sent: false,

            async submit() {
                this.errors = {};
                this.message = '';
                this.submitting = true;

                try {
                    const payload = await window.PayHub.api.forgotPassword(this.email);
                    this.confirmation = payload?.message ?? 'Si cette adresse existe, un lien a été envoyé.';
                    this.sent = true;
                } catch (error) {
                    this.errors = error?.errors ?? {};
                    this.message = error?.message ?? 'Demande impossible.';
                } finally {
                    this.submitting = false;
                }
            },
        };
    }
</script>
@endpush
