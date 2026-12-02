<?php

namespace App\Http\Controllers\Web\Shared;

use App\Enums\EvenementStatut;
use App\Http\Controllers\Controller;
use App\Http\Requests\Evenement\UpdateEvenementStatusRequest;
use App\Models\Evenement;
use App\Services\EvenementLifecycleService;
use Illuminate\Http\RedirectResponse;

class EvenementStatutController extends Controller
{
    public function update(UpdateEvenementStatusRequest $request, Evenement $evenement, EvenementLifecycleService $lifecycle): RedirectResponse
    {
        $cible = EvenementStatut::from($request->validated('statut'));
        $lifecycle->transition($evenement, $cible, $request->user(), $request->validated('motif'));

        return back()->with('success', "« {$evenement->nom} » : {$cible->label()} — {$cible->description()}.");
    }
}
