<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;

use App\Http\Middleware\NoIndex;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TrackPageView;
use App\Http\Middleware\UploadRedirect;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            SetLocale::class,
            UploadRedirect::class,
            TrackPageView::class, // Counts public page views after the response is sent (config/analytics.php)
        ]);

        // JSON API (routes/api.php): every response, errors included, stays out of search results.
        // Prepended, not appended: Laravel moves the rate limit (throttle) ahead of the group's other middleware, so only
        // the first one also wraps its "429 Too Many Requests"
        $middleware->api(prepend: [
            NoIndex::class,
        ]);

        // Pages that need an account send visitors to the login page in their language (/login or /connexion),
        // then back to the page once logged in. The language is set before the login check, which Laravel otherwise
        // runs first
        $middleware->prependToPriorityList(
            before: \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            prepend: SetLocale::class,
        );
        $middleware->redirectGuestsTo(fn () => route(__('nav.login.name')));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Addresses answering errors in JSON: the API, and the requests of the Import Calendar Events modal (Manage Schedule)
        $jsonPaths = ['api/*', 'manage-schedule/google-calendar*'];

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is($jsonPaths),
        );

        // Form sent after the session expired (the "419 Page Expired" error): back to the login page with a message,
        // and back to the page the form was on once logged in. Still logged in (the page was just left open too long):
        // back to that page with a fresh form. Dashboard uploads (X-Upload-Progress) get the address to go to, as UploadRedirect does
        // (Laravel hands it over as a 419 HttpException wrapping the TokenMismatchException)
        $exceptions->render(function (HttpException $e, Request $request) use ($jsonPaths) {
            if (! $e->getPrevious() instanceof TokenMismatchException || $request->is($jsonPaths)) {
                return null;
            }

            // SetLocale hasn't run yet: the request stopped at the CSRF check
            App::setLocale($request->cookie('locale', config('app.locale')));

            $referer = $request->headers->get('referer');
            $previous = $referer && str_starts_with($referer, $request->getSchemeAndHttpHost()) ? $referer : null;

            if (Auth::check()) {
                $response = redirect($previous ?? route(__('nav.home.name')))->with('success', __('auth/index.page_expired'));
            } else {
                if ($previous) {
                    redirect()->setIntendedUrl($previous);
                }
                $response = redirect()->route(__('nav.login.name'))->with('session_expired', true);
            }

            if ($request->hasHeader('X-Upload-Progress')) {
                return new JsonResponse(['redirect' => $response->getTargetUrl()]);
            }

            return $response;
        });
    })->create();
