<?php

namespace App\Services;

use App\Enums\Devise;
use App\Models\Billet;
use App\Models\Transaction;
use App\Support\QrPng;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Génère le billet PDF selon la charte Kimia Ticket :
 * talon rouge avec symbole blanc, corps clair, QR code noir sur blanc à droite, perforation en pointillés.
 */
class TicketPdfService
{
    public function generateForTransaction(Transaction $transaction): string
    {
        $transaction->loadMissing('billet');

        if (! $transaction->billet) {
            throw new \RuntimeException('Aucun billet rattaché à la transaction '.$transaction->reference);
        }

        return $this->generate(
            $transaction->billet,
            (float) $transaction->montant_unitaire,
            (string) $transaction->devise,
            (float) $transaction->montant,
            (string) $transaction->reference,
            $transaction
        );
    }

    /** Régénère un billet sans transaction (anciens billets) à partir du tarif de l'événement. */
    public function regenerate(Billet $billet): string
    {
        $tx = $billet->transactions()->latest('id')->first();

        if ($tx) {
            return $this->generateForTransaction($tx->setRelation('billet', $billet));
        }

        $tarif = $billet->tarif();
        $prix = (float) ($tarif?->prix_unitaire ?? 0);

        return $this->generate($billet, $prix, (string) ($tarif?->devise ?? 'CDF'), $prix * (int) $billet->quantite, $billet->code_billet);
    }

    public function generate(Billet $billet, float $prixUnitaire, string $devise, float $total, string $transactionReference, ?Transaction $transaction = null): string
    {
        // Cache des polices dompdf (Poppins / Inter) : le dossier doit exister.
        if (! is_dir(storage_path('fonts'))) {
            @mkdir(storage_path('fonts'), 0775, true);
        }

        $pdf = Pdf::loadView('billetPdf.billet', ['ticket' => $this->viewData($billet, $prixUnitaire, $devise, $total, $transactionReference, $transaction)])
            ->setPaper('a4', 'portrait')
            ->setOption(['isRemoteEnabled' => false, 'isFontSubsettingEnabled' => true, 'dpi' => 150, 'defaultFont' => 'Inter']);

        $fileName = 'billets/'.$billet->code_billet.'.pdf';
        Storage::disk('public')->put($fileName, $pdf->output());

        $billet->forceFill(['billetImage' => $fileName])->save();

        return $fileName;
    }

    /** Données communes au PDF, à l'email et à la page billet mobile. */
    public function viewData(Billet $billet, float $prixUnitaire, string $devise, float $total, string $transactionReference, ?Transaction $transaction = null): array
    {
        $billet->loadMissing(['evenement.ressource', 'evenement.typeEvenement', 'type_billet']);
        $event = $billet->evenement;
        $devise = Devise::tryFrom(strtoupper($devise)) ?? Devise::CDF;
        $affiche = $event?->affiche();
        $transaction ??= $billet->transactions()->latest('id')->first();
        $categorie = $billet->type_billet?->nom_type ?? 'Standard';
        $variante = self::variante($categorie);
        $qte = (int) $billet->quantite;
        $accroche = $event?->ressource?->sortByDesc('id')->first()?->phrase_accroche;
        $offert = $variante === 'invitation' && $total <= 0;

        return [
            // --- Modèle officiel « Kimia Billets A4 » (standard / vip / invitation)
            'variant' => $variante,
            'header_image' => $this->imageDataUri(public_path("brand/billet/header-{$variante}.png")),
            'qr_logo_url' => 'data:image/png;base64,'.base64_encode(QrPng::billet($billet->code_billet, 12)),
            'badge' => mb_strtoupper($categorie),
            'categorie' => $categorie,
            'title' => mb_strtoupper($event?->nom ?? 'Événement'),
            'subtitle' => collect([$event?->salle ?: null, $accroche ?: $event?->typeEvenement?->nom_type])->filter()->implode(' · '),
            'date_courte' => $event?->date_debut?->format('d/m/Y'),
            'places' => $qte.' '.($qte > 1 ? 'billets' : 'billet'),
            'lieu' => collect([$event?->salle, $event?->adresse])->filter()->implode(', '),
            'prix_paye' => $offert ? 'Offert' : number_format($total, $devise === Devise::USD && floor($total) != $total ? 2 : 0, ',', ' ').' '.$devise->value,
            'paiement' => $offert ? 'Invitation' : self::libellePaiement($transaction?->methode_paiement),
            'achete_le' => $billet->date_achat?->format('d/m/Y · H:i'),
            'symbol_red' => $this->imageDataUri(public_path('brand/kimia-symbole-rouge.png')),
            'site' => config('kimia.support.site'),
            'whatsapp' => config('kimia.support.whatsapp'),
            // --- Données communes (email, page mobile)
            'code' => $billet->code_billet,
            'numero' => $billet->numeroAffiche(),
            'user_name' => $billet->nom_auteur,
            'event_name' => $event?->nom ?? 'Événement',
            'event_type' => $event?->typeEvenement?->nom_type,
            'salle' => $event?->salle,
            'location' => $event?->adresse ?? '',
            'type' => $billet->type_billet?->nom_type ?? 'Entrée générale',
            'quantity' => (int) $billet->quantite,
            'price' => $devise->format($prixUnitaire),
            'total' => $devise->format($total),
            'event_date' => $event?->date_debut?->locale('fr')->translatedFormat('l j F Y'),
            'event_date_short' => $event?->date_debut?->format('d/m/Y'),
            'event_time' => $event?->heure_debut ? substr((string) $event->heure_debut, 0, 5) : null,
            'event_end_time' => $event?->heure_fin ? substr((string) $event->heure_fin, 0, 5) : null,
            'purchase_date' => $billet->date_achat?->format('d/m/Y à H:i'),
            'transaction_ref' => $transactionReference,
            'qrcode_url' => $this->qrDataUri($billet->code_billet),
            'poster' => $affiche && Storage::disk('public')->exists($affiche)
                ? $this->imageDataUri(Storage::disk('public')->path($affiche))
                : null,
            'symbol_white' => $this->imageDataUri(public_path('brand/kimia-symbole-blanc.png')),
            'logo' => $this->imageDataUri(public_path('brand/kimia-ticket-couleur.png')),
            'support_email' => config('kimia.support.email'),
            'support_phone' => config('kimia.support.phone'),
        ];
    }

    /** standard | vip | invitation, d'après le nom de la catégorie (config kimia.billet_variantes). */
    public static function variante(?string $categorie): string
    {
        $nom = Str::lower(Str::ascii((string) $categorie));
        foreach ((array) config('kimia.billet_variantes') as $variante => $motsCles) {
            foreach ($motsCles as $mot) {
                if (preg_match('/\\b'.preg_quote(Str::lower(Str::ascii($mot)), '/').'\\b/', $nom)) {
                    return $variante;
                }
            }
        }

        return 'standard';
    }

    public static function libellePaiement(?string $methode): string
    {
        return match (strtoupper((string) $methode)) {
            'MPESA', 'M-PESA' => 'M-Pesa',
            'ORANGE' => 'Orange Money',
            'AIRTEL' => 'Airtel Money',
            'AFRIMONEY' => 'Afrimoney',
            default => 'Mobile Money',
        };
    }

    public function qrDataUri(string $content): string
    {
        // Charte : QR toujours noir sur blanc, marge de 4 modules, jamais coloré.
        return QrPng::dataUri($content, 12);
    }

    private function imageDataUri(string $path): ?string
    {
        if (! is_file($path)) {
            return null;
        }

        $mime = mime_content_type($path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($path));
    }
}
