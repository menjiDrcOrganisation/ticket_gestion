{{--
    Billet officiel Kimia Ticket — modèle « Kimia Billets A4 » (variantes standard, vip, invitation).
    Le billet est construit dans le repère du modèle : carte de 540 × 1100 unités (1 u = 0,2357 mm),
    centrée sur une page A4. Toutes les positions viennent du fichier de référence.
--}}
@php
    $u = fn (float $v): string => round($v * 0.2357, 2) . 'mm';
    $v = $ticket['variant'];
    $dark = $v === 'vip';
    $c = [
        'body' => $dark ? '#111113' : '#FFFFFF',
        'ink' => $dark ? '#FFFFFF' : '#0A0A0B',
        'label' => $dark ? '#8C8C93' : '#6E6E76',
        'line' => $dark ? '#2B2B30' : '#ECECEF',
        'hint' => $dark ? '#76767D' : '#9A9AA1',
        'pay' => match ($v) { 'vip' => '#1F1F23', 'invitation' => '#FDECEC', default => '#F4F4F6' },
        'qrBorder' => $dark ? '#FFFFFF' : '#E6E6EA',
    ];
    $badge = match ($v) {
        'vip' => ['bg' => '#FFFFFF', 'fg' => '#0A0A0B'],
        'invitation' => ['bg' => '#0A0A0B', 'fg' => '#FFFFFF'],
        default => ['bg' => '#E10600', 'fg' => '#FFFFFF'],
    };
    $titleLen = mb_strlen($ticket['title']);
    $titleSize = $titleLen <= 14 ? 25 : ($titleLen <= 20 ? 19 : ($titleLen <= 28 ? 15 : 12));
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Billet {{ $ticket['code'] }} — Kimia Ticket</title>
<style>
    @font-face { font-family: 'Poppins'; font-weight: 700; src: url('{{ resource_path('fonts/Poppins_700Bold.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Inter'; font-weight: 400; src: url('{{ resource_path('fonts/Inter_400Regular.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Inter'; font-weight: 500; src: url('{{ resource_path('fonts/Inter_500Medium.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Inter'; font-weight: 600; src: url('{{ resource_path('fonts/Inter_600SemiBold.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Inter'; font-weight: 700; src: url('{{ resource_path('fonts/Inter_700Bold.ttf') }}') format('truetype'); }

    @page { margin: 0; }
    html, body { margin: 0; padding: 0; }
    body { font-family: 'Inter', sans-serif; background: #EEEFF3; color: {{ $c['ink'] }}; }
    .page { position: relative; width: 210mm; height: 296mm; background: #EEEFF3; }
    .card { position: absolute; left: 41.3mm; top: 18.9mm; width: {{ $u(540) }}; height: {{ $u(1100) }};
            background: {{ $c['body'] }}; border-radius: {{ $u(36) }}; }
    .abs { position: absolute; }
    .header { left: 0; top: 0; width: {{ $u(540) }}; height: {{ $u(300) }}; }
    .header img { width: {{ $u(540) }}; height: {{ $u(300) }}; }
    .caps { text-transform: uppercase; letter-spacing: 1.3px; }
    .label { font-size: 5.6pt; font-weight: 600; letter-spacing: 1.4px; text-transform: uppercase; color: {{ $c['label'] }}; }
    .value { font-size: 9.6pt; font-weight: 700; color: {{ $c['ink'] }}; white-space: nowrap; }
    .line { height: 0; border-top: 0.6pt solid {{ $c['line'] }}; }
    .notch { width: {{ $u(34) }}; height: {{ $u(34) }}; border-radius: {{ $u(17) }}; background: #EEEFF3; }
</style>
</head>
<body>
<div class="page">
    <div class="card">
        {{-- ===== En-tête (illustration du modèle) ===== --}}
        <div class="abs header"><img src="{{ $ticket['header_image'] }}" alt=""></div>
        @if($ticket['symbol_white'])
            <img class="abs" src="{{ $ticket['symbol_white'] }}" style="left: {{ $u(27) }}; top: {{ $u(26) }}; height: {{ $u(31) }};" alt="">
        @endif
        <div class="abs caps" style="left: {{ $u(58) }}; top: {{ $u(34) }}; font-size: 6.4pt; font-weight: 700; letter-spacing: 1.6px; color: #FFFFFF;">Billet électronique</div>
        <div class="abs" style="right: {{ $u(27) }}; top: {{ $u(26) }}; padding: {{ $u(8) }} {{ $u(16) }} {{ $u(7) }}; border: 0.7pt solid rgba(255,255,255,0.45); border-radius: {{ $u(15) }};
             font-size: 6.3pt; font-weight: 700; letter-spacing: 1.2px; line-height: 1; color: #FFFFFF; white-space: nowrap;">#{{ $ticket['code'] }}</div>

        <div class="abs" style="left: {{ $u(27) }}; right: {{ $u(140) }}; bottom: {{ $u(1100 - 244) }}; font-family: 'Poppins', sans-serif; font-weight: 700;
             font-size: {{ $titleSize }}pt; line-height: 1.02; color: #FFFFFF;">{{ $ticket['title'] }}</div>
        <div class="abs" style="left: {{ $u(27) }}; top: {{ $u(252) }}; right: {{ $u(27) }}; font-size: 7.4pt; font-weight: 500; color: #FFFFFF; white-space: nowrap;">{{ $ticket['subtitle'] }}</div>
        <div class="abs" style="right: {{ $u(27) }}; top: {{ $u(210) }}; padding: {{ $u(9) }} {{ $u(12) }} {{ $u(8) }}; background: {{ $badge['bg'] }}; border-radius: {{ $u(6) }};
             font-size: 6.4pt; font-weight: 700; letter-spacing: 1.4px; line-height: 1; color: {{ $badge['fg'] }}; white-space: nowrap;">{{ $ticket['badge'] }}</div>

        {{-- ===== Informations ===== --}}
        <div class="abs label" style="left: {{ $u(27) }}; top: {{ $u(323) }};">Date</div>
        <div class="abs value" style="left: {{ $u(27) }}; top: {{ $u(341) }};">{{ $ticket['date_courte'] }}</div>
        <div class="abs label" style="left: {{ $u(206) }}; top: {{ $u(323) }};">Heure</div>
        <div class="abs value" style="left: {{ $u(206) }}; top: {{ $u(341) }};">{{ $ticket['event_time'] }}</div>
        <div class="abs label" style="left: {{ $u(385) }}; top: {{ $u(323) }};">Places</div>
        <div class="abs value" style="left: {{ $u(385) }}; top: {{ $u(341) }}; font-size: 8.6pt; font-weight: 600;">{{ $ticket['places'] }}</div>
        <div class="abs line" style="left: {{ $u(27) }}; right: {{ $u(27) }}; top: {{ $u(380) }};"></div>

        <div class="abs label" style="left: {{ $u(27) }}; top: {{ $u(397) }};">Lieu</div>
        <div class="abs value" style="left: {{ $u(27) }}; right: {{ $u(27) }}; top: {{ $u(415) }}; font-size: 8.6pt; font-weight: 600; white-space: normal;">{{ $ticket['lieu'] }}</div>
        <div class="abs line" style="left: {{ $u(27) }}; right: {{ $u(27) }}; top: {{ $u(455) }};"></div>

        <div class="abs label" style="left: {{ $u(27) }}; top: {{ $u(472) }};">Titulaire</div>
        <div class="abs value" style="left: {{ $u(27) }}; width: {{ $u(340) }}; top: {{ $u(489) }}; font-size: 11pt; overflow: hidden;">{{ $ticket['user_name'] }}</div>
        <div class="abs label" style="left: {{ $u(385) }}; top: {{ $u(472) }};">Catégorie</div>
        <div class="abs value" style="left: {{ $u(385) }}; width: {{ $u(135) }}; top: {{ $u(491) }}; font-size: 8.6pt; font-weight: 600; overflow: hidden;">{{ $ticket['categorie'] }}</div>

        {{-- ===== Perforation ===== --}}
        <div class="abs caps" style="left: 0; width: {{ $u(540) }}; top: {{ $u(560) }}; text-align: center; font-size: 5.2pt; font-weight: 500; letter-spacing: 1.5px; color: {{ $c['hint'] }};">Détachez-moi · Contrôle à l'entrée</div>
        <div class="abs" style="left: {{ $u(34) }}; right: {{ $u(34) }}; top: {{ $u(598) }}; height: 0; border-top: 0.9pt dashed {{ $dark ? '#3A3A40' : '#D9D9DE' }};"></div>
        <div class="abs notch" style="left: {{ $u(-17) }}; top: {{ $u(581) }};"></div>
        <div class="abs notch" style="right: {{ $u(-17) }}; top: {{ $u(581) }};"></div>

        {{-- ===== QR code (noir sur blanc, symbole au centre) ===== --}}
        <div class="abs" style="left: {{ $u(137) }}; top: {{ $u(626) }}; width: {{ $u(266) }}; height: {{ $u(266) }}; background: #FFFFFF;
             border: 0.8pt solid {{ $c['qrBorder'] }}; border-radius: {{ $u(20) }};">
            <img src="{{ $ticket['qr_logo_url'] }}" style="position: absolute; left: {{ $u(9) }}; top: {{ $u(9) }}; width: {{ $u(248) }}; height: {{ $u(248) }};" alt="QR {{ $ticket['code'] }}">
        </div>
        <div class="abs caps" style="left: 0; width: {{ $u(540) }}; top: {{ $u(914) }}; text-align: center; font-size: 6.8pt; font-weight: 700; letter-spacing: 1.4px; color: #E10600;">Présente ce code à l'entrée</div>
        <div class="abs" style="left: 0; width: {{ $u(540) }}; top: {{ $u(938) }}; text-align: center; font-size: 6.2pt; font-weight: 500; color: {{ $c['label'] }};">ID unique : {{ $ticket['code'] }}</div>

        {{-- ===== Paiement ===== --}}
        <div class="abs" style="left: {{ $u(20) }}; top: {{ $u(976) }}; width: {{ $u(500) }}; height: {{ $u(60) }}; background: {{ $c['pay'] }}; border-radius: {{ $u(14) }};"></div>
        @foreach([[37, 'Prix payé', $ticket['prix_paye']], [203, 'Paiement', $ticket['paiement']], [368, 'Acheté le', $ticket['achete_le']]] as [$x, $l, $val])
            <div class="abs label" style="left: {{ $u($x) }}; top: {{ $u(988) }}; font-size: 5pt;">{{ $l }}</div>
            <div class="abs value" style="left: {{ $u($x) }}; top: {{ $u(1006) }}; font-size: 7.4pt;">{{ $val }}</div>
        @endforeach

        {{-- ===== Pied ===== --}}
        @if($ticket['symbol_red'])
            <img class="abs" src="{{ $ticket['symbol_red'] }}" style="left: {{ $u(27) }}; top: {{ $u(1052) }}; height: {{ $u(26) }};" alt="">
        @endif
        <div class="abs" style="left: {{ $u(58) }}; top: {{ $u(1051) }}; font-size: 6.4pt; font-weight: 700; color: {{ $c['ink'] }};">Billet sécurisé Kimia Ticket</div>
        <div class="abs" style="left: {{ $u(58) }}; top: {{ $u(1068) }}; font-size: 5pt; color: {{ $c['label'] }};">Personnel · non transférable · valable {{ $ticket['quantity'] > 1 ? 'pour ' . $ticket['quantity'] . ' entrées' : 'une seule fois' }}</div>
        <div class="abs" style="right: {{ $u(27) }}; top: {{ $u(1051) }}; font-size: 6.4pt; font-weight: 700; color: #E10600;">{{ $ticket['site'] }}</div>
        <div class="abs" style="right: {{ $u(27) }}; top: {{ $u(1068) }}; font-size: 5pt; color: {{ $c['label'] }};">WhatsApp {{ $ticket['whatsapp'] }}</div>
    </div>
</div>
</body>
</html>
