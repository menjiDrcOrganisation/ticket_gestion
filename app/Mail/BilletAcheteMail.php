<?php

namespace App\Mail;

use App\Models\Transaction;
use App\Services\TicketPdfService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class BilletAcheteMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Transaction $transaction) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Ton billet est prêt — '.($this->transaction->evenement?->nom ?? 'Kimia Ticket'),
        );
    }

    public function content(): Content
    {
        $billet = $this->transaction->billet;
        $ticket = app(TicketPdfService::class)->viewData(
            $billet,
            (float) $this->transaction->montant_unitaire,
            (string) $this->transaction->devise,
            (float) $this->transaction->montant,
            (string) $this->transaction->reference
        );

        return new Content(
            view: 'emails.billet',
            with: [
                'ticket' => $ticket,
                'transaction' => $this->transaction,
                'billetUrl' => URL::signedRoute('billets.public', ['code' => $billet->code_billet]),
            ],
        );
    }

    public function attachments(): array
    {
        $billet = $this->transaction->billet;

        return [
            Attachment::fromStorageDisk('public', $billet->billetImage)
                ->as($billet->pdfFilename())
                ->withMime('application/pdf'),
        ];
    }
}
