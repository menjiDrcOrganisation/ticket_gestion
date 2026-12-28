<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\TypeBillet;
use App\Models\TypeEvenement;
use Illuminate\View\View;

class ReferentielController extends Controller
{
    public function index(): View
    {
        return view('referentiels.index', [
            'categoriesCount' => TypeBillet::count(),
            'categoriesActives' => TypeBillet::where('actif', true)->count(),
            'categoriesRevoquees' => TypeBillet::where('actif', false)->count(),
            'typesEvenementCount' => TypeEvenement::count(),
        ]);
    }
}
