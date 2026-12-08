@extends('console.layouts.base')

@section('body')
<div
    x-data="consoleStore({ route: window.__PAYHUB__.route, params: window.__PAYHUB__.params })"
    x-init="boot()"
    class="min-h-full"
>
    @include('console.partials.topbar')

    <div class="flex">
        @include('console.partials.sidebar')

        <main class="min-w-0 flex-1 px-4 pb-20 pt-6 sm:px-6 lg:px-8">
            {{-- Erreur de démarrage : l'enveloppe `{success,message,errors,request_id}` de l'API. --}}
            <x-console.alert
                x-show="bootError"
                x-cloak
                tone="danger"
                title="Session indisponible"
                class="mb-4"
            >
                <span x-text="bootError?.message ?? 'Impossible de charger votre profil.'"></span>
                <a href="{{ route('console.login') }}" class="font-semibold underline">Se reconnecter</a>
            </x-console.alert>

            {{-- Squelette de chargement initial (aucune donnée métier côté serveur). --}}
            <div x-show="!booted" x-cloak class="space-y-4">
                <div class="skeleton h-8 w-64"></div>
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="skeleton h-28"></div>
                    <div class="skeleton h-28"></div>
                    <div class="skeleton h-28"></div>
                    <div class="skeleton h-28"></div>
                </div>
                <div class="skeleton h-72 w-full"></div>
            </div>

            {{-- Le contenu est monté seulement après `boot()` : l'entreprise active et les
                 permissions sont connues, donc les pages ne peuvent pas appeler
                 `/company/null` en démarrant. --}}
            <div x-show="booted" x-cloak>
                <template x-if="booted">
                    @yield('content')
                </template>
            </div>
        </main>
    </div>

    @include('console.partials.toasts')
    @include('console.partials.confirm')
</div>
@endsection
