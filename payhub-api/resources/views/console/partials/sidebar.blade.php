@php
    /**
     * Navigation de la console.
     * `permission` : permission requise pour afficher l'entrée (null = toujours visible).
     * `any` : au moins une des permissions listées.
     */
    $groups = [
        'Pilotage' => [
            ['label' => 'Tableau de bord', 'route' => 'console.dashboard', 'icon' => 'grid', 'permission' => 'view_dashboard'],
        ],
        'Encaissement' => [
            ['label' => 'Paiements', 'route' => 'console.payments', 'icon' => 'card', 'permission' => 'view_payments'],
            ['label' => 'Remboursements', 'route' => 'console.refunds', 'icon' => 'undo', 'permission' => 'view_payments'],
            ['label' => 'Abonnements', 'route' => 'console.subscriptions', 'icon' => 'repeat', 'permission' => 'view_payments'],
        ],
        'Finance' => [
            ['label' => 'Portefeuille', 'route' => 'console.wallet', 'icon' => 'wallet', 'permission' => 'view_payments'],
            ['label' => 'Grand livre', 'route' => 'console.ledger', 'icon' => 'book', 'permission' => 'view_payments'],
            ['label' => 'Rapports', 'route' => 'console.reports', 'icon' => 'chart', 'permission' => 'view_reports'],
        ],
        'Développement' => [
            ['label' => 'Clés API', 'route' => 'console.api-keys', 'icon' => 'key', 'permission' => 'view_api_keys'],
            ['label' => 'Webhooks', 'route' => 'console.webhooks', 'icon' => 'signal', 'permission' => 'view_webhooks'],
            ['label' => 'Fournisseurs & frais', 'route' => 'console.providers', 'icon' => 'plug', 'permission' => 'view_providers'],
        ],
        'Organisation' => [
            ['label' => 'Équipe & rôles', 'route' => 'console.team', 'icon' => 'users', 'permission' => 'view_users'],
            ['label' => 'Notifications', 'route' => 'console.notifications', 'icon' => 'bell', 'permission' => 'view_notifications'],
            ['label' => 'Journal d\'audit', 'route' => 'console.audit', 'icon' => 'shield', 'permission' => 'view_audit_logs'],
            ['label' => 'Paramètres', 'route' => 'console.settings', 'icon' => 'cog', 'permission' => 'view_companies'],
        ],
    ];
@endphp

{{-- Voile mobile --}}
<div
    x-data="{ open: false }"
    @toggle-sidebar.window="open = !open"
    x-show="open"
    x-cloak
    @click="open = false"
    class="fixed inset-0 z-30 bg-ink-950/50 lg:hidden"
></div>

<aside
    x-data="{ open: false }"
    @toggle-sidebar.window="open = !open"
    :class="open ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
    class="fixed inset-y-0 left-0 z-40 flex w-64 flex-col bg-ink-900 transition-transform duration-200 lg:sticky lg:top-14 lg:h-[calc(100vh-3.5rem)] lg:translate-x-0"
>
    <div class="flex h-14 items-center justify-between px-4 lg:hidden">
        <span class="text-sm font-semibold text-white">Navigation</span>
        <button type="button" class="text-ink-300 hover:text-white" @click="open = false" aria-label="Fermer la navigation">
            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/>
            </svg>
        </button>
    </div>

    <nav class="scroll-thin flex-1 space-y-6 overflow-y-auto px-3 py-4">
        @foreach ($groups as $groupLabel => $items)
            <div>
                <p class="px-3 pb-2 text-[11px] font-semibold uppercase tracking-widest text-ink-500">{{ $groupLabel }}</p>
                <ul class="space-y-0.5">
                    @foreach ($items as $item)
                        <li x-show="can('{{ $item['permission'] }}')" x-cloak>
                            <a
                                href="{{ route($item['route']) }}"
                                class="nav-link"
                                :class="{ 'nav-link-active': isRouteIn('{{ $item['route'] }}') }"
                            >
                                <x-console.icon :name="$item['icon']" class="h-4 w-4 shrink-0" />
                                <span class="truncate">{{ $item['label'] }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </nav>

    <div class="border-t border-white/10 p-3">
        <a href="{{ $documentationUrl ?? '#' }}" target="_blank" rel="noopener" class="nav-link text-xs">
            <x-console.icon name="external" class="h-4 w-4 shrink-0" />
            Documentation & OpenAPI
        </a>
        <p class="px-3 pt-2 text-[11px] text-ink-500">
            API v1 · <span x-text="companyName"></span>
        </p>
    </div>
</aside>
