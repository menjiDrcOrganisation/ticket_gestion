<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Rapport de l'événement {{ $evenement->nom }}</title>
    <style>
        @page { margin: 12mm 10mm; }
        body { margin: 0; font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #18181b; }
        h1 { margin: 0 0 4px; font-size: 20px; }
        h2 { margin: 16px 0 7px; font-size: 12px; color: #27272a; }
        .muted { color: #71717a; }
        .header { border-bottom: 3px solid #b91c1c; padding-bottom: 8px; margin-bottom: 10px; }
        .kpis { width: 100%; border-collapse: separate; border-spacing: 6px 0; table-layout: fixed; }
        .kpis td { border: 1px solid #d4d4d8; border-radius: 4px; background: #fafafa; padding: 8px; text-align: center; }
        .kpi-label { color: #71717a; font-size: 8px; text-transform: uppercase; }
        .kpi-value { display: block; margin-top: 3px; font-size: 13px; font-weight: bold; }
        table.detail { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.detail th, table.detail td { border: 1px solid #d4d4d8; padding: 5px 4px; vertical-align: top; }
        table.detail th { background: #f4f4f5; font-size: 8px; text-transform: uppercase; }
        tr { page-break-inside: avoid; }
        .right { text-align: right; }
        .small { font-size: 8px; }
        .status { white-space: nowrap; }
    </style>
</head>
@php use App\Enums\Devise; @endphp
<body>
    <div class="header">
        <h1>Rapport détaillé : {{ $evenement->nom }}</h1>
        <div class="muted">
            {{ $evenement->date_debut?->format('d/m/Y') }} · {{ substr((string) $evenement->heure_debut, 0, 5) }} — {{ $evenement->salle }}, {{ $evenement->adresse }}
        </div>
        <div class="muted" style="margin-top:3px">
            Organisateur : {{ $evenement->organisateur?->user?->name ?? 'Non attribué' }} · Rapport généré le {{ $generatedAt->format('d/m/Y à H:i') }}
        </div>
    </div>

    <table class="kpis">
        <tr>
            <td><span class="kpi-label">Ventes USD</span><span class="kpi-value">{{ Devise::USD->format($ventesUSD) }}</span></td>
            <td><span class="kpi-label">Ventes CDF</span><span class="kpi-value">{{ Devise::CDF->format($ventesCDF) }}</span></td>
            <td><span class="kpi-label">Billets vendus</span><span class="kpi-value">{{ $billetsVendus }} / {{ $placesInitiales }}</span></td>
            <td><span class="kpi-label">Billets restants</span><span class="kpi-value">{{ $billetsRestants }}</span></td>
            <td><span class="kpi-label">Billets réservés</span><span class="kpi-value">{{ $billetsReservationnes }}</span></td>
        </tr>
    </table>

    <h2>Stock par catégorie</h2>
    <table class="detail">
        <thead>
            <tr><th>Catégorie</th><th>Prix</th><th>Mises en vente</th><th>Vendues</th><th>Réservées</th><th>Restantes</th></tr>
        </thead>
        <tbody>
        @forelse($evenement->tarifs as $tarif)
            @php
                $vendues = $tarif->vendus();
                $reservees = (int) $reservations->where('type_billet_id', $tarif->type_billet_id)->sum('nombre_billet');
            @endphp
            <tr>
                <td>{{ $tarif->typeBillet?->nom_type ?? 'Catégorie '.$tarif->type_billet_id }}</td>
                <td>{{ $tarif->prixFormate() }}</td>
                <td>{{ $tarif->quantite_initiale ?? $tarif->nombre_billet }}</td>
                <td>{{ $vendues }}</td>
                <td>{{ $reservees }}</td>
                <td>{{ $tarif->nombre_billet }}</td>
            </tr>
        @empty
            <tr><td colspan="6">Aucune catégorie de billet configurée.</td></tr>
        @endforelse
        </tbody>
    </table>

    <h2>Réservations actives</h2>
    <table class="detail">
        <thead>
            <tr><th>Référence</th><th>Client</th><th>Billets</th><th>Montant</th><th>Statut</th><th>Expiration</th></tr>
        </thead>
        <tbody>
        @forelse($reservations as $reservation)
            <tr>
                <td class="status">{{ $reservation->reference }}</td>
                <td>{{ $reservation->nom_complet_client ?: '—' }}<br><span class="muted small">{{ $reservation->numero_telephone }}</span></td>
                <td>{{ $reservation->nombre_billet }} × {{ $reservation->typeBillet?->nom_type }}</td>
                <td>{{ $reservation->montantFormate() }}</td>
                <td>{{ $reservation->statut?->label() }}</td>
                <td>{{ $reservation->expires_at?->format('d/m/Y H:i') ?: '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="6">Aucune réservation active.</td></tr>
        @endforelse
        </tbody>
    </table>

    <h2>Détail des transactions</h2>
    <table class="detail">
        <thead>
            <tr><th>Date</th><th>Référence</th><th>Client</th><th>Billets</th><th>Montant</th><th>Paiement</th><th>Statut</th><th>Payée le</th></tr>
        </thead>
        <tbody>
        @forelse($transactions as $transaction)
            <tr>
                <td>{{ $transaction->created_at?->format('d/m/Y H:i') }}</td>
                <td class="status">{{ $transaction->reference }}</td>
                <td>{{ $transaction->nom_complet_client ?: '—' }}<br><span class="muted small">{{ $transaction->numero_telephone ?: $transaction->email_client }}</span></td>
                <td>{{ $transaction->nombre_billet }} × {{ $transaction->typeBillet?->nom_type }}</td>
                <td>{{ $transaction->montantFormate() }}</td>
                <td>{{ $transaction->gatewayLabel() }}<br><span class="muted small">{{ $transaction->methode_paiement ?: '—' }}</span></td>
                <td>{{ $transaction->statut?->label() ?? '—' }}</td>
                <td>{{ $transaction->paid_at?->format('d/m/Y H:i') ?: '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="8">Aucune transaction enregistrée.</td></tr>
        @endforelse
        </tbody>
    </table>
</body>
</html>
