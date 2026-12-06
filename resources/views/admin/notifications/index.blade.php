@extends('layouts.backoffice')
@section('title', 'Notifications')
@section('breadcrumb', 'Opérations · Notifications')
@php
    $declencheurs = ['manual' => 'Manuelle', 'purchase' => 'Achat confirmé', 'event_created' => 'Événement créé', 'event_updated' => 'Événement modifié',
        'event_assigned' => 'Événement attribué', 'event_reminder_24h' => 'Rappel J-1', 'event_cancelled' => 'Événement annulé'];
    $tons = ['sent' => 'success', 'queued' => 'warning', 'pending' => 'neutral', 'failed' => 'danger', 'skipped' => 'muted'];
    $libelles = ['sent' => 'Envoyé', 'queued' => 'En file', 'pending' => 'En attente', 'failed' => 'Échec', 'skipped' => '—'];
@endphp
@section('content')
<x-bo.page-header title="Notifications" subtitle="E-mails et SMS aux acheteurs, organisateurs ou groupes de contacts. Les envois automatiques (achat, création, rappel J-1) apparaissent aussi ici.">
    <x-slot:actions>@can('manage-notifications')<button class="btn-primary" @click="$dispatch('open-modal', 'notif')"><x-heroicon-o-paper-airplane class="h-4 w-4"/> Nouvelle notification</button>@endcan</x-slot:actions>
</x-bo.page-header>

<div class="card mb-4">
    <x-bo.filters>
        <div class="min-w-[220px] flex-1"><label class="label">Recherche</label><input name="q" value="{{ $search }}" class="input" placeholder="Nom, message, événement, groupe…"></div>
        <x-bo.select name="statut" label="État" :options="['traitee' => 'Traitée', 'planifiee' => 'Planifiée', 'annulee' => 'Annulée', 'echec' => 'Avec échec', 'a_traiter' => 'À traiter']" :value="$status" placeholder="Tous" class="w-40"/>
        <x-bo.select name="trigger" label="Déclencheur" :options="$triggers->mapWithKeys(fn ($trigger) => [$trigger => $declencheurs[$trigger] ?? $trigger])" :value="request('trigger')" placeholder="Tous" class="w-44"/>
        <x-bo.select name="event_id" label="Événement" :options="$events->pluck('nom', 'id')" :value="request('event_id')" placeholder="Tous" class="w-48"/>
        <x-bo.select name="group_id" label="Groupe" :options="$groups->pluck('name', 'id')" :value="request('group_id')" placeholder="Tous" class="w-44"/>
        <div><label class="label">Créées du</label><input type="date" name="date_debut" value="{{ $dateDebut }}" class="input"></div>
        <div><label class="label">Au</label><input type="date" name="date_fin" value="{{ $dateFin }}" class="input"></div>
        <button type="submit" formaction="{{ route('admin.notifications.report') }}" formmethod="get" class="btn-outline btn-sm h-[42px] px-4"><x-heroicon-o-printer class="h-4 w-4"/> Rapport</button>
    </x-bo.filters>
</div>

<div class="space-y-4">
    @forelse($campaigns as $campaign)
        @php
            $envoyes = $campaign->recipients->sum(fn ($r) => (int) ($r->email_status === 'sent') + (int) ($r->sms_status === 'sent'));
            $echecs = $campaign->recipients->sum(fn ($r) => (int) ($r->email_status === 'failed') + (int) ($r->sms_status === 'failed'));
            $enFile = $campaign->recipients->where('email_status', 'queued')->count();
        @endphp
        <div class="card" x-data="{ ouvert: false }">
            <div class="flex flex-col gap-4 p-5 md:flex-row md:items-center">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="font-display font-semibold">{{ $campaign->name }}</h2>
                        <span class="badge-neutral">{{ $declencheurs[$campaign->trigger] ?? $campaign->trigger }}</span>
                        @foreach($campaign->channels as $c)<span class="badge-dark">{{ $c === 'sms' ? 'SMS' : 'E-mail' }}</span>@endforeach
                    </div>
                    <p class="mt-1 text-sm text-ink-muted">
                        {{ $campaign->recipients->count() }} destinataire(s)
                        @if($campaign->event) · {{ $campaign->event->nom }} @endif
                        @if($campaign->group) · groupe « {{ $campaign->group->name }} » @endif
                    </p>
                    <p class="mt-1 text-xs">
                        @if($campaign->cancelled_at)<span class="text-kimia-text">Annulée le {{ $campaign->cancelled_at->format('d/m/Y H:i') }}</span>
                        @elseif($campaign->scheduled_at && ! $campaign->sent_at)<span class="text-warning">Planifiée le {{ $campaign->scheduled_at->format('d/m/Y H:i') }}</span>
                        @elseif($enFile > 0)<span class="text-warning">{{ $enFile }} e-mail(s) en file depuis le {{ $campaign->sent_at?->format('d/m/Y H:i') }}</span>
                        @elseif($campaign->sent_at)<span class="text-success">Traitée le {{ $campaign->sent_at->format('d/m/Y H:i') }}</span>
                        @endif
                        · <span class="font-semibold text-success">{{ $envoyes }} envoyé(s)</span>
                        @if($echecs)· <span class="font-semibold text-kimia-text">{{ $echecs }} échec(s)</span>@endif
                    </p>
                </div>
                <div class="flex shrink-0 flex-wrap gap-2">
                    <button class="btn-outline btn-sm" @click="ouvert = !ouvert"><x-heroicon-o-eye class="h-4 w-4"/> <span x-text="ouvert ? 'Masquer' : 'Détail'"></span></button>
                    @can('manage-notifications')
                        @unless($campaign->cancelled_at)
                            <form method="POST" action="{{ route('admin.notifications.send', $campaign) }}">@csrf<button class="btn-outline btn-sm"><x-heroicon-o-arrow-path class="h-4 w-4"/> {{ $campaign->sent_at ? 'Renvoyer' : 'Envoyer maintenant' }}</button></form>
                            @if(! $campaign->sent_at)
                                <form method="POST" action="{{ route('admin.notifications.cancel', $campaign) }}" data-confirm="Annuler cette notification ?">@csrf<button class="btn-ghost btn-sm">Annuler</button></form>
                            @endif
                        @endunless
                    @endcan
                </div>
            </div>
            <div x-show="ouvert" x-cloak class="border-t border-line">
                <p class="whitespace-pre-line px-5 py-4 text-sm text-ink-muted">{{ $campaign->message }}</p>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>N°</th><th>Destinataire</th><th>E-mail</th><th>SMS</th></tr></thead>
                        <tbody>
                        @foreach($campaign->recipients as $r)
                            <tr>
                                <td class="text-ink-muted">{{ $loop->iteration }}</td>
                                <td><div class="font-medium">{{ $r->name ?: '—' }}</div><div class="text-xs text-ink-muted">{{ $r->email }} {{ $r->phone }}</div></td>
                                <td><span class="badge-{{ $tons[$r->email_status] ?? 'neutral' }}">{{ $libelles[$r->email_status] ?? $r->email_status }}</span>@if($r->email_error)<div class="max-w-xs text-xs text-kimia-text">{{ \Illuminate\Support\Str::limit($r->email_error, 120) }}</div>@endif</td>
                                <td><span class="badge-{{ $tons[$r->sms_status] ?? 'neutral' }}">{{ $libelles[$r->sms_status] ?? $r->sms_status }}</span>@if($r->sms_error)<div class="max-w-xs text-xs text-kimia-text">{{ \Illuminate\Support\Str::limit($r->sms_error, 120) }}</div>@endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @empty
        <div class="card"><x-bo.empty title="Aucune notification" icon="paper-airplane">Les notifications envoyées ou planifiées apparaîtront ici.</x-bo.empty></div>
    @endforelse
</div>
<div class="mt-4">{{ $campaigns->links() }}</div>

@can('manage-notifications')
<x-bo.modal name="notif" title="Nouvelle notification" max-width="max-w-2xl" :show="$errors->any()">
    <form method="POST" action="{{ route('admin.notifications.store') }}" class="grid gap-4 sm:grid-cols-2" x-data="{ audience: @js(old('audience', 'event_buyers')) }">
        @csrf
        <x-bo.field name="name" label="Nom interne" required maxlength="150"/>
        <x-bo.field name="subject" label="Objet de l'e-mail" maxlength="191" help="Obligatoire si l'e-mail est coché."/>
        <div class="sm:col-span-2">
            <span class="label">Canaux</span>
            <div class="flex gap-4 text-sm">
                @foreach(['email' => 'E-mail', 'sms' => 'SMS'] as $v => $l)
                    <label class="flex items-center gap-2"><input type="checkbox" name="channels[]" value="{{ $v }}" @checked(in_array($v, old('channels', ['email', 'sms']), true)) class="rounded border-line text-kimia-action"> {{ $l }}</label>
                @endforeach
            </div>
            @error('channels')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-2">
            <label class="label">Destinataires</label>
            <select name="audience" x-model="audience" class="input">
                <option value="event_buyers">Acheteurs d'un événement</option>
                <option value="organizers">Tous les organisateurs</option>
                <option value="existing_group">Groupe enregistré</option>
                <option value="new_group">Nouveau groupe</option>
            </select>
            @error('audience')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-2" x-show="audience === 'event_buyers'">
            <x-bo.select name="event_id" label="Événement" :options="$events->pluck('nom', 'id')" placeholder="— Choisir —"/>
        </div>
        <div class="sm:col-span-2" x-show="audience === 'existing_group'" x-cloak>
            <x-bo.select name="group_id" label="Groupe" :options="$groups->pluck('name', 'id')" placeholder="— Choisir —"/>
        </div>
        <div class="space-y-4 sm:col-span-2" x-show="audience === 'new_group'" x-cloak>
            <x-bo.field name="group_name" label="Nom du groupe"/>
            <x-bo.field name="members" type="textarea" label="Contacts (un par ligne)" placeholder="Amina ; amina@example.com ; +243…" help="Format : Nom ; e-mail ; téléphone. L'e-mail ou le téléphone peut manquer."/>
        </div>
        <x-bo.field name="message" type="textarea" label="Message" class="sm:col-span-2" required maxlength="5000" rows="5"/>
        <x-bo.field name="scheduled_at" type="datetime-local" label="Planifier (facultatif)" help="Laisser vide pour envoyer immédiatement."/>
        <div class="flex items-end justify-end gap-2">
            <button type="button" class="btn-outline" @click="$dispatch('close-modal', 'notif')">Annuler</button>
            <button class="btn-primary"><x-heroicon-o-paper-airplane class="h-4 w-4"/> Envoyer</button>
        </div>
    </form>
</x-bo.modal>
@endcan
@endsection
