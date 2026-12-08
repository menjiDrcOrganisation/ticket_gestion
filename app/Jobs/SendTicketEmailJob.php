<?php

namespace App\Jobs;

use App\Mail\BilletAcheteMail;
use App\Models\Transaction;
use App\Services\TicketPdfService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Envoie le billet (PDF en pièce jointe + lien mobile) à l'acheteur et trace chaque tentative. */
class SendTicketEmailJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 300, 1800];

    /**
     * Envoi qui suit la confirmation du paiement : ignoré si le billet est déjà parti.
     * Propriété déclarée avec une valeur par défaut (et non promue dans le constructeur) : les jobs mis en file
     * avant son ajout sont désérialisés sans elle, elle doit donc exister sans passer par le constructeur.
     */
    public bool $automatique = false;

    public function __construct(public int $transactionId, bool $automatique = false)
    {
        $this->automatique = $automatique;
    }

    public function handle(TicketPdfService $pdf): void
    {
        // Deux workers ne traitent jamais le même envoi en même temps (double email).
        $verrou = Cache::lock('billet:email:'.$this->transactionId, 120);
        if (! $verrou->get()) {
            $this->release(30);

            return;
        }

        try {
            $this->envoyer($pdf);
        } finally {
            $verrou->release();
        }
    }

    private function envoyer(TicketPdfService $pdf): void
    {
        $transaction = Transaction::with(['billet', 'evenement'])->find($this->transactionId);

        if (! $transaction || ! $transaction->isPaid() || ! $transaction->billet || ! $transaction->email_client) {
            return;
        }

        if ($this->automatique && $transaction->ticket_email_sent_at) {
            return;
        }

        if (! $transaction->billet->billetImage || ! Storage::disk('public')->exists($transaction->billet->billetImage)) {
            $pdf->generateForTransaction($transaction);
            $transaction->refresh();
        }

        $transaction->increment('ticket_email_attempts');

        try {
            Mail::to($transaction->email_client, $transaction->nom_complet_client)
                ->send(new BilletAcheteMail($transaction));
        } catch (Throwable $e) {
            $transaction->update(['ticket_email_error' => Str::limit($e->getMessage(), 250)]);
            $transaction->log('email_failed', 'Échec d\'envoi du billet à '.$transaction->email_client, ['error' => Str::limit($e->getMessage(), 200)]);

            throw $e;
        }

        $transaction->update(['ticket_email_sent_at' => now(), 'ticket_email_error' => null]);
        $transaction->log('email_sent', 'Billet envoyé par email à '.$transaction->email_client);
    }
}
