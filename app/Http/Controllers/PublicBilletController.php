<?php

namespace App\Http\Controllers;

use App\Models\Billet;
use App\Services\TicketPdfService;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/** Billet mobile accessible via le lien signé envoyé par email (affichage téléphone + PDF). */
class PublicBilletController extends Controller
{
    public function show(string $code, TicketPdfService $pdf): View
    {
        $billet = $this->find($code);
        $tx = $billet->transaction;

        return view('billets.public', [
            'billet' => $billet,
            'ticket' => $pdf->viewData(
                $billet,
                (float) ($tx?->montant_unitaire ?? $billet->tarif()?->prix_unitaire ?? 0),
                (string) ($tx?->devise ?? $billet->tarif()?->devise ?? 'CDF'),
                (float) ($tx?->montant ?? 0),
                (string) ($tx?->reference ?? $billet->code_billet)
            ),
        ]);
    }

    public function pdf(string $code, TicketPdfService $pdf)
    {
        $billet = $this->find($code);

        if (! $billet->billetImage || ! Storage::disk('public')->exists($billet->billetImage)) {
            $pdf->regenerate($billet);
            $billet->refresh();
        }

        return Storage::disk('public')->download($billet->billetImage, $billet->pdfFilename());
    }

    private function find(string $code): Billet
    {
        return Billet::with(['evenement', 'type_billet'])->where('code_billet', $code)->firstOrFail();
    }
}
