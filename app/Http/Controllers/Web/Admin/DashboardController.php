<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Services\DashboardMetricsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardMetricsService $metrics): View
    {
        return view('dashboard.admin', ['d' => $metrics->adminData($request->integer('days', 30))]);
    }
}
