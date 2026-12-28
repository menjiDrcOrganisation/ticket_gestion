{{-- Back-office Kimia Ticket : structure TailAdmin (sidebar noire + header collant), charte Kimia --}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0A0A0B">
    <title>@yield('title', 'Back-office') · Kimia Ticket</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('brand/kimia-icon-32.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/kimia-icon-180.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body x-data="{ sidebarOpen: false }" data-event-image-fallback="{{ asset('brand/kimia-symbole-rouge.png') }}" class="min-h-screen">
<div id="page-loader" class="page-loader" role="status" aria-live="polite" aria-label="Chargement de la page">
    <div class="page-loader-card">
        <div class="skeleton h-7 w-52"></div>
        <div class="grid gap-3 sm:grid-cols-3">
            <div class="skeleton h-24"></div>
            <div class="skeleton h-24"></div>
            <div class="skeleton h-24"></div>
        </div>
        <div class="skeleton h-10 w-full"></div>
        <div class="space-y-2">
            <div class="skeleton h-4 w-full"></div>
            <div class="skeleton h-4 w-5/6"></div>
            <div class="skeleton h-4 w-2/3"></div>
        </div>
    </div>
</div>
@php($user = auth()->user())
@if($user->canSupervise())
    @php($nDemandesEvenement = \App\Models\DemandeEvenement::where('statut', 'en_attente')->count())
    @php($nDemandesRetrait = \App\Models\Retrait::where('statut', \App\Enums\RetraitStatut::EN_ATTENTE->value)->count())
@else
    @php($nDemandesEvenement = 0)
    @php($nDemandesRetrait = 0)
@endif
<div class="flex h-screen overflow-hidden">

    {{-- ============ SIDEBAR ============ --}}
    <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
           class="fixed left-0 top-0 z-9999 flex h-screen w-72.5 flex-col overflow-y-hidden bg-kimia-noir duration-300 ease-linear lg:static lg:translate-x-0"
           @click.outside="sidebarOpen = false">
        <div class="flex items-start justify-between gap-2 px-6 pb-2 pt-6">
            <a href="{{ $user->homeRoute() }}" class="flex items-center gap-3">
                <img src="{{ asset('brand/kimia-ticket-negatif.png') }}" alt="Kimia Ticket" class="h-[110px] w-auto">
                <span class="rounded-md bg-white/10 px-2 py-1 text-[10px] font-semibold uppercase tracking-[0.14em] text-white/60">{{ $user->isSuperAdmin() ? 'Supervision' : ($user->isAdmin() ? 'Admin' : ($user->isOrganisateur() ? 'Organisateur' : 'Contrôle')) }}</span>
            </a>
            <button class="btn-icon text-white/60 hover:bg-white/10 hover:text-white lg:hidden" @click.stop="sidebarOpen = false" aria-label="Fermer le menu">
                <x-heroicon-o-x-mark class="h-5 w-5"/>
            </button>
        </div>

        <nav class="no-scrollbar flex-1 overflow-y-auto px-4 pb-6 pt-6 lg:px-6">
            @if($user->canSupervise())
                <h3 class="nav-section">Pilotage</h3>
                <x-bo.nav-link route="dashboard.admin.viewDash" icon="squares-2x2">Tableau de bord</x-bo.nav-link>
                <x-bo.nav-link route="transactions.index" match="transactions.*" icon="banknotes">Transactions</x-bo.nav-link>
                <x-bo.nav-link route="portefeulle.showMontantEvent" icon="wallet">Portefeuilles</x-bo.nav-link>

                <h3 class="nav-section">Billetterie</h3>
                <x-bo.nav-link route="evenements.index" match="evenements.*" icon="calendar-days">Événements</x-bo.nav-link>
                <x-bo.nav-link route="referentiels.index" :match="['referentiels.*', 'type_billet.*', 'typeEvenement.*']" icon="squares-2x2">Référentiels</x-bo.nav-link>

                <h3 class="nav-section">Opérations</h3>
                <x-bo.nav-link route="demandeEvenement.index" match="demandeEvenement.*" icon="inbox-arrow-down">Demandes d'événement @if($nDemandesEvenement)<span class="ml-auto rounded-full bg-kimia-red px-2 py-0.5 text-[10px] font-bold text-white">{{ $nDemandesEvenement }}</span>@endif</x-bo.nav-link>
                <x-bo.nav-link route="dmd_retrait.index" match="dmd_retrait.*" icon="arrow-down-tray">Demandes de retrait @if($nDemandesRetrait)<span class="ml-auto rounded-full bg-kimia-red px-2 py-0.5 text-[10px] font-bold text-white">{{ $nDemandesRetrait }}</span>@endif</x-bo.nav-link>
                <x-bo.nav-link route="admin.notifications.index" match="admin.notifications.*" icon="paper-airplane">Notifications</x-bo.nav-link>

                <h3 class="nav-section">Administration</h3>
                <x-bo.nav-link route="admin.organisateurs.index" match="admin.organisateurs.*" icon="user-group">Organisateurs</x-bo.nav-link>
                <x-bo.nav-link route="user.index" icon="users">Comptes</x-bo.nav-link>
                @can('manage-payment-gateways')
                    <x-bo.nav-link route="admin.paiement.index" icon="credit-card">Paiement</x-bo.nav-link>
                @endcan
                @can('view-audit-logs')
                    <x-bo.nav-link route="admin.audit.index" icon="shield-check">Journal d'audit</x-bo.nav-link>
                @endcan
            @elseif($user->isOrganisateur())
                <h3 class="nav-section">Mon activité</h3>
                <x-bo.nav-link route="dashboard_orginasateur.show" icon="squares-2x2">Tableau de bord</x-bo.nav-link>
                <x-bo.nav-link route="event_scanner.index" icon="calendar-days">Mes événements</x-bo.nav-link>
                <x-bo.nav-link route="billet.all" icon="ticket">Ventes & billets</x-bo.nav-link>
                <x-bo.nav-link route="retrait.index" icon="wallet">Retraits</x-bo.nav-link>
                <h3 class="nav-section">Jour J</h3>
                <x-bo.nav-link route="controleurs.index" match="controleurs.*" icon="identification">Mes contrôleurs</x-bo.nav-link>
                <x-bo.nav-link route="scanneur.showScanner" icon="qr-code">Scanner</x-bo.nav-link>
                <x-bo.nav-link route="scanneur.historique" icon="clock">Historique des entrées</x-bo.nav-link>
            @else
                <h3 class="nav-section">Contrôle</h3>
                <x-bo.nav-link route="scanneur.showScanner" icon="qr-code">Scanner</x-bo.nav-link>
                <x-bo.nav-link route="scanneur.historique" icon="clock">Historique</x-bo.nav-link>
            @endif
        </nav>

        <div class="border-t border-white/10 px-6 py-4 text-xs text-white/40">
            <span class="font-display font-extrabold tracking-wide text-white/80">SCANNE. ENTRE. <span class="text-kimia-red">VIBRE.</span></span>
        </div>
    </aside>

    <div x-show="sidebarOpen" x-transition.opacity class="fixed inset-0 z-999 bg-kimia-noir/50 lg:hidden" x-cloak></div>

    {{-- ============ CONTENU ============ --}}
    <div class="relative flex flex-1 flex-col overflow-y-auto overflow-x-hidden">
        <header class="sticky top-0 z-999 flex w-full border-b border-line bg-white/90 backdrop-blur">
            <div class="flex flex-grow items-center justify-between gap-4 px-4 py-3.5 md:px-6 2xl:px-10">
                <div class="flex items-center gap-3">
                    <button class="btn-icon border border-line lg:hidden" @click.stop="sidebarOpen = !sidebarOpen" aria-label="Ouvrir le menu">
                        <x-heroicon-o-bars-3 class="h-5 w-5"/>
                    </button>
                    <img src="{{ asset('brand/kimia-symbole-rouge.png') }}" alt="" class="h-7 w-auto lg:hidden">
                    <div class="hidden sm:block">
                        <div class="text-xs text-ink-muted">@yield('breadcrumb', 'Kimia Ticket')</div>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    @if($user->isSuperAdmin())
                        <span class="badge-dark hidden sm:inline-flex">Lecture seule</span>
                    @elseif(! $user->isScanneur())
                        <a href="{{ route('scanneur.showScanner') }}" class="btn-outline btn-sm hidden sm:inline-flex">
                            <x-heroicon-o-qr-code class="h-4 w-4"/> Scanner
                        </a>
                    @endif
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                        <button @click="open = !open" class="flex items-center gap-3 rounded-xl px-2 py-1.5 hover:bg-surface-raised">
                            <span class="hidden text-right lg:block">
                                <span class="block text-sm font-semibold text-ink">{{ $user->name }}</span>
                                <span class="block text-xs text-ink-muted">{{ $user->roleLabel() }}</span>
                            </span>
                            <span class="flex h-10 w-10 items-center justify-center rounded-full bg-kimia-noir font-display text-sm font-semibold text-white">
                                {{ \Illuminate\Support\Str::of($user->name)->explode(' ')->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('') }}
                            </span>
                            <x-heroicon-m-chevron-down class="hidden h-4 w-4 text-ink-muted sm:block"/>
                        </button>
                        <div x-show="open" x-transition x-cloak class="absolute right-0 mt-2 w-60 rounded-2xl border border-line bg-white p-2 shadow-pop">
                            <div class="border-b border-line px-3 pb-3 pt-1">
                                <div class="truncate text-sm font-semibold">{{ $user->name }}</div>
                                <div class="truncate text-xs text-ink-muted">{{ $user->email }}</div>
                            </div>
                            <a href="{{ route('profile.edit') }}" class="mt-1 flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm hover:bg-surface-raised">
                                <x-heroicon-o-user-circle class="h-5 w-5 text-ink-muted"/> Mon profil
                            </a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-kimia-text hover:bg-kimia-soft">
                                    <x-heroicon-o-arrow-right-on-rectangle class="h-5 w-5"/> Se déconnecter
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full max-w-screen-2xl p-4 md:p-6 2xl:p-10">
            <x-bo.flash />
            @yield('content')
        </main>
    </div>
</div>
@stack('scripts')
</body>
</html>
