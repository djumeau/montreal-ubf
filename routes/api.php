<?php

use App\Http\Controllers\Api\FeedController;
use App\Http\Middleware\ResolveApiRole;

use Illuminate\Support\Facades\Route;

/*
| JSON API read by other websites, e.g. www.university-bible-fellowship.ca.
| Every URL here starts with /api (bootstrap/app.php), and the "api" middleware group has no session or cookies.
|
| Events: without a token, what any visitor sees (Guest). With "Authorization: Bearer <token>": up to the client's max_role,
| or less with ?role=member (ResolveApiRole). Tokens are made by an Administrator on the dashboard's API Access page
| (/api-access), shown once. Connecting a partner site: docs/API.md.
| Prayer topics: always Guest ones only, whatever the token (topics for the User role and above stay within the church ministry).
| Site: name, home page addresses and the image chosen on Manage Home Page; public, the same whatever the token.
*/

Route::middleware([ResolveApiRole::class, 'throttle:60,1'])->group(function () {
    Route::get('/events', [FeedController::class, 'events'])->name('api.events');
    Route::get('/prayer-topics', [FeedController::class, 'prayerTopics'])->name('api.prayer-topics');
    Route::get('/site', [FeedController::class, 'site'])->name('api.site');
});
