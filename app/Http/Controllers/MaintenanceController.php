<?php

namespace App\Http\Controllers;

use App\Support\SiteFeatures;
use App\Support\WordDocument;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Maintenance (dashboard, Administrators only: the "use-maintenance" gate on the routes). The production host has no
 * SSH, so the Artisan steps of a deploy run from here: clear the caches, run the migrations not yet run. It also shows
 * the site's features (config/site-features.php) and which ones the Privacy Policy doesn't describe yet, also as Word.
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
                'features' => SiteFeatures::all(),
                'privacyPolicyUpdated' => SiteFeatures::privacyPolicyUpdated(),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    // @desc The feature summary as a Word document, in the dashboard's language
    // @route GET /maintenance/features.docx
    public function downloadFeatures(): BinaryFileResponse
    {
        $text = fn (string $key, array $replace = []) => __('dashboard/maintenance/index.' . $key, $replace);
        $features = SiteFeatures::all();
        $flagged = $features->where('privacy', SiteFeatures::UPDATE_NEEDED);
        $policyDate = $this->formatDate(SiteFeatures::privacyPolicyUpdated());

        $document = (new WordDocument(landscape: true))
            ->heading($text('features_document_title'))
            ->paragraph($text('features_generated', ['date' => $this->formatDate(now())]), ['italic' => true, 'color' => '595959'])
            ->paragraph($text('privacy_policy_date', ['date' => $policyDate]));

        if ($flagged->isNotEmpty()) {
            $document->paragraph(
                trans_choice('dashboard/maintenance/index.privacy_update_needed', $flagged->count(), ['features' => $flagged->pluck('name')->join(', ')]),
                ['bold' => true, 'color' => '7F4F00', 'shading' => 'FFF2CC'],
            );
        }

        $rows = $features->map(fn (array $feature) => [
            [$feature['name'], ['bold' => true]],
            $feature['description'],
            $text('area.' . $feature['area']),
            $text('status.' . $feature['status']),
            $feature['live_since'] ? $this->formatDate($feature['live_since']) : '—',
            $feature['personal_data'] ? $text('yes') : $text('no'),
            [$text('privacy.' . $feature['privacy']), match ($feature['privacy']) {
                SiteFeatures::UPDATE_NEEDED => ['bold' => true, 'fill' => 'FFE699'],
                SiteFeatures::COVERED, SiteFeatures::REVIEWED => ['fill' => 'E2EFDA'],
                default => [],
            }],
        ])->all();

        $document->table(
            [$text('feature'), $text('description'), $text('area_heading'), $text('status_heading'), $text('live_since'), $text('personal_data'), $text('privacy_heading')],
            $rows,
            [2000, 4400, 1200, 1100, 1300, 1000, 1700],
        );

        $fileName = Str::slug($text('features_file_name')) . '-' . now()->format('Y-m-d') . '.docx';

        return response()->download($document->save(), $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Cache-Control' => 'no-store, private',
        ])->deleteFileAfterSend();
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
     * "December 13, 2026" / "13 décembre 2026", in the dashboard's language.
     */
    private function formatDate(CarbonInterface $date): string
    {
        return $date->copy()->locale(app()->getLocale())->isoFormat(app()->getLocale() === 'fr_CA' ? 'D MMMM YYYY' : 'MMMM D, YYYY');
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
