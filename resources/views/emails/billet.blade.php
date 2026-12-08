@component('emails.layout', ['title' => 'Ton billet est prêt', 'message' => $message])
<h1 style="margin:0 0 6px; font-family: Poppins, Arial, sans-serif; font-size:24px; line-height:32px; font-weight:700;">Ton billet est prêt.</h1>
<p style="margin:0 0 22px; font-size:15px; line-height:23px; color:#5C5C5C;">
    Salut {{ \Illuminate\Support\Str::of($ticket['user_name'])->before(' ') }}, présente ce QR code à l'entrée, on s'occupe du reste.
</p>

{{-- Billet : modèle officiel (en-tête illustré, infos, QR avec symbole) --}}
@php
    $hdr = public_path('brand/billet/header-' . $ticket['variant'] . '.png');
    $badgeStyle = match ($ticket['variant']) { 'vip' => 'background:#FFFFFF;color:#0A0A0B;', 'invitation' => 'background:#0A0A0B;color:#FFFFFF;', default => 'background:#E10600;color:#FFFFFF;' };
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate; border-radius:20px; overflow:hidden; border:1px solid #E6E6EA;">
<tr><td background="{{ $message->embed($hdr) }}" style="background:#5A0000 url('{{ $message->embed($hdr) }}') center/cover no-repeat; padding:18px 18px 16px; color:#FFFFFF;" height="150" valign="bottom">
    <div style="font-size:10px; font-weight:700; letter-spacing:2px; text-transform:uppercase; padding-bottom:62px;">Billet électronique</div>
    <div style="font-family: Poppins, Arial, sans-serif; font-weight:700; font-size:22px; line-height:26px; text-transform:uppercase;">{{ $ticket['event_name'] }}</div>
    <div style="font-size:12px; margin-top:4px;">{{ $ticket['subtitle'] }}</div>
    <div style="display:inline-block; margin-top:10px; {{ $badgeStyle }} font-size:10px; font-weight:700; letter-spacing:1.4px; text-transform:uppercase; padding:5px 9px; border-radius:5px;">{{ $ticket['badge'] }}</div>
</td></tr>
<tr><td style="padding:16px 18px; font-size:14px; line-height:21px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
        <td><div style="font-size:9px; letter-spacing:1.5px; text-transform:uppercase; color:#6E6E76; font-weight:600;">Date</div><strong>{{ $ticket['date_courte'] }}</strong></td>
        <td><div style="font-size:9px; letter-spacing:1.5px; text-transform:uppercase; color:#6E6E76; font-weight:600;">Heure</div><strong>{{ $ticket['event_time'] }}</strong></td>
        <td><div style="font-size:9px; letter-spacing:1.5px; text-transform:uppercase; color:#6E6E76; font-weight:600;">Places</div><strong>{{ $ticket['places'] }}</strong></td>
    </tr></table>
    <div style="margin-top:10px;"><div style="font-size:9px; letter-spacing:1.5px; text-transform:uppercase; color:#6E6E76; font-weight:600;">Lieu</div><strong>{{ $ticket['lieu'] }}</strong></div>
    <div style="margin-top:10px;"><div style="font-size:9px; letter-spacing:1.5px; text-transform:uppercase; color:#6E6E76; font-weight:600;">Titulaire</div><strong style="font-size:16px;">{{ $ticket['user_name'] }}</strong> · {{ $ticket['categorie'] }}</div>
</td></tr>
<tr><td align="center" style="border-top:2px dashed #D9D9DE; padding:20px 18px 18px;">
    <img src="{{ $message->embedData(\App\Support\QrPng::billet($ticket['code'], 8), 'qr-' . $ticket['code'] . '.png', 'image/png') }}" width="210" height="210" alt="QR code {{ $ticket['code'] }}" style="display:block; border:0;">
    <div style="font-size:11px; font-weight:700; letter-spacing:1.5px; text-transform:uppercase; color:#E10600; margin-top:10px;">Présente ce code à l'entrée</div>
    <div style="font-size:12px; color:#6E6E76;">ID unique : {{ $ticket['code'] }}</div>
</td></tr>
</table>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:20px;">
<tr><td align="center">
    <a href="{{ $billetUrl }}" style="display:inline-block; background:#D10000; color:#FFFFFF; text-decoration:none; font-weight:600; font-size:15px; padding:14px 28px; border-radius:14px;">Voir mon billet</a>
    <div style="font-size:12px; color:#5C5C5C; margin-top:10px;">Le billet PDF est aussi en pièce jointe.</div>
</td></tr>
</table>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:26px; border-top:2px dotted #E4E1DC;">
<tr><td style="padding-top:16px; font-size:14px; line-height:22px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr><td style="color:#5C5C5C; padding:3px 0;">Nombre d'entrées</td><td align="right" style="font-weight:600;">{{ $ticket['quantity'] }} × {{ $ticket['price'] }}</td></tr>
        <tr><td style="color:#5C5C5C; padding:3px 0;">Total payé</td><td align="right" style="font-weight:700; color:#D10000;">{{ $ticket['total'] }}</td></tr>
        <tr><td style="color:#5C5C5C; padding:3px 0;">Paiement</td><td align="right">{{ \App\Services\TicketPdfService::libellePaiement($transaction->methode_paiement) }} · {{ $transaction->paid_at?->format('d/m/Y H:i') }}</td></tr>
    </table>
    <p style="margin:16px 0 0; font-size:13px; line-height:20px; color:#5C5C5C;">
        Garde ce billet pour toi : la première personne qui présente le QR code entre. Chaque entrée est enregistrée au scan.
    </p>
</td></tr>
</table>
@endcomponent
