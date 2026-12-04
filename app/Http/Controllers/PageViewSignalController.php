<?php

namespace App\Http\Controllers;

use App\Support\Analytics\AnalyticsRecorder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PageViewSignalController extends Controller
{
    // @desc A public page's signal that it was seen (resources/views/analytics/page-view-signal.blade.php): counts the view
    // @route POST /analytics/view, body: the view's token as plain text. Always answers 204 No Content, counted or not
    public function __invoke(Request $request, AnalyticsRecorder $recorder): Response
    {
        $token = $request->getContent();

        if ($token !== '' && strlen($token) <= 2000) { // Tokens are about 400 characters
            $recorder->confirmView($request, $token);
        }

        return response()->noContent();
    }
}
