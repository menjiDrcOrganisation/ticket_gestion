{{-- Gabarit commun des emails (structure de la branche dev, habillage charte Kimia Ticket) --}}
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>@yield('title', config('app.name'))</title>
<style>
    .k-content p { margin: 0 0 14px; font-size: 15px; line-height: 23px; color: #2B2B2B; }
    .k-content ul { margin: 0 0 16px; padding: 14px 18px 14px 34px; background: #F6F4F1; border-radius: 14px; font-size: 14px; line-height: 22px; }
    .k-content h2 { font-family: Poppins, Arial, sans-serif; font-size: 16px !important; margin: 22px 0 8px; color: #0A0A0B; }
    .k-content a { color: #D10000; font-weight: 600; }
</style>
</head>
<body style="margin:0; padding:0; background:#F6F4F1; font-family: Inter, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; color:#0A0A0B;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F6F4F1;">
<tr><td align="center" style="padding:28px 12px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;">
        <tr><td align="center" style="padding-bottom:20px;">
            @isset($message)
                <img src="{{ $message->embed(public_path('brand/kimia-ticket-couleur.png')) }}" width="74" alt="Kimia Ticket" style="display:block; border:0;">
            @else
                <strong style="font-family: Poppins, Arial, sans-serif; font-size:20px;">KIMIA <span style="color:#FF0000;">TICKET</span></strong>
            @endisset
        </td></tr>
        <tr><td class="k-content" style="background:#FFFFFF; border-radius:24px; padding:32px 28px; border:1px solid #E4E1DC;">
            <h1 style="margin:0 0 10px; font-family: Poppins, Arial, sans-serif; font-size:22px; line-height:30px; font-weight:700; color:#0A0A0B;">@yield('heading', config('app.name'))</h1>
            @hasSection('greeting')<p style="font-weight:600;">@yield('greeting')</p>@endif
            @yield('content')
        </td></tr>
        <tr><td align="center" style="padding:22px 10px 0; font-size:12px; line-height:18px; color:#5C5C5C;">
            <div style="font-family: Poppins, Arial, sans-serif; font-weight:800; color:#0A0A0B; letter-spacing:.5px;">SCANNE. ENTRE. <span style="color:#FF0000;">VIBRE.</span></div>
            Kimia Ticket · Kinshasa · {{ config('kimia.support.site') }} · WhatsApp {{ config('kimia.support.whatsapp') }}
        </td></tr>
    </table>
</td></tr>
</table>
</body>
</html>
