{{-- Gabarit email Kimia Ticket — tables + styles en ligne (compatibles Gmail / Outlook / mobile) --}}
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ $title ?? 'Kimia Ticket' }}</title>
</head>
<body style="margin:0; padding:0; background:#F6F4F1; font-family: Inter, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; color:#0A0A0B;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F6F4F1;">
<tr><td align="center" style="padding:28px 12px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;">
        <tr><td align="center" style="padding-bottom:20px;">
            <img src="{{ $message->embed(public_path('brand/kimia-ticket-couleur.png')) }}" width="74" alt="Kimia Ticket" style="display:block; border:0;">
        </td></tr>
        <tr><td style="background:#FFFFFF; border-radius:24px; padding:32px 28px; border:1px solid #E4E1DC;">
            {{ $slot }}
        </td></tr>
        <tr><td align="center" style="padding:22px 10px 0; font-size:12px; line-height:18px; color:#5C5C5C;">
            <div style="font-family: Poppins, Arial, sans-serif; font-weight:800; color:#0A0A0B; letter-spacing:.5px;">SCANNE. ENTRE. <span style="color:#FF0000;">VIBRE.</span></div>
            Kimia Ticket · Kinshasa · {{ config('kimia.support.email') }} · {{ config('kimia.support.phone') }}
        </td></tr>
    </table>
</td></tr>
</table>
</body>
</html>
