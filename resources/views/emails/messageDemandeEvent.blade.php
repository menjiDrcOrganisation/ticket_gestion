@component('emails.layout', ['title' => 'Nouvelle demande d\'événement', 'message' => $message])
<h1 style="margin:0 0 6px; font-family: Poppins, Arial, sans-serif; font-size:22px; font-weight:700;">Nouvelle demande d'événement</h1>
<p style="margin:0 0 18px; font-size:15px; color:#5C5C5C;">Soumise par <strong style="color:#0A0A0B;">{{ $event->contact_organisateur }}</strong>.</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F6F4F1; border-radius:16px;">
<tr><td style="padding:18px 20px; font-size:14px; line-height:22px;">
    <div><strong>{{ $event->nom_evenement }}</strong> · {{ $event->type_evenement }}</div>
    <div style="color:#5C5C5C; margin-top:6px;">{{ $event->description }}</div>
</td></tr>
</table>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:20px;"><tr><td align="center">
    <a href="{{ route('demandeEvenement.index') }}" style="display:inline-block; background:#D10000; color:#FFFFFF; text-decoration:none; font-weight:600; font-size:15px; padding:14px 28px; border-radius:14px;">Traiter la demande</a>
</td></tr></table>
@endcomponent
