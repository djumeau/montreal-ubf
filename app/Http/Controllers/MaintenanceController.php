<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;

/**
 * Maintenance (dashboard, Administrators only: the "use-maintenance" gate on the routes). The production host has no
 * SSH, so the Artisan steps of a deploy run from here: clear the caches, run the migrations not yet run.
 * The actions are POST forms (with the CSRF token), so a link alone can't trigger them. See docs/DEPLOYMENT.md.
 */
class MaintenanceController extends Controller
{
    // @desc The two buttons, the result of the last action and the migration status
    // @route GET /maintenance
    public function index(Request $request): Response
    {
        Artisan::call('migrate:status');

        return response()
            ->view('pages.dashboards.maintenance', [
                'user' => $request->user(),
                'output' => (string) session('maintenance-output', ''),
                'migrationStatus' => Artisan::output(),
                'pendingMigrations' => $this->pendingMigrations(),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    // @desc Clear every cache (config, routes, views, events, application cache): same as /clear-all
    // @route POST /maintenance/clear-caches
    public function clearCaches(): RedirectResponse
    {
        Artisan::call('optimize:clear');

        // Through the session: clearing the caches also deletes the compiled views, so the page is shown on a new request
        return redirect()->route('maintenance')->with('maintenance-output', Artisan::output());
    }

    // @desc Run the migrations not yet run. Clears the config cache first so new .env values are read
    // @route POST /maintenance/migrate
    public function migrate(): RedirectResponse
    {
        // The button is disabled when nothing is pending; this also covers a page left open from before
        if ($this->pendingMigrations() === []) {
            return redirect()->route('maintenance')
                ->with('maintenance-output', __('dashboard/maintenance/index.no_migrations_to_run'));
        }

        Artisan::call('config:clear');
        Artisan::call('migrate', ['--force' => true]);

        return redirect()->route('maintenance')->with('maintenance-output', Artisan::output());
    }

    /**
     * Migration files not yet run, found the same way as `migrate` finds them.
     *
     * @return list<string>
     */
    private function pendingMigrations(): array
    {
        $migrator = app('migrator');

        $files = $migrator->getMigrationFiles([...$migrator->paths(), database_path('migrations')]);
        $ran = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];

        return array_values(array_diff(array_keys($files), $ran));
    }
}
