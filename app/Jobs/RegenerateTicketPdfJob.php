<?php

namespace App\Jobs;

use App\Enums\TransactionStatut;
use App\Models\Transaction;
use App\Models\User;
use App\Services\TicketPdfService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Une seule régénération en file par commande, même si plusieurs échecs l'ont programmée. */
class RegenerateTicketPdfJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $uniqueFor = 3600;

    public function uniqueId(): string
    {
        return (string) $this->transactionId;
    }

    /** @var array<int, int> */
    public array $backoff = [60, 300, 900];

    public function __construct(public int $transactionId) {}

    public function handle(TicketPdfService $ticketPdfService): void
    {
        $transaction = Transaction::with('billet')->find($this->transactionId);

        if (! $transaction || ! $transaction->billet || ! $transaction->isPaid()) {
            return;
        }

        $ticketPdfService->generateForTransaction($transaction);
        // Conditionnel : ne jamais écraser un remboursement survenu entre-temps.
        Transaction::whereKey($transaction->id)->where('statut', TransactionStatut::PAYE_SANS_BILLET->value)
            ->update(['statut' => TransactionStatut::PAYE->value]);
        $transaction->log('ticket_generated', 'Billet PDF généré (nouvelle tentative)');

        if ($transaction->email_client && ! $transaction->ticket_email_sent_at) {
            SendTicketEmailJob::dispatch($transaction->id, automatique: true);
        }
    }

    public function failed(?\Throwable $exception): void
    {
        $transaction = Transaction::find($this->transactionId);
        $transaction?->log('ticket_generation_failed', 'Génération du PDF en échec après 3 tentatives : action manuelle requise');

        $emails = User::where('role', User::ROLE_ADMIN)->where('actif', true)->pluck('email')->filter()->all();

        if ($emails !== []) {
            try {
                Mail::to($emails)->send(new \App\Mail\TicketGenerationFailedMail($transaction?->reference));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        Log::error('Échec définitif de génération du billet PDF', [
            'transaction_id' => $this->transactionId,
            'error' => $exception?->getMessage(),
        ]);
    }
}
