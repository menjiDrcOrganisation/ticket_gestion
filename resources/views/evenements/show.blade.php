@extends('layouts.backoffice')
@section('title', $evenement->nom)
@section('breadcrumb', 'Billetterie · Événements · Fiche')
@php
    use App\Enums\Devise;
    $ressource = $evenement->ressource->sortByDesc('id')->first();
    $affiche = $ressource?->photo_affiche;
@endphp
@section('content')
<div class="mb-6 overflow-hidden rounded-2xl border border-line bg-kimia-noir text-white">
    <div class="flex flex-col gap-6 p-6 md:flex-row md:items-center">
        @if($affiche)
            <img src="{{ $evenement->afficheUrl() }}" data-event-image alt="{{ $evenement->nom }}" class="h-28 w-28 shrink-0 rounded-2xl object-cover">
        @else
            <img src="{{ asset('brand/kimia-symbole-rouge.png') }}" data-event-image alt="{{ $evenement->nom }}" class="h-28 w-28 shrink-0 rounded-2xl object-cover bg-white p-6">
        @endif
        <div class="min-w-0 flex-1">
            <a href="{{ route('evenements.index') }}" class="mb-2 inline-flex items-center gap-1.5 text-sm text-white/50 hover:text-white"><x-heroicon-o-arrow-left class="h-4 w-4"/> Événements</a>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="font-display text-2xl font-bold md:text-3xl">{{ $evenement->nom }}</h1>
                <x-bo.status :value="$evenement->statut"/>
            </div>
            <p class="mt-2 text-sm text-white/60">
                {{ ucfirst($evenement->date_debut?->translatedFormat('l j F Y')) }} · {{ substr((string) $evenement->heure_debut, 0, 5) }}–{{ substr((string) $evenement->heure_fin, 0, 5) }}
                · {{ $evenement->salle }}, {{ $evenement->adresse }}
            </p>
            @if($evenement->statut_motif)<p class="mt-1 text-xs text-white/40">Motif du dernier changement : {{ $evenement->statut_motif }} ({{ $evenement->statut_change_at?->diffForHumans() }})</p>@endif
        </div>
        <div class="flex flex-col gap-2 md:items-end [&_.btn-outline]:border-white/20 [&_.btn-outline]:bg-white/5 [&_.btn-outline]:text-white [&_.btn-outline:hover]:bg-white/10">
            <x-bo.event-status-actions :evenement="$evenement"/>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('evenements.rapport-pdf', $evenement) }}" class="btn-outline btn-sm" target="_blank">
                    <x-heroicon-o-document-arrow-down class="h-4 w-4"/> Rapport PDF
                </a>
                @can('update', $evenement)
                    <button class="btn-outline btn-sm" @click="$dispatch('open-modal', 'edit-event')"><x-heroicon-o-pencil-square class="h-4 w-4"/> Modifier</button>
                @endcan
                @if($evenement->statut->isPublic())
                    <a href="{{ config('kimia.achat_url') . '/' . $evenement->url_evenement }}" target="_blank" rel="noopener" class="btn-outline btn-sm"><x-heroicon-o-arrow-top-right-on-square class="h-4 w-4"/> Page de vente</a>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-bo.stat label="Billets vendus" :value="$stats['billetsVendus'] . ' / ' . $stats['placesInitiales']" icon="ticket" :hint="$stats['tauxRemplissage'] . ' % de remplissage'"/>
    <x-bo.stat label="Encaissé CDF" :value="Devise::CDF->format($stats['caCDF'])" icon="banknotes"/>
    <x-bo.stat label="Encaissé USD" :value="Devise::USD->format($stats['caUSD'])" icon="currency-dollar"/>
    <x-bo.stat label="Entrées scannées" :value="$stats['entreesScannees']" icon="qr-code" :hint="$stats['tauxPresence'] . ' % de présence · ' . $scansRefuses . ' refus'"/>
</div>

<div class="mt-6 grid gap-6 xl:grid-cols-3">
    <div class="space-y-6 xl:col-span-2">
        {{-- Catégories de billets --}}
        <form method="POST" action="{{ route('evenements.tarifs', $evenement) }}" class="card">
            @csrf @method('PUT')
            <fieldset @disabled(auth()->user()->cannot('update', $evenement))>
            <div class="card-header">
                <div><h2 class="card-title">Catégories de billets</h2><p class="text-xs text-ink-muted">Le prix est verrouillé dès la première vente. Le stock ne descend pas sous les places vendues.</p></div>
                @can('update', $evenement)<button class="btn-dark btn-sm">Enregistrer</button>@endcan
            </div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>N° catégorie</th><th>Catégorie</th><th>Prix</th><th>Mises en vente</th><th>Vendues / réservées</th><th>Restantes</th></tr></thead>
                    <tbody>
                    @foreach($evenement->tarifs as $t)
                        <tr>
                            <td class="font-mono text-ink-muted">{{ $t->type_billet_id }}</td>
                            <td class="font-semibold">{{ $t->typeBillet?->nom_type }} @unless($t->typeBillet?->actif)<span class="badge-muted ml-1">Révoquée</span>@endunless</td>
                            <td class="w-40">
                                <div class="flex items-center gap-1.5">
                                    <input type="number" step="0.01" min="1" name="tarifs[{{ $t->id }}][prix_unitaire]" value="{{ old("tarifs.$t->id.prix_unitaire", (float) $t->prix_unitaire) }}" @readonly($t->vendus() > 0) class="input w-28 py-1.5 {{ $t->vendus() > 0 ? 'bg-surface-raised text-ink-muted' : '' }}">
                                    <span class="text-xs text-ink-muted">{{ $t->devise === 'USD' ? '$' : 'FC' }}</span>
                                </div>
                            </td>
                            <td class="w-36"><input type="number" min="{{ $t->vendus() }}" name="tarifs[{{ $t->id }}][quantite_initiale]" value="{{ old("tarifs.$t->id.quantite_initiale", $t->quantite_initiale ?? $t->nombre_billet) }}" class="input w-28 py-1.5"></td>
                            <td>{{ $t->vendus() }}</td>
                            <td>
                                <span @class(['font-semibold', 'text-kimia-text' => $t->nombre_billet === 0, 'text-warning' => $t->nombre_billet > 0 && $t->nombre_billet <= 0.1 * ($t->quantite_initiale ?: 1)])>{{ $t->nombre_billet }}</span>
                                @if($t->nombre_billet === 0)<span class="badge-danger ml-1">Épuisé</span>@endif
                            </td>
                        </tr>
                    @endforeach
                    @can('update', $evenement)
                    <tr class="bg-surface-raised/40">
                        <td class="text-ink-muted">—</td>
                        <td><select name="nouveau[type_billet_id]" class="input min-w-[190px] py-1.5"><option value="">+ Ajouter une catégorie</option>
                            @foreach($typeBillets->whereNotIn('id', $evenement->tarifs->pluck('type_billet_id')) as $tb)<option value="{{ $tb->id }}">N° {{ $tb->id }} · {{ $tb->nom_type }}</option>@endforeach</select></td>
                        <td><div class="flex gap-1.5"><input type="number" min="1" step="0.01" name="nouveau[prix_unitaire]" placeholder="Prix" class="input w-24 py-1.5">
                            <select name="nouveau[devise]" class="input w-20 py-1.5"><option>CDF</option><option>USD</option></select></div></td>
                        <td><input type="number" min="1" name="nouveau[quantite]" placeholder="Places" class="input w-28 py-1.5"></td>
                        <td colspan="2" class="text-xs text-ink-muted">Nouvelle catégorie</td>
                    </tr>
                    @endcan
                    </tbody>
                </table>
            </div>
            </fieldset>
        </form>

        <div class="card">
            <div class="card-header"><h2 class="card-title">Ventes sur 14 jours</h2></div>
            <div class="card-body"><div class="h-56"><canvas id="eventChart"></canvas></div></div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="card-title">Dernières commandes</h2><a href="{{ route('transactions.index', ['evenement_id' => $evenement->id]) }}" class="text-sm font-medium text-kimia-text hover:underline">Toutes</a></div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>N°</th><th>Référence</th><th>Client</th><th>Billets</th><th>Montant</th><th>Statut</th></tr></thead>
                    <tbody>
                    @forelse($transactions as $tx)
                        <tr>
                            <td class="text-ink-muted">{{ $loop->iteration }}</td>
                            <td><a href="{{ route('transactions.show', $tx) }}" class="font-mono text-xs font-semibold hover:text-kimia-text">{{ $tx->reference }}</a><div class="text-xs text-ink-muted">{{ $tx->created_at->format('d/m H:i') }}</div></td>
                            <td>{{ $tx->nom_complet_client }}<div class="text-xs text-ink-muted">{{ $tx->numero_telephone }}</div></td>
                            <td>{{ $tx->nombre_billet }} × {{ $tx->typeBillet?->nom_type }}</td>
                            <td class="whitespace-nowrap font-semibold">{{ $tx->montantFormate() }}</td>
                            <td><x-bo.status :value="$tx->statut"/></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-bo.empty title="Aucune commande" icon="banknotes"/></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="space-y-6">
        <div class="card">
            <div class="card-header"><h2 class="card-title">Accès</h2></div>
            <div class="card-body space-y-4 text-sm">
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wider text-ink-muted">Organisateur</div>
                    @if($evenement->estAttribue())
                        <div class="mt-1 font-semibold">{{ $evenement->organisateur?->user?->name }}</div>
                        <div class="text-ink-muted">{{ $evenement->organisateur?->user?->email }} · {{ $evenement->organisateur?->telephone }}</div>
                        <div class="text-xs text-ink-muted">Attribué {{ $evenement->organisateur_attribue_le?->diffForHumans() }}</div>
                    @else
                        <div class="mt-1 rounded-xl bg-kimia-soft p-3 text-kimia-pressed"><span class="font-semibold">Non attribué.</span> La vente ne peut pas ouvrir tant qu'aucun organisateur n'est désigné.</div>
                    @endif
                    @can('assign', $evenement)
                        <button type="button" class="btn-outline btn-sm mt-2 w-full" @click="$dispatch('open-modal', 'attribuer')"><x-heroicon-o-user-group class="h-4 w-4"/> {{ $evenement->estAttribue() ? 'Changer d\'organisateur' : 'Attribuer à un organisateur' }}</button>
                    @endcan
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wider text-ink-muted">Compte contrôleur</div>
                    <div class="mt-1 break-all font-mono text-xs">{{ $evenement->scanneur?->user?->email ?? 'Aucun' }}</div>
                </div>
                <div class="rounded-xl bg-surface-raised p-3">
                    @if($evenement->mail_sent_at)
                        <div class="flex items-center gap-2 text-success"><x-heroicon-o-check-circle class="h-4 w-4"/> Accès envoyés {{ $evenement->mail_sent_at->diffForHumans() }}</div>
                    @else
                        <div class="flex items-center gap-2 text-kimia-text"><x-heroicon-o-exclamation-triangle class="h-4 w-4"/> Accès non envoyés</div>
                    @endif
                    <div class="mt-0.5 text-xs text-ink-muted">{{ (int) $evenement->mail_send_attempts }} tentative(s)</div>
                </div>
                @if($evenement->estAttribue() && auth()->user()->can('gerer'))
                <form method="POST" action="{{ route('evenements.resendMail', $evenement) }}" data-confirm="Renvoyer les accès ? Le mot de passe du contrôleur sera régénéré.">
                    @csrf
                    <button class="btn-outline w-full"><x-heroicon-o-envelope class="h-4 w-4"/> Renvoyer les accès</button>
                </form>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="card-title">Derniers passages</h2><a href="{{ route('scanneur.historique', ['event_id' => $evenement->id]) }}" class="text-xs font-medium text-kimia-text">Historique</a></div>
            <div class="divide-y divide-line">
                @forelse($scans as $s)
                    <div class="flex items-center gap-3 px-5 py-2.5 text-sm">
                        @if($s->resultat === 'accepte')<x-heroicon-o-check-circle class="h-5 w-5 shrink-0 text-success"/>@else<x-heroicon-o-x-circle class="h-5 w-5 shrink-0 text-kimia-text"/>@endif
                        <div class="min-w-0 flex-1"><div class="truncate font-medium">{{ $s->billet?->nom_auteur ?? $s->code_scanne }}</div>
                            <div class="truncate text-xs text-ink-muted">{{ $s->resultat === 'accepte' ? $s->quantite . ' entrée(s)' : str_replace('_', ' ', $s->motif) }} · {{ $s->user?->name }}</div></div>
                        <span class="shrink-0 text-xs text-ink-muted">{{ $s->created_at->format('H:i') }}</span>
                    </div>
                @empty
                    <p class="px-5 py-4 text-sm text-ink-muted">Aucun scan pour l'instant.</p>
                @endforelse
            </div>
        </div>

        @can('delete', $evenement)
            <div class="card border-kimia-action/20">
                <div class="card-body">
                    <p class="text-sm text-ink-muted">Aucune vente enregistrée : l'événement peut être supprimé.</p>
                    <form method="POST" action="{{ route('evenements.destroy', $evenement) }}" class="mt-3" data-confirm="Supprimer cet événement ?">
                        @csrf @method('DELETE')
                        <button class="btn-danger w-full"><x-heroicon-o-trash class="h-4 w-4"/> Supprimer</button>
                    </form>
                </div>
            </div>
        @endcan
    </div>
</div>

@can('assign', $evenement)
<x-bo.modal name="attribuer" :title="$evenement->estAttribue() ? 'Changer d\'organisateur' : 'Attribuer l\'événement'" :show="$errors->hasAny(['organisateur_id', 'email_organisateur', 'nom_organisateur'])">
    <form method="POST" action="{{ route('evenements.attribuer', $evenement) }}" class="space-y-4" x-data="{ mode: @js(old('organisateur_mode', 'existant')) }">
        @csrf @method('PUT')
        <input type="hidden" name="organisateur_mode" :value="mode">
        <div class="grid grid-cols-2 rounded-xl bg-surface-raised p-1 text-sm font-medium">
            <button type="button" class="rounded-lg py-2" :class="mode === 'existant' ? 'bg-white shadow-card' : 'text-ink-muted'" @click="mode = 'existant'">Organisateur existant</button>
            <button type="button" class="rounded-lg py-2" :class="mode === 'nouveau' ? 'bg-white shadow-card' : 'text-ink-muted'" @click="mode = 'nouveau'">Nouvel organisateur</button>
        </div>
        <div x-show="mode === 'existant'">
            <x-bo.select name="organisateur_id" label="Organisateur" placeholder="— Choisir —" :value="$evenement->organisateur_id"
                :options="$organisateurs->mapWithKeys(fn ($o) => [$o->id => $o->user?->name . ' · ' . $o->user?->email])"/>
        </div>
        <div x-show="mode === 'nouveau'" x-cloak class="space-y-4">
            <x-bo.field name="nom_organisateur" label="Nom"/>
            <x-bo.field name="email_organisateur" type="email" label="Email"/>
            <x-bo.field name="telephone" label="Téléphone" placeholder="+243…"/>
        </div>
        <p class="text-xs text-ink-muted">L'organisateur reçoit ses accès et ceux du contrôleur par email. Un événement qui a déjà encaissé des ventes ne peut plus changer d'organisateur.</p>
        <div class="flex justify-end gap-2"><button type="button" class="btn-outline" @click="$dispatch('close-modal', 'attribuer')">Annuler</button><button class="btn-primary">Confirmer</button></div>
    </form>
</x-bo.modal>
@endcan

@can('update', $evenement)
<x-bo.modal name="edit-event" title="Modifier l'événement" max-width="max-w-2xl" :show="request()->boolean('edit') || $errors->hasAny(['nom', 'date_debut', 'date_fin', 'adresse', 'salle'])">
    <form method="POST" action="{{ route('evenements.update', $evenement) }}" enctype="multipart/form-data" class="grid gap-4 sm:grid-cols-2">
        @csrf @method('PUT')
        <x-bo.field name="nom" label="Nom" :value="$evenement->nom" class="sm:col-span-2" required/>
        <x-bo.select name="type_evenement_id" label="Type" :options="$typeEvenements->pluck('nom_type', 'id')" :value="$evenement->type_evenement_id" placeholder="—"/>
        <x-bo.field name="salle" label="Salle" :value="$evenement->salle" required/>
        <x-bo.field name="adresse" label="Adresse" :value="$evenement->adresse" class="sm:col-span-2" required/>
        <x-bo.field name="date_debut" type="date" label="Date de début" :value="$evenement->date_debut?->toDateString()" required/>
        <x-bo.field name="date_fin" type="date" label="Date de fin" :value="$evenement->date_fin?->toDateString()" required/>
        <x-bo.field name="heure_debut" type="time" label="Heure d'ouverture" :value="substr((string) $evenement->heure_debut, 0, 5)" required/>
        <x-bo.field name="heure_fin" type="time" label="Heure de fin" :value="substr((string) $evenement->heure_fin, 0, 5)" required/>
        <x-bo.field name="nom_artiste" label="Artiste" :value="$ressource?->nom_artiste"/>
        <x-bo.field name="acroche" label="Accroche" :value="$ressource?->phrase_accroche"/>
        <x-bo.field name="a_propos" type="textarea" label="À propos" :value="$ressource?->a_propos" class="sm:col-span-2"/>
        <x-app-file-input name="photo_affiche" label="Remplacer l'affiche" :preview="$evenement->afficheUrl()" class="sm:col-span-2"/>
        <div class="flex justify-end gap-2 sm:col-span-2">
            <button type="button" class="btn-outline" @click="$dispatch('close-modal', 'edit-event')">Annuler</button>
            <button class="btn-primary">Enregistrer</button>
        </div>
    </form>
</x-bo.modal>
@endcan
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const d = @json($stats['chart']);
    new Chart(document.getElementById('eventChart'), {
        type: 'bar',
        data: { labels: d.labels, datasets: [{ data: d.billets, backgroundColor: KIMIA_COLORS.action, borderRadius: 6, maxBarThickness: 26 }] },
        options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { grid: { display: false } }, y: { beginAtZero: true, ticks: { precision: 0 } } } },
    });
});
</script>
@endpush
