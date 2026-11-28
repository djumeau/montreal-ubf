<?php

namespace App\Http\Controllers;

use App\Support\Analytics\AnalyticsFilters;
use App\Support\Analytics\AnalyticsReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    // @desc Show the Analytics dashboard: overview, pages, documents, locations, devices & browsers
    // @route GET /analytics (fr_CA: /analytique) ?section=&range=&from=&to=&page=&country=&study=&document=
    public function index(Request $request): View
    {
        // Double layer check at the controller endpoint (the route also needs the "view-analytics" ability)
        abort_unless($request->user()->can('view-analytics'), 403, __('home/index.unauthorized'));

        $user = $request->user();
        $filters = AnalyticsFilters::fromRequest($request);
        $report = new AnalyticsReport($filters);

        return view('pages.dashboards.analytics', compact('user', 'filters', 'report'));
    }
}
