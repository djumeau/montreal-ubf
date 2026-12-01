<?php

use App\Http\Controllers\Api\FeedController;
use App\Http\Middleware\ResolveApiRole;

use Illuminate\Support\Facades\Route;

/*
| JSON API read by other websites, e.g. www.university-bible-fellowship.ca.
| Every URL here starts with /api (bootstrap/app.php), and the "api" middleware group has no session or cookies.
|
| Without a token: what any visitor sees (Guest). With "Authorization: Bearer <token>": up to the client's max_role,
| or less with ?role=member (ResolveApiRole). Tokens are made with: php artisan api-client:create "www site" --role=elder
*/

Route::middleware([ResolveApiRole::class, 'throttle:60,1'])->group(function () {
    Route::get('/events', [FeedController::class, 'events'])->name('api.events');
    Route::get('/prayer-topics', [FeedController::class, 'prayerTopics'])->name('api.prayer-topics');
});
