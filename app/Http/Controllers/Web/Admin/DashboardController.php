<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\Evenement;
use App\Services\DashboardMetricsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardMetricsService $metrics): View
    {
        $filters = $request->validate([
            'evenement_id' => ['nullable', 'integer', 'exists:evenements,id'],
        ]);
        $eventId = isset($filters['evenement_id']) ? (int) $filters['evenement_id'] : null;

        return view('dashboard.admin', [
            'd' => $metrics->adminData($request->integer('days', 30), $eventId),
            'evenements' => Evenement::withTrashed()->orderBy('nom')->get(['id', 'nom']),
        ]);
    }
}
