<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="space-y-4">
    @csrf @if($method !== 'POST') @method($method) @endif
    <x-bo.field name="nom_evenement" label="Nom de l'événement" :value="$dm?->nom_evenement" required/>
    <div class="grid gap-4 sm:grid-cols-2">
        <x-bo.field name="type_evenement" label="Type" :value="$dm?->type_evenement" required/>
        <x-bo.field name="contact_organisateur" label="Contact (email ou téléphone)" :value="$dm?->contact_organisateur" required/>
    </div>
    <x-bo.field name="description" type="textarea" label="Description" :value="$dm?->description" required/>
    <x-bo.select name="statut" label="Statut" :options="['en_attente' => 'En attente', 'valide' => 'Validée', 'ferme' => 'Clôturée']" :value="$dm?->statut ?? 'en_attente'" required/>
    <x-app-file-input name="affiche" type="affiche" label="Affiche"/>
    <div class="flex justify-end"><button class="btn-primary">Enregistrer</button></div>
</form>
