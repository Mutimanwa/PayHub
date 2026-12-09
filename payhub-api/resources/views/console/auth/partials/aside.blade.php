{{-- Panneau de présentation commun aux écrans d'authentification. --}}
<aside class="relative hidden overflow-hidden bg-ink-900 px-10 py-12 text-white lg:flex lg:w-[42%] lg:flex-col lg:justify-between">
    <div class="pointer-events-none absolute -right-24 -top-24 h-72 w-72 rounded-full bg-brand-500/20 blur-3xl"></div>
    <div class="pointer-events-none absolute -bottom-32 -left-16 h-80 w-80 rounded-full bg-sky-500/10 blur-3xl"></div>

    <div class="relative">
        <a href="{{ route('console.login') }}" class="flex items-center gap-2.5">
            <span class="grid h-10 w-10 place-items-center rounded-xl bg-brand-500 text-lg font-bold text-ink-950">P</span>
            <span class="text-lg font-semibold tracking-tight">{{ $appName ?? 'PayHub' }}</span>
        </a>

        <h2 class="mt-12 max-w-sm text-3xl font-semibold leading-tight tracking-tight">
            Encaissez, réconciliez et pilotez vos paiements depuis une seule console.
        </h2>

        <ul class="mt-8 space-y-4 text-sm text-ink-200">
            <li class="flex gap-3">
                <x-console.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-brand-400" />
                <span>Paiements Mobile Money et carte, sandbox et production strictement séparés.</span>
            </li>
            <li class="flex gap-3">
                <x-console.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-brand-400" />
                <span>Portefeuille et grand livre en partie double : chaque mouvement est traçable.</span>
            </li>
            <li class="flex gap-3">
                <x-console.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-brand-400" />
                <span>Webhooks signés, clés API révocables et journal d'audit par entreprise.</span>
            </li>
        </ul>
    </div>

    <div class="relative mt-10 rounded-xl border border-white/10 bg-white/5 p-4 text-xs text-ink-300">
        <p class="font-semibold text-white">Environnement</p>
        <p class="mt-1">
            Les écrans ci-contre interrogent l'API v1 en Bearer token. Aucune donnée de paiement
            n'est rendue côté serveur.
        </p>
    </div>
</aside>
