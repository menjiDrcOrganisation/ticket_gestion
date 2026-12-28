@extends('layouts.backoffice')
@section('title', 'Créer un événement')
@section('breadcrumb', 'Billetterie · Événements · Création')
@section('content')
<x-bo.page-header title="Créer un événement" subtitle="Les accès organisateur et contrôleur sont envoyés automatiquement par email." :back="route('evenements.index')"/>

<form method="POST" action="{{ route('evenements.web.store') }}" enctype="multipart/form-data"
      x-data="eventForm(@js(old('organisateur_mode', old('organisateur_id') ? 'existant' : 'nouveau')))" class="grid gap-6 xl:grid-cols-3">
    @csrf
    <div class="space-y-6 xl:col-span-2">
        <section class="card">
            <div class="card-header"><h2 class="card-title">1 · L'événement</h2></div>
            <div class="card-body grid gap-4 sm:grid-cols-2">
                <x-bo.field name="nom_evenement" label="Nom de l'événement" class="sm:col-span-2" :value="request('nom')" required placeholder="Ex. : Concert live à Kinshasa"/>
                <div>
                    <x-bo.select name="type_evenement_id" label="Type d'événement" :options="$typeEvenements->pluck('nom_type', 'id')" :value="$typeEvenementId" placeholder="— Choisir —" x-model="typeId"/>
                    <button type="button" class="mt-1.5 text-xs font-medium text-kimia-text" @click="typeId = ''; newType = !newType" x-text="newType ? 'Choisir un type existant' : '+ Nouveau type'"></button>
                </div>
                <div x-show="newType" x-cloak><x-bo.field name="type_evenement_nom" label="Nouveau type" :value="$typeEvenementNom" placeholder="Ex. : Stand-up"/></div>
                <x-bo.field name="date_debut" type="date" label="Date de début" required :min="now()->toDateString()"/>
                <x-bo.field name="date_fin" type="date" label="Date de fin" required/>
                <x-bo.field name="heure_debut" type="time" label="Heure d'ouverture" required/>
                <x-bo.field name="heure_fin" type="time" label="Heure de fin" required/>
                <x-bo.field name="salle" label="Salle" required placeholder="Ex. : Salle des Fêtes"/>
                <x-bo.field name="adresse" label="Adresse" required placeholder="Ex. : Bd du 30 Juin, Gombe"/>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <div><h2 class="card-title">2 · Catégories de billets</h2><p class="text-xs text-ink-muted">Activez les catégories en vente, avec leur stock et leur prix.</p></div>
                <button type="button" class="btn-outline btn-sm" @click="$dispatch('open-modal', 'new-type-billet')"><x-heroicon-o-plus class="h-4 w-4"/> Nouvelle catégorie</button>
            </div>
            <div class="card-body space-y-3">
                <template x-for="t in types" :key="t.id">
                    <div class="rounded-xl border p-4 transition" :class="t.active ? 'border-kimia-action/40 bg-kimia-soft/40' : 'border-line'">
                        <label class="flex cursor-pointer items-center gap-3">
                            <input type="checkbox" x-model="t.active" class="h-5 w-5 rounded border-line text-kimia-action focus:ring-kimia-action/30">
                            <span><span class="mr-2 font-mono text-xs text-ink-muted" x-text="`N° ${t.id}`"></span><span class="font-display font-semibold" x-text="t.nom"></span></span>
                        </label>
                        <div x-show="t.active" x-cloak class="mt-3 grid gap-3 sm:grid-cols-3">
                            <input type="hidden" name="ticket_type_id[]" :value="t.id" :disabled="!t.active">
                            <div><label class="label">Places</label><input type="number" min="1" class="input" :name="`quantite[${t.id}]`" x-model="t.quantite" :disabled="!t.active" :required="t.active"></div>
                            <div><label class="label">Prix unitaire</label><input type="number" min="1" step="0.01" class="input" :name="`prix[${t.id}]`" x-model="t.prix" :disabled="!t.active" :required="t.active"></div>
                            <div><label class="label">Devise</label>
                                <select class="input" :name="`devise[${t.id}]`" x-model="t.devise" :disabled="!t.active"><option value="CDF">CDF (FC)</option><option value="USD">USD ($)</option></select></div>
                        </div>
                    </div>
                </template>
                @error('ticket_type_id')<p class="error">{{ $message }}</p>@enderror
                <p class="text-sm text-ink-muted" x-show="activeCount === 0">Aucune catégorie active.</p>
                <p class="text-sm" x-show="activeCount > 0" x-cloak><span class="font-semibold" x-text="totalPlaces"></span> places mises en vente.</p>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h2 class="card-title">3 · Artiste & affiche</h2></div>
            <div class="card-body grid gap-4 sm:grid-cols-2">
                <x-bo.field name="nom_artiste" label="Artiste / tête d'affiche" required/>
                <x-bo.field name="acroche" label="Phrase d'accroche" required placeholder="Une soirée inoubliable…"/>
                <x-bo.field name="a_propos" type="textarea" label="À propos" class="sm:col-span-2" required/>
                <x-app-file-input name="photo_affiche" label="Affiche" required class="sm:col-span-2"/>
            </div>
        </section>
    </div>

    <div class="space-y-6">
        <section class="card">
            <div class="card-header"><h2 class="card-title">4 · Organisateur</h2></div>
            <div class="card-body space-y-4">
                <input type="hidden" name="organisateur_mode" :value="orgMode">
                <div class="grid grid-cols-3 rounded-xl bg-surface-raised p-1 text-sm font-medium">
                    <button type="button" class="rounded-lg py-2" :class="orgMode === 'nouveau' ? 'bg-white shadow-card' : 'text-ink-muted'" @click="orgMode = 'nouveau'">Nouveau</button>
                    <button type="button" class="rounded-lg py-2" :class="orgMode === 'existant' ? 'bg-white shadow-card' : 'text-ink-muted'" @click="orgMode = 'existant'">Existant</button>
                    <button type="button" class="rounded-lg py-2" :class="orgMode === 'plus_tard' ? 'bg-white shadow-card' : 'text-ink-muted'" @click="orgMode = 'plus_tard'">Plus tard</button>
                </div>
                <p x-show="orgMode === 'plus_tard'" x-cloak class="rounded-xl bg-warning-soft p-3 text-sm text-warning">L'événement est créé en brouillon. Attribuez-le depuis sa fiche pour pouvoir ouvrir la vente.</p>
                <div x-show="orgMode === 'existant'" x-cloak>
                    <x-bo.select name="organisateur_id" label="Organisateur" placeholder="— Choisir —" x-bind:disabled="orgMode !== 'existant'"
                        :options="$organisateurs->mapWithKeys(fn ($o) => [$o->id => $o->user?->name . ' · ' . $o->user?->email])"/>
                </div>
                <div x-show="orgMode === 'nouveau'" class="space-y-4">
                    <x-bo.field name="email_organisateur" type="email" label="Email" help="Les accès sont envoyés à cette adresse. Si elle existe déjà, l'événement est rattaché au compte." x-bind:disabled="orgMode !== 'nouveau'"
                        x-on:change="chercherOrganisateur($event.target.value)"/>
                    <p x-show="lookup.exists" x-cloak class="rounded-xl bg-success-soft p-3 text-sm text-success">
                        Compte existant : <strong x-text="lookup.name"></strong> (<span x-text="lookup.evenements_count"></span> événement(s)). L'événement lui sera rattaché, sans nouveau mot de passe.
                    </p>
                    <p x-show="lookup.conflict" x-cloak class="error" x-text="lookup.message"></p>
                    <div x-show="!lookup.exists" class="space-y-4">
                        <x-bo.field name="nom_organisateur" label="Nom" x-bind:disabled="orgMode !== 'nouveau' || lookup.exists"/>
                        <x-bo.field name="telephone" label="Téléphone" placeholder="+243…" x-bind:disabled="orgMode !== 'nouveau' || lookup.exists"/>
                    </div>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h2 class="card-title">Publication</h2></div>
            <div class="card-body space-y-4">
                <input type="hidden" name="publier" value="0">
                <label class="flex items-start gap-3">
                    <input type="checkbox" name="publier" value="1" @checked(old('publier', '1') === '1') class="mt-0.5 h-5 w-5 rounded border-line text-kimia-action focus:ring-kimia-action/30">
                    <span class="text-sm"><span class="font-semibold">Ouvrir la vente immédiatement</span><br><span class="text-ink-muted">Sinon l'événement reste en brouillon, invisible sur le site.</span></span>
                </label>
                <button type="submit" name="enregistrer_comme" value="brouillon" class="btn-outline w-full py-3">
                    <x-heroicon-o-document-text class="h-5 w-5"/> Enregistrer comme brouillon
                </button>
                <button type="submit" class="btn-primary w-full py-3"><x-heroicon-o-check class="h-5 w-5"/> Créer l'événement</button>
                <p class="text-center text-xs text-ink-muted">Un compte contrôleur dédié est créé pour le scan à l'entrée.</p>
            </div>
        </section>
    </div>
</form>

<x-bo.modal name="new-type-billet" title="Nouvelle catégorie de billet">
    <form x-data="{ nom: '', busy: false, err: null }" class="space-y-4"
          @submit.prevent="busy = true; err = null;
            fetch('{{ route('type_billet.store') }}', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify({ nom_type: nom }) })
              .then(r => r.json().then(j => ({ ok: r.ok, j })))
              .then(({ ok, j }) => { busy = false; if (!ok) { err = j.message || 'Erreur'; return; } $dispatch('type-billet-created', j.data); $dispatch('close-modal', 'new-type-billet'); nom = ''; })
              .catch(() => { busy = false; err = 'Erreur réseau'; })">
        <div><label class="label">Nom</label><input x-model="nom" class="input" required placeholder="Ex. : VIP, Tribune d'honneur"></div>
        <p class="error" x-show="err" x-text="err"></p>
        <div class="flex justify-end gap-2"><button type="button" class="btn-outline" @click="$dispatch('close-modal', 'new-type-billet')">Annuler</button><button class="btn-primary" :disabled="busy">Ajouter</button></div>
    </form>
</x-bo.modal>
@endsection

@push('scripts')
<script>
function eventForm(mode) {
    const old = { ids: @js(array_map('intval', (array) old('ticket_type_id', []))), q: @js((array) old('quantite', [])), p: @js((array) old('prix', [])), d: @js((array) old('devise', [])) };
    return {
        orgMode: mode,
        lookup: {},
        async chercherOrganisateur(email) {
            this.lookup = {};
            if (!email || !email.includes('@')) return;
            try {
                const r = await fetch(@js(route('evenements.organisateurLookup')) + '?email=' + encodeURIComponent(email), { headers: { Accept: 'application/json' } });
                if (r.ok) this.lookup = await r.json();
            } catch (e) { /* la validation serveur reste la référence */ }
        },
        typeId: @js((string) old('type_evenement_id', $typeEvenementId ?? '')),
        newType: @js((bool) old('type_evenement_nom', $typeEvenementNom !== '')),
        types: @js($typeBillets->map(fn ($t) => ['id' => $t->id, 'nom' => $t->nom_type])->values()).map(t => ({
            ...t, active: old.ids.includes(t.id), quantite: old.q[t.id] ?? '', prix: old.p[t.id] ?? '', devise: old.d[t.id] ?? 'CDF',
        })),
        get activeCount() { return this.types.filter(t => t.active).length; },
        get totalPlaces() { return this.types.filter(t => t.active).reduce((s, t) => s + (parseInt(t.quantite) || 0), 0); },
        init() {
            window.addEventListener('type-billet-created', (e) => this.types.push({ id: e.detail.id, nom: e.detail.nom_type, active: true, quantite: '', prix: '', devise: 'CDF' }));
        },
    };
}
</script>
@endpush
