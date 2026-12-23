<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Artisan;

use App\Http\Controllers\LoginController;

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\CalendarImportController;
use App\Http\Controllers\ApiClientController;
use App\Http\Controllers\PageViewSignalController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UserManagementController;

use App\Http\Controllers\StudySeriesController;

use App\Http\Controllers\BibleStudyController;
use App\Http\Controllers\StudyAttachmentController;

use App\Http\Controllers\AboutController;
use App\Http\Controllers\ConfidentialityPolicyController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\HeroImageController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventAttachmentController;
use App\Http\Controllers\InquiryController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\PrayerTopicsController;
use App\Http\Controllers\ScheduleController;

use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SiteTextController;
use App\Http\Controllers\SwitchLanguageController;

use App\Http\Controllers\GivingController;
use App\View\Components\ConfidentialityPolicy;

// Home page: "/" in French (the site's default language), "/en" in English; a visitor who chose English is sent from "/"
// to "/en" (see SetLocale). Contact: "/contact" in English, "/nous-joindre" in French; the form sends to "/contact"
// in both languages (config/localized-routes.php)
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/en', [HomeController::class, 'index'])->name('home.en');
Route::get('/contact', [ContactController::class, 'index'])->name('contact');
Route::get('/nous-joindre', [ContactController::class, 'index'])->name('nous-joindre');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,1')->name('contact.store');

// en_CA
Route::get('/about', [AboutController::class, 'index'])->name('about');
Route::get('/confidentiality', [ConfidentialityPolicyController::class, 'index'])->name('confidentiality');

Route::get('/events', [EventController::class, 'index'])->name('events');
Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');
Route::get('/giving', [GivingController::class, 'index'])->name('giving');

// fr_CA
Route::get('/apropos', [AboutController::class, 'index'])->name('apropos');
Route::get('/evenements', [EventController::class, 'index'])->name('evenements');
Route::get('/evenements/{event}', [EventController::class, 'show'])->name('evenements.show');
Route::get('/donner', [GivingController::class, 'index'])->name('donner');
Route::get('/confidentialite', [ConfidentialityPolicyController::class, 'index'])->name('confidentialite');

Route::get('/language/{locale}', [SwitchLanguageController::class, 'setLocale'])->name('locale');

// Addresses of earlier versions of the site, still known to Google and in old links (Search Console, "Not found (404)"):
// sent for good (301) to today's page. Old pages with no equivalent (news, view-pdf...) are left as 404 on purpose
foreach ([
    '/fr' => '/',
    '/index.html' => '/',
    '/index_fr.html' => '/',
    '/about.html' => '/about',
    '/en/about' => '/about',
    '/en/event/list' => '/events',
    '/event/list' => '/evenements',
    '/fr/privacy' => '/confidentialite',
    '/donnez' => '/donner',
] as $old => $current) {
    Route::permanentRedirect($old, $current);
}

// Sitemap for search engines: the public pages and events in both languages (listed in public/robots.txt)
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');

// Home page images (e.g. the hero) kept in private storage; public like the home page itself. Image files only
Route::get('/private/home/{filename}', [HomeController::class, 'streamImage'])
    ->where('filename', '[A-Za-z0-9._-]+\.(?i:jpe?g|png|webp|avif|gif)')
    ->name('private.home');

// Bible study attachments (question sheets, lectures...) kept in private storage
Route::get('/documents/{attachment}', [StudyAttachmentController::class, 'show'])->name('attachments.show');

// Analytics: a public page's signal that it was seen (TrackPageView). No form token: the view's own encrypted token stands in
Route::post('/analytics/view', PageViewSignalController::class)
    ->withoutMiddleware(PreventRequestForgery::class) // Laravel 13's form-token (CSRF) check
    ->middleware('throttle:60,1')
    ->name('analytics.view');

// Event attachments (documents, media) kept in private storage; access follows the event's minimum profile
Route::get('/event-documents/{attachment}', [EventAttachmentController::class, 'show'])->name('event-attachments.show');

// Bible Studies
// en_CA
Route::get('/bible-studies', [BibleStudyController::class, 'index'])->name('bible-studies');
Route::get('/bible-studies/create', [BibleStudyController::class, 'create'])->name('bible-studies.create');
Route::post('/bible-studies/store', [BibleStudyController::class, 'store'])->name('bible-studies.store');
Route::get('/bible-studies/{id}', [BibleStudyController::class, 'show'])->name('bible-studies.show');

// fr_CA
Route::get('/etudes-bibliques', [BibleStudyController::class, 'index'])->name('etudes-bibliques');
Route::get('/etudes-bibliques/creer', [BibleStudyController::class, 'create'])->name('etudes-bibliques.creer');
Route::post('/etudes-bibliques/sauvegarder', [BibleStudyController::class, 'store'])->name('etudes-bibliques.sauvegarder');
Route::get('/etudes-bibliques/{id}', [BibleStudyController::class, 'show'])->name('etudes-bibliques.visionner');

// Bible Study Schedule
Route::get('/bible-study-schedule', [ScheduleController::class, 'index'])->name('bible-study-schedule');
Route::get('/horaire-etudes-bibliques', [ScheduleController::class, 'index'])->name('horaire-etudes-bibliques');

// Authentication Routes

// en_CA
Route::get('/login', [LoginController::class, 'login'])->name('login'); // Shows the login form
Route::post('/login', [LoginController::class, 'authenticate'])->name('login.authenticate'); // Handles login submission

Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

// en_CA
// Route::get('/enregister', [RegisterController::class, 'register'])->name('enregistrer'); // Shows the form
// Route::post('/enregister', [RegisterController::class, 'store'])->name('enregistrer.sauvgarder'); // Handles form submission

Route::get('/connexion', [LoginController::class, 'login'])->name('connexion'); // Shows the login form
Route::post('/connexion', [LoginController::class, 'authenticate'])->name('connexion.authentifier'); // Handles login submission

Route::post('/deconnexion', [LoginController::class, 'logout'])->name('deconnexion');

// User Dashboard
Route::middleware('auth')->group(function () {

    //Dashboard related routes - Default View Personal Profile

    // en_CA
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/manage-users', [DashboardController::class, 'manageUsers'])->name('manage-users');

    Route::get('/manage-series', [DashboardController::class, 'manageSeries'])->name('manage-series');

    Route::get('/manage-studies', [DashboardController::class, 'manageStudies'])->name('manage-studies');

    Route::get('/manage-schedule', [ScheduleController::class, 'manage'])->name('manage-schedule');

    Route::get('/manage-inquiries', [InquiryController::class, 'index'])->name('manage-inquiries');

    Route::get('/manage-prayer-topics', [PrayerTopicsController::class, 'index'])->name('manage-prayer-topics');

    Route::get('/manage-home-page', [DashboardController::class, 'manageHomePage'])->name('manage-home-page');

    // Analytics (Admin / Elder): ?section=overview|pages|documents|locations|technology and filters
    Route::get('/analytics', [AnalyticsController::class, 'index'])->middleware('can:view-analytics')->name('analytics');
    Route::get('/analytics/export', [AnalyticsController::class, 'export'])->middleware(['can:view-analytics', 'throttle:20,1'])->name('analytics.export');

    // API Access (Administrators only): partner websites reading the JSON API, their tokens (shown once) - see docs/API.md
    Route::middleware('can:manage-api-clients')->group(function () {
        Route::get('/api-access', [ApiClientController::class, 'index'])->name('api-access');
        Route::post('/api-access', [ApiClientController::class, 'store'])->middleware('throttle:10,1')->name('api-access.store');
        Route::delete('/api-access/{apiClient}', [ApiClientController::class, 'destroy'])->name('api-access.destroy');
        Route::get('/acces-api', [ApiClientController::class, 'index'])->name('acces-api'); // fr_CA
    });

    // Maintenance (Administrators only): the host has no SSH, so a deploy's Artisan steps run from these buttons
    // (clear the caches, run the migrations not yet run) - see docs/DEPLOYMENT.md. One address in both languages
    Route::middleware('can:use-maintenance')->group(function () {
        Route::get('/maintenance', [MaintenanceController::class, 'index'])->name('maintenance');
        Route::get('/maintenance/features.docx', [MaintenanceController::class, 'downloadFeatures'])->middleware('throttle:20,1')->name('maintenance.features');
        Route::post('/maintenance/clear-caches', [MaintenanceController::class, 'clearCaches'])->middleware('throttle:10,1')->name('maintenance.clear-caches');
        Route::post('/maintenance/migrate', [MaintenanceController::class, 'migrate'])->middleware('throttle:10,1')->name('maintenance.migrate');
    });

    // Manage Home Page actions - Upload hero images (desktop / mobile), Delete a slide (both of its images),
    // Use a slide as the image of link previews, Save the site's title and description (search results, link previews)
    Route::post('/manage-home-page/hero-images', [HeroImageController::class, 'store'])->name('hero-images.store');
    Route::delete('/manage-home-page/hero-images/{slide}', [HeroImageController::class, 'destroy'])
        ->where('slide', '[a-z0-9][a-z0-9-]*')->name('hero-images.destroy');
    Route::post('/manage-home-page/hero-images/{slide}/share', [HeroImageController::class, 'share'])
        ->where('slide', '[a-z0-9][a-z0-9-]*')->name('hero-images.share');
    Route::put('/manage-home-page/site-text', [SiteTextController::class, 'update'])->name('site-text.update');

    // Manage Prayer Topics actions - Add, Edit, Move up / down, Delete
    Route::post('/manage-prayer-topics', [PrayerTopicsController::class, 'store'])->name('prayer-topics.store');
    Route::put('/manage-prayer-topics/{prayerTopic}', [PrayerTopicsController::class, 'update'])->name('prayer-topics.update');
    Route::put('/manage-prayer-topics/{prayerTopic}/move', [PrayerTopicsController::class, 'move'])->name('prayer-topics.move');
    Route::delete('/manage-prayer-topics/{prayerTopic}', [PrayerTopicsController::class, 'destroy'])->name('prayer-topics.destroy');

    // Manage Inquiries actions - Delete the ticked ones (Delete Selected), Delete one
    Route::delete('/manage-inquiries', [InquiryController::class, 'destroySelected'])->name('inquiries.destroy-selected');
    Route::delete('/manage-inquiries/{inquiry}', [InquiryController::class, 'destroy'])->name('inquiries.destroy');
    Route::post('/manage-inquiries/{inquiry}/read', [InquiryController::class, 'markRead'])->name('inquiries.read');
    Route::put('/manage-inquiries/{inquiry}/answer', [InquiryController::class, 'answer'])->name('inquiries.answer');
    Route::put('/manage-inquiries/{inquiry}/unanswer', [InquiryController::class, 'unanswer'])->name('inquiries.unanswer');

    // Manage Users actions - Add User, Change Role, Reset Password
    Route::post('/manage-users', [UserManagementController::class, 'store'])->name('users.store');
    Route::put('/manage-users/{user}/role', [RoleController::class, 'update'])->name('users.update-role');
    Route::post('/manage-users/{user}/reset-password', [UserManagementController::class, 'resetPassword'])->name('users.reset-password');
    Route::delete('/manage-users/{user}', [UserManagementController::class, 'destroy'])->name('users.destroy');

    // Manage Study Series actions - Add, Edit, Delete
    Route::post('/manage-series', [StudySeriesController::class, 'store'])->name('series.store');
    Route::put('/manage-series/{series}', [StudySeriesController::class, 'update'])->name('series.update');
    Route::delete('/manage-series/{series}', [StudySeriesController::class, 'destroy'])->name('series.destroy');

    // Manage Studies actions - Add, Edit, Delete
    Route::post('/manage-studies', [BibleStudyController::class, 'store'])->name('study.store');
    Route::put('/manage-studies/{study}', [BibleStudyController::class, 'update'])->name('study.update');
    Route::delete('/manage-studies/{study}', [BibleStudyController::class, 'destroy'])->name('study.destroy');

    // Manage Study Attachments actions - Upload, Delete
    Route::post('/manage-studies/{study}/attachments', [StudyAttachmentController::class, 'store'])->name('attachments.store');
    Route::delete('/manage-studies/attachments/{attachment}', [StudyAttachmentController::class, 'destroy'])->name('attachments.destroy');

    // Manage Schedule actions - Add, Edit, Copy the week's recurring events to the following week
    Route::post('/manage-schedule', [ScheduleController::class, 'store'])->name('schedule.store');
    Route::post('/manage-schedule/copy-week', [ScheduleController::class, 'copyWeek'])->name('schedule.copy-week');
    Route::put('/manage-schedule/{event}', [ScheduleController::class, 'update'])->name('schedule.update');
    Route::put('/manage-schedule/{event}/text', [ScheduleController::class, 'updateText'])->name('schedule.text.update');
    Route::delete('/manage-schedule/{event}', [ScheduleController::class, 'destroy'])->name('schedule.destroy');

    // Manage Schedule, Import Calendar Events modal (JSON) - List a week of the Google Calendar, Add an event, Remove an imported one
    Route::middleware('throttle:60,1')->group(function () {
        Route::get('/manage-schedule/google-calendar', [CalendarImportController::class, 'index'])->name('calendar-import.index');
        Route::post('/manage-schedule/google-calendar', [CalendarImportController::class, 'store'])->name('calendar-import.store');
        Route::delete('/manage-schedule/google-calendar/{event}', [CalendarImportController::class, 'destroy'])->name('calendar-import.destroy');
    });

    // Manage Schedule attachments and images actions - Upload, Delete
    Route::post('/manage-schedule/{event}/attachments', [EventAttachmentController::class, 'store'])->name('event-attachments.store');
    Route::delete('/manage-schedule/attachments/{attachment}', [EventAttachmentController::class, 'destroy'])->name('event-attachments.destroy');
    Route::post('/manage-schedule/{event}/images', [EventAttachmentController::class, 'storeImages'])->name('event-images.store');
    Route::delete('/manage-schedule/{event}/images/{type}', [EventAttachmentController::class, 'destroyImage'])->name('event-images.destroy');

    // fr_CA
    Route::get('/tableau', [DashboardController::class, 'index'])->name('tableau');

    Route::get('/gerer-utilisateurs', [DashboardController::class, 'manageUsers'])->name('gerer-utilisateurs');

    Route::get('/gerer-serie', [DashboardController::class, 'manageSeries'])->name('gerer-serie');

    Route::get('/gerer-etudes', [DashboardController::class, 'manageStudies'])->name('gerer-etudes');

    Route::get('/gerer-horaire', [ScheduleController::class, 'manage'])->name('gerer-horaire');

    Route::get('/gerer-demandes', [InquiryController::class, 'index'])->name('gerer-demandes');

    Route::get('/gerer-sujets-de-priere', [PrayerTopicsController::class, 'index'])->name('gerer-sujets-de-priere');

    Route::get('/gerer-page-accueil', [DashboardController::class, 'manageHomePage'])->name('gerer-page-accueil');

    Route::get('/analytique', [AnalyticsController::class, 'index'])->middleware('can:view-analytics')->name('analytique');
    Route::get('/analytique/exporter', [AnalyticsController::class, 'export'])->middleware(['can:view-analytics', 'throttle:20,1'])->name('analytique.exporter');

    // Profile related routes - Avatar, User name and User Password

    // 2. The missing Profile Text Update Route
    Route::put('/profile', [ProfileController::class, 'update'])
        ->name('profile.update'); // <-- This fixes your current error!

    // 3. The Avatar Upload Route (from your modal form)
    Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar'])
        ->name('profile.avatar');

    // 3b. Account Deletion Route (from the Delete User confirmation modal)
    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->name('profile.destroy');

    // 4. The Secure Avatar Streaming Route
    Route::get('/private/avatar/{filename}', [ProfileController::class, 'streamAvatar'])
        ->name('private.avatar');

});

// Route to clear cache and views altogether (signed in only: log in first after a deploy)
Route::get('/clear-all', function () {
    Artisan::call('optimize:clear');
    return 'All caches and compiled views have been cleared!';
})->middleware('auth');

// Migration status (read-only): lists each migration as Ran / Pending
Route::get('/migration-status', function () {
    try {
        Artisan::call('migrate:status');
        return response('<pre>' . e(Artisan::output()) . '</pre>');
    } catch (\Exception $e) {
        return 'Error: ' . $e->getMessage();
    }
})->middleware('auth');

// Make the images already on the site light (images:optimize), Admin only. Reports what it would do; with ?apply=1 it
// optimizes the heaviest images, 15 at a time (reload until none are left). Originals kept in storage/app/private/image-backups
Route::get('/optimize-images', function (\Illuminate\Http\Request $request) {
    abort_unless($request->user()->role === \App\Enums\Role::ADMIN, 403);

    Artisan::call('images:optimize', $request->boolean('apply') ? ['--apply' => true] : []);

    return response('<pre>' . e(Artisan::output()) . '</pre>');
})->middleware('auth');

// Migrations -- Comment out when not in use.
/*
Route::get('/run-migrations', function () {
    try {
        //1. clear config cache
        Artisan::call('config:clear');
        Artisan::call('cache:clear');

        //2. run migrations
        Artisan::call('migrate', ['--force' => true]);
        return 'Success: ' . Artisan::output();
    } catch (\Exception $e) {
        return 'Error: ' . $e->getMessage();
    }
})->middleware('auth');

// Seeds only the prayer_topics table with the sample topics; the other tables are untouched
Route::get('/run-prayer-topic-seeder', function () {
    try {
        Artisan::call('db:seed', ['--class' => 'PrayerTopicSeeder', '--force' => true]);
        return response('<pre>' . e(Artisan::output()) . '</pre>');
    } catch (\Exception $e) {
        return response('Failed: ' . $e->getMessage(), 500);
    }
})->middleware('auth');

// Study storage repair -- Comment out when not in use.
// /repair-storage previews, ?apply=1 copies missing files from the old folders, ?cleanup=1 removes leftovers.

Route::get('/repair-storage', function () {
    Artisan::call('study-storage:repair', [
        '--apply' => request()->boolean('apply'),
        '--cleanup' => request()->boolean('cleanup'),
    ]);

    return response('<pre>' . e(Artisan::output()) . '</pre>');
})->middleware('auth');

Route::get('/reset-migrations', function () {
    try {
        //1. clear config cache
        Artisan::call('config:clear');
        Artisan::call('cache:clear');

        //2. rollback migrations
        Artisan::call('migrate:reset', ['--force' => true]);
        return 'Success: ' . Artisan::output();
    } catch (\Exception $e) {
        return 'Error: ' . $e->getMessage();
    }
});

Route::get('/fresh-migrations', function () {
    try {
        //1. clear config cache
        Artisan::call('config:clear');
        Artisan::call('cache:clear');

        //2. rollback migrations
        Artisan::call('migrate:fresh', ['--force' => true]);
        return 'Success: ' . Artisan::output();
    } catch (\Exception $e) {
        return 'Error: ' . $e->getMessage();
    }
});

// Analytics, if the cron job isn't running: summarize finished months (then delete their details) / update the GeoLite2 database
Route::get('/run-analytics-close-month', function () {
    Artisan::call('analytics:close-month');
    return response('<pre>' . e(Artisan::output()) . '</pre>');
})->middleware('auth');

Route::get('/run-geoip-update', function () {
    Artisan::call('analytics:update-geoip');
    return response('<pre>' . e(Artisan::output()) . '</pre>');
})->middleware('auth');

// Seeds only the events and event_attachments tables (replaces the events there); users and studies are untouched
Route::get('/run-event-seeder', function () {
    try {
        Artisan::call('db:seed', ['--class' => 'EventSeeder', '--force' => true]);
        return response('<pre>' . e(Artisan::output()) . '</pre>');
    } catch (\Exception $e) {
        return response('Failed: ' . $e->getMessage(), 500);
    }
});

Route::get('/run-seeders', function () {

    try {
        // Force the seeder to run
        Artisan::call('db:seed', ['--force' => true]);

        // Fetch the raw error output if the artisan command caught it internally
        return response('<pre>' . Artisan::output() . '</pre>');
    } catch (\Exception $e) {
        // This will print the exact SQL error MySQL is throwing out
        return response('Failed: ' . $e->getMessage(), 500);
    }

});
*/