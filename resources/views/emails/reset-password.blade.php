@component('emails.layout', ['title' => 'Réinitialisation du mot de passe', 'message' => $message])
<h1 style="margin:0 0 6px; font-family: Poppins, Arial, sans-serif; font-size:22px; line-height:30px; font-weight:700;">Réinitialiser votre mot de passe</h1>
<p style="margin:0 0 22px; font-size:15px; line-height:23px; color:#5C5C5C;">
    Une demande de réinitialisation a été faite pour le compte <strong style="color:#0A0A0B;">{{ $email }}</strong>.
    Le lien est valable {{ $expires }}.
</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">
    <a href="{{ $resetUrl }}" style="display:inline-block; background:#D10000; color:#FFFFFF; text-decoration:none; font-weight:600; font-size:15px; padding:14px 28px; border-radius:14px;">Choisir un nouveau mot de passe</a>
</td></tr></table>
<p style="margin:22px 0 0; font-size:13px; line-height:20px; color:#5C5C5C;">
    Vous n'êtes pas à l'origine de cette demande ? Ignorez cet email : votre mot de passe reste inchangé.<br>
    Besoin d'aide : {{ $supportEmail }} · {{ $supportPhone }}
</p>
@endcomponent
