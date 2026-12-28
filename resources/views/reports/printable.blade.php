<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · Kimia Ticket</title>
    <style>
        :root { color-scheme: light; font-family: Arial, sans-serif; color: #18181b; }
        body { margin: 0 auto; max-width: 1200px; padding: 32px; }
        .actions { display: flex; justify-content: space-between; margin-bottom: 24px; }
        .actions a, .actions button { border: 1px solid #d4d4d8; border-radius: 6px; background: white; color: inherit; cursor: pointer; padding: 10px 14px; text-decoration: none; }
        h1 { margin-bottom: 6px; }
        h2 { margin-top: 28px; font-size: 17px; }
        .muted { color: #71717a; }
        .summary { display: flex; flex-wrap: wrap; gap: 12px; margin: 20px 0; }
        .summary span { border: 1px solid #e4e4e7; border-radius: 6px; padding: 10px 12px; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th, td { border: 1px solid #d4d4d8; padding: 8px; text-align: left; vertical-align: top; }
        th { background: #f4f4f5; }
        .table-wrap { margin-bottom: 24px; }
        @media print {
            body { max-width: none; padding: 0; }
            .actions { display: none; }
            thead { display: table-header-group; }
            tr { break-inside: avoid; }
            @page { size: landscape; margin: 12mm; }
        }
        @media screen and (max-width: 700px) {
            body { padding: 16px; }
            .table-wrap { overflow-x: auto; }
        }
    </style>
</head>
<body>
    <div class="actions">
        <a href="{{ $backUrl }}">← Retour</a>
        <button type="button" onclick="window.print()">Imprimer / Enregistrer en PDF</button>
    </div>

    <header>
        <h1>{{ $title }}</h1>
        <p class="muted">{{ $subtitle }}</p>
        <p>Généré le {{ $generatedAt->format('d/m/Y à H:i') }}</p>
    </header>

    @if($summary)
        <div class="summary">
            @foreach($summary as $label => $value)
                <span><strong>{{ $label }} :</strong> {{ $value }}</span>
            @endforeach
        </div>
    @endif

    @foreach($sections as $section)
        <section>
            @if($section['title'])<h2>{{ $section['title'] }}</h2>@endif
            <div class="table-wrap">
                <table>
                    <thead><tr><th>N°</th>@foreach($section['columns'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>
                        @forelse($section['rows'] as $row)
                            <tr><td>{{ $loop->iteration }}</td>@foreach($row as $value)<td>{{ $value ?? '—' }}</td>@endforeach</tr>
                        @empty
                            <tr><td colspan="{{ count($section['columns']) + 1 }}">Aucune donnée ne correspond aux filtres.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endforeach
</body>
</html>
