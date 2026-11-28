<?php

namespace App\Console\Commands;

use GeoIp2\Database\Reader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PharData;
use RuntimeException;
use Throwable;

/**
 * Run weekly by the scheduler (routes/console.php): downloads the latest MaxMind GeoLite2 City database with the
 * account id and license key from .env (MAXMIND_ACCOUNT_ID, MAXMIND_LICENSE_KEY), checks it, and puts it in place of
 * storage/app/geoip/GeoLite2-City.mmdb. Nothing is downloaded when MaxMind's checksum matches the current file.
 * Any problem leaves the current database as it is.
 */
class UpdateGeoIpDatabase extends Command
{
    protected $signature = 'analytics:update-geoip {--force : Download even when the current database is the latest}';

    protected $description = 'Download the latest MaxMind GeoLite2 City database for analytics locations';

    public function handle(): int
    {
        $accountId = config('analytics.geoip.account_id');
        $licenseKey = config('analytics.geoip.license_key');

        if (!$accountId || !$licenseKey) {
            $this->error('MAXMIND_ACCOUNT_ID and MAXMIND_LICENSE_KEY must be set in .env.');

            return self::FAILURE;
        }

        $target = config('analytics.geoip.database');
        $checksumFile = $target . '.sha256'; // Checksum of the archive the current database came from
        $url = 'https://download.maxmind.com/geoip/databases/' . config('analytics.geoip.edition') . '/download';
        $workDirectory = dirname($target) . '/tmp-' . Str::random(8);

        try {
            File::ensureDirectoryExists(dirname($target));

            // 1. MaxMind's checksum of the latest archive (a few bytes): nothing to do when it matches
            $expected = strtolower(strtok(trim(Http::withBasicAuth($accountId, $licenseKey)->timeout(30)
                ->get($url, ['suffix' => 'tar.gz.sha256'])->throw()->body()), " \t"));

            if (!preg_match('/^[0-9a-f]{64}$/', $expected)) {
                throw new RuntimeException('MaxMind sent an unexpected checksum.');
            }

            if (!$this->option('force') && is_file($target) && is_file($checksumFile) && trim(File::get($checksumFile)) === $expected) {
                $this->info('The GeoLite2 database is already the latest.');

                return self::SUCCESS;
            }

            // 2. The archive (about 30 MB), checked against the checksum
            File::ensureDirectoryExists($workDirectory);
            $archive = "{$workDirectory}/database.tar.gz";

            Http::withBasicAuth($accountId, $licenseKey)->timeout(300)->sink($archive)
                ->get($url, ['suffix' => 'tar.gz'])->throw();

            if (!hash_equals($expected, hash_file('sha256', $archive))) {
                throw new RuntimeException('The downloaded archive does not match its checksum.');
            }

            // 3. The .mmdb inside, opened and tried before it replaces the current one
            $database = $this->extract($archive, $workDirectory);
            $built = $this->check($database);

            // Same folder, so the switch is a rename: requests see the old file or the new one, never half of one
            File::move($database, $target);
            File::put($checksumFile, $expected);

            $this->info("GeoLite2 database updated (built {$built}).");
            Log::info('Analytics: GeoLite2 database updated', ['built' => $built]);

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('GeoLite2 update failed, the current database is kept: ' . $exception->getMessage());

            return self::FAILURE;
        } finally {
            File::deleteDirectory($workDirectory);
        }
    }

    /**
     * Path of the .mmdb file inside the downloaded GeoLite2-City_YYYYMMDD.tar.gz.
     */
    private function extract(string $archive, string $workDirectory): string
    {
        (new PharData($archive))->decompress(); // database.tar next to it
        (new PharData(substr($archive, 0, -3)))->extractTo("{$workDirectory}/extracted", null, true);

        foreach (File::allFiles("{$workDirectory}/extracted") as $file) {
            if (strtolower($file->getExtension()) === 'mmdb') {
                return $file->getPathname();
            }
        }

        throw new RuntimeException('The archive holds no .mmdb file.');
    }

    /**
     * Opens the database and looks up a known address; returns its build date, e.g. "2026-11-27".
     */
    private function check(string $database): string
    {
        $reader = new Reader($database);

        try {
            $metadata = $reader->metadata();

            if (!str_contains($metadata->databaseType, 'City')) {
                throw new RuntimeException("Unexpected database type: {$metadata->databaseType}.");
            }

            if (!$reader->city('8.8.8.8')->country->isoCode) {
                throw new RuntimeException('The database could not locate a known address.');
            }

            return date('Y-m-d', $metadata->buildEpoch);
        } finally {
            $reader->close();
        }
    }
}
