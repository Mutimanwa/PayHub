<header class="sticky top-0 z-30 border-b border-ink-200 bg-white/90 backdrop-blur">
    <div class="flex h-14 items-center gap-3 px-4 sm:px-6">
        {{-- Menu mobile --}}
        <button
            type="button"
            class="btn-ghost lg:hidden"
            aria-label="Ouvrir la navigation"
            @click="$dispatch('toggle-sidebar')"
        >
            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/>
            </svg>
        </button>

        <a href="{{ route('console.dashboard') }}" class="flex items-center gap-2">
            <span class="grid h-8 w-8 place-items-center rounded-lg bg-ink-900 font-semibold text-brand-400">P</span>
            <span class="hidden text-sm font-semibold tracking-tight text-ink-900 sm:block">{{ $appName ?? 'PayHub' }}</span>
        </a>

        <span class="hidden text-xs font-medium uppercase tracking-wider text-ink-400 md:inline">
            Console marchand
        </span>

        <div class="ml-auto flex items-center gap-2">
            {{-- Sélecteur d'entreprise : pilote l'isolation tenant (X-Company-Id). --}}
            <div
                class="relative"
                x-data="{ open: false }"
                x-show="companies.length > 0"
                x-cloak
            >
                <button type="button" class="btn-secondary btn-sm max-w-[220px]" @click="open = !open" :aria-expanded="open">
                    <svg class="h-4 w-4 shrink-0 text-ink-400" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15"/>
                    </svg>
                    <span class="truncate" x-text="companyName"></span>
                    <svg class="h-4 w-4 shrink-0 text-ink-400" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5"/>
                    </svg>
                </button>

                <div
                    x-show="open"
                    x-cloak
                    x-transition.origin.top.right
                    @click.outside="open = false"
                    class="absolute right-0 mt-2 w-72 overflow-hidden rounded-xl border border-ink-200 bg-white shadow-lg"
                >
                    <p class="border-b border-ink-100 px-3 py-2 text-xs font-semibold uppercase tracking-wide text-ink-400">
                        Entreprises accessibles
                    </p>
                    <ul class="scroll-thin max-h-64 overflow-y-auto py-1">
                        <template x-for="item in companies" :key="item.id">
                            <li>
                                <button
                                    type="button"
                                    class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm hover:bg-ink-50"
                                    @click="open = false; switchCompany(item.id)"
                                >
                                    <span class="truncate" x-text="item.name"></span>
                                    <span
                                        class="badge shrink-0"
                                        :class="Number(item.id) === Number(companyId) ? 'bg-brand-100 text-brand-700' : 'bg-ink-100 text-ink-500'"
                                        x-text="item.role ?? '—'"
                                    ></span>
                                </button>
                            </li>
                        </template>
                    </ul>
                </div>
            </div>

            <span
                class="badge hidden sm:inline-flex"
                :class="window.__PAYHUB__.environment === 'production' ? 'bg-ink-900 text-white' : 'bg-amber-100 text-amber-800'"
                x-text="window.__PAYHUB__.environment"
            ></span>

            {{-- Menu utilisateur --}}
            <div class="relative" x-data="{ open: false }" x-show="user" x-cloak>
                <button type="button" class="btn-ghost gap-2" @click="open = !open" :aria-expanded="open">
                    <span class="grid h-8 w-8 place-items-center rounded-full bg-ink-900 text-xs font-semibold text-white" x-text="initials"></span>
                </button>

                <div
                    x-show="open"
                    x-cloak
                    x-transition.origin.top.right
                    @click.outside="open = false"
                    class="absolute right-0 mt-2 w-64 overflow-hidden rounded-xl border border-ink-200 bg-white shadow-lg"
                >
                    <div class="border-b border-ink-100 px-4 py-3">
                        <p class="truncate text-sm font-semibold text-ink-900" x-text="displayName"></p>
                        <p class="truncate text-xs text-ink-500" x-text="user?.email"></p>
                        <p class="mt-1 text-xs font-medium text-brand-700" x-text="roleName ?? '—'"></p>
                    </div>
                    <nav class="py-1">
                        <a href="{{ route('console.profile') }}" class="block px-4 py-2 text-sm text-ink-700 hover:bg-ink-50">
                            Mon profil
                        </a>
                        <a href="{{ $documentationUrl ?? '#' }}" target="_blank" rel="noopener" class="block px-4 py-2 text-sm text-ink-700 hover:bg-ink-50">
                            Documentation API
                        </a>
                        <button type="button" class="flex w-full items-center px-4 py-2 text-left text-sm text-rose-600 hover:bg-rose-50" @click="logout()">
                            Se déconnecter
                        </button>
                    </nav>
                </div>
            </div>
        </div>
    </div>
</header>
