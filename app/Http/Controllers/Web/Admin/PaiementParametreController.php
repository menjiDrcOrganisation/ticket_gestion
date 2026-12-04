<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\TransactionStatut;
use App\Http\Controllers\Controller;
use App\Models\Parametre;
use App\Models\Transaction;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Administration › Paiement : choix de l'agrégateur par défaut et des agrégateurs proposés aux acheteurs.
 * Lecture : admin et super admin. Bascule : super administrateur uniquement (gate manage-payment-gateways).
 * Chaque modification est tracée par le middleware « audit ».
 */
class PaiementParametreController extends Controller
{
    public function __construct(private readonly PaymentGatewayManager $gateways) {}

    public function index(): View
    {
        $codes = PaymentGatewayManager::available();
        $depuis = now()->subDays(30);

        $encaisse30j = Transaction::encaissementsParPasserelle(Transaction::where('created_at', '>=', $depuis));
        $encaisseTotal = Transaction::encaissementsParPasserelle();

        $enCours = Transaction::where('statut', TransactionStatut::PAIEMENT_EN_COURS->value)
            ->selectRaw('gateway, count(*) as total')->groupBy('gateway')->pluck('total', 'gateway');

        $passerelles = array_map(fn (string $code) => [
            'code' => $code,
            'libelle' => PaymentGatewayManager::label($code),
            'manquants' => $this->gateways->missingConfiguration($code),
            'active' => in_array($code, $this->gateways->enabled(), true),
            'defaut' => $code === $this->gateways->defaultName(),
            'encaisse_30j' => $encaisse30j[$code] ?? [],
            'encaisse_total' => $encaisseTotal[$code] ?? [],
            'en_cours' => (int) ($enCours[$code] ?? 0),
        ], $codes);

        return view('admin.paiement.index', [
            'passerelles' => $passerelles,
            'dernierChangement' => Parametre::with('auteur')->where('cle', PaymentGatewayManager::PARAM_DEFAUT)->first(),
            'sourceEnv' => Parametre::valeur(PaymentGatewayManager::PARAM_DEFAUT) === null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $codes = PaymentGatewayManager::available();

        $data = $request->validate([
            'defaut' => ['required', Rule::in($codes)],
            'actives' => ['array'],
            'actives.*' => [Rule::in($codes)],
        ], [
            'defaut.required' => 'Choisissez la passerelle par défaut.',
        ]);

        $actives = array_values(array_unique([...($data['actives'] ?? []), $data['defaut']]));

        $erreurs = [];
        foreach ($actives as $code) {
            if ($manquants = $this->gateways->missingConfiguration($code)) {
                $erreurs['actives'][] = PaymentGatewayManager::label($code).' ne peut pas être activée : il manque '.implode(', ', $manquants).'.';
            }
        }
        if ($erreurs) {
            throw ValidationException::withMessages($erreurs);
        }

        $this->gateways->enregistrer($data['defaut'], $actives, $request->user());

        return redirect()->route('admin.paiement.index')
            ->with('success', 'Paiement mis à jour : '.PaymentGatewayManager::label($data['defaut']).' est la passerelle par défaut pour les nouveaux achats.');
    }
}
