<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\EnvoiMotDePasseOublieMail;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Envoie le lien de réinitialisation. La réponse est identique que l'adresse existe ou non
     * (pas d'énumération des comptes).
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        $user = User::where('email', $request->string('email'))->where('actif', true)->first();

        if ($user) {
            $token = Password::createToken($user);
            $resetUrl = url(route('password.reset', ['token' => $token, 'email' => $user->email], false));

            try {
                Mail::to($user->email)->send(new EnvoiMotDePasseOublieMail($user->email, $token, $resetUrl, [
                    'appName' => 'Kimia Ticket',
                    'expires' => config('auth.passwords.users.expire', 60).' minutes',
                    'supportEmail' => config('kimia.support.email'),
                    'supportPhone' => config('kimia.support.phone'),
                ]));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return back()->with('status', 'Si un compte correspond à cette adresse, un lien de réinitialisation vient d\'être envoyé.');
    }
}
