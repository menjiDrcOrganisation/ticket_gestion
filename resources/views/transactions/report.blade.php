<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Rapport des transactions · Kimia Ticket</title>
    <style>
        :root { color-scheme: light; font-family: Arial, sans-serif; color: #18181b; }
        body { margin: 0 auto; max-width: 1200px; padding: 32px; }
        .actions { display: flex; justify-content: space-between; margin-bottom: 24px; }
        .actions a, .actions button { border: 1px solid #d4d4d8; border-radius: 6px; background: white; color: inherit; cursor: pointer; padding: 10px 14px; text-decoration: none; }
        h1 { margin-bottom: 6px; }
        .muted { color: #71717a; }
        .summary { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; margin: 24px 0; }
        .summary section { border: 1px solid #e4e4e7; border-radius: 8px; padding: 16px; }
        .summary h2 { margin: 0 0 12px; font-size: 16px; }
        .summary p { margin: 7px 0; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th, td { border: 1px solid #d4d4d8; padding: 8px; text-align: left; vertical-align: top; }
        th { background: #f4f4f5; }
        .amount { text-align: right; white-space: nowrap; }
        @media print {
            body { max-width: none; padding: 0; }
            .actions { display: none; }
            thead { display: table-header-group; }
            tr { break-inside: avoid; }
            @page { size: landscape; margin: 12mm; }
        }
        @media screen and (max-width: 700px) {
            body { padding: 16px; }
            .summary { grid-template-columns: 1fr; }
            .table-wrap { overflow-x: auto; }
        }
    </style>
</head>
<body>
    <div class="actions">
        <a href="{{ route('transactions.index', request()->query()) }}">← Retour aux transactions</a>
        <button type="button" onclick="window.print()">Imprimer / Enregistrer en PDF</button>
    </div>

    <header>
        <h1>Rapport des transactions</h1>
        <p class="muted">
            Période du {{ \Illuminate\Support\Carbon::parse($dateDebut)->format('d/m/Y') }}
            au {{ \Illuminate\Support\Carbon::parse($dateFin)->format('d/m/Y') }}
            · Généré le {{ $generatedAt->format('d/m/Y à H:i') }}
        </p>
        <p><strong>{{ $transactions->count() }}</strong> opération(s) · Montants présentés séparément par devise.</p>
    </header>

    <div class="summary">
        @foreach($totaux as $devise => $total)
            <section>
                <h2>{{ $devise }}</h2>
                <p>Opérations : <strong>{{ $total['count'] }}</strong></p>
                <p>Commandes payées : <strong>{{ $total['paid_count'] }}</strong></p>
                <p>Total payé : <strong>{{ \App\Enums\Devise::from($devise)->format($total['paid']) }}</strong></p>
                <p>Remboursements : <strong>{{ $total['refund_count'] }}</strong> · {{ \App\Enums\Devise::from($devise)->format($total['refunded']) }}</p>
            </section>
        @endforeach
    </div>

    @if($parPasserelle)
        <h2>Encaissements par agrégateur</h2>
        <p class="muted">À rapprocher du relevé de chaque compte marchand : les montants ne s'additionnent pas entre agrégateurs.</p>
        <div class="summary">
            @foreach($parPasserelle as $passerelle => $devises)
                <section>
                    <h2>{{ \App\Services\Payments\PaymentGatewayManager::label($passerelle) }}</h2>
                    @foreach($devises as $devise => $t)
                        <p>{{ $devise }} : <strong>{{ \App\Enums\Devise::tryFrom($devise)?->format($t['total']) ?? $t['total'] }}</strong> · {{ $t['n'] }} commande(s) payée(s)</p>
                    @endforeach
                </section>
            @endforeach
        </div>
    @endif

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>N°</th><th>Date</th><th>Référence</th><th>Client</th><th>Événement</th><th>Catégorie</th>
                    <th class="amount">Montant</th><th>Fournisseur / moyen de paiement</th><th>Statut</th>
                </tr>
            </thead>
            <tbody>
                @forelse($transactions as $transaction)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td>{{ $transaction->created_at->format('d/m/Y H:i') }}</td>
                        <td>{{ $transaction->reference }}</td>
                        <td>{{ $transaction->nom_complet_client ?: '—' }}<br>{{ $transaction->numero_telephone }}</td>
                        <td>{{ $transaction->evenement?->nom ?? '—' }}</td>
                        <td>{{ $transaction->type_billet_id ? 'N° '.$transaction->type_billet_id.' · ' : '' }}{{ $transaction->typeBillet?->nom_type ?? '—' }}</td>
                        <td class="amount">{{ $transaction->montantFormate() }}</td>
                        <td>{{ \App\Services\TicketPdfService::libellePaiement($transaction->methode_paiement) }}<br>{{ $transaction->gatewayLabel() }}</td>
                        <td>{{ $transaction->statut?->label() ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9">Aucune transaction pour cette période et ces filtres.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</body>
</html>
