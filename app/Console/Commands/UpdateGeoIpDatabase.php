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
 * Run weekly by the scheduler (routes/console.php): downloads the latest MaxMind GeoLite2 databases with the
 * account id and license key from .env (MAXMIND_ACCOUNT_ID, MAXMIND_LICENSE_KEY), checks each one, and puts it in place:
 * - GeoLite2 City (storage/app/geoip/GeoLite2-City.mmdb): approximate places;
 * - GeoLite2 ASN (storage/app/geoip/GeoLite2-ASN.mmdb): who runs each network, to leave out data centres.
 * Nothing is downloaded when MaxMind's checksum matches the current file. Any problem leaves that database as it is.
 */
class UpdateGeoIpDatabase extends Command
{
    protected $signature = 'analytics:update-geoip {--force : Download even when the current databases are the latest}';

    protected $description = 'Download the latest MaxMind GeoLite2 City and ASN databases for analytics';

    public function handle(): int
    {
        $accountId = config('analytics.geoip.account_id');
        $licenseKey = config('analytics.geoip.license_key');

        if (!$accountId || !$licenseKey) {
            $this->error('MAXMIND_ACCOUNT_ID and MAXMIND_LICENSE_KEY must be set in .env.');

            return self::FAILURE;
        }

        // Edition => where it goes (a database without a path is skipped)
        $editions = array_filter([
            config('analytics.geoip.edition') => config('analytics.geoip.database'),
            config('analytics.geoip.asn_edition') => config('analytics.geoip.asn_database'),
        ]);

        $failed = false;

        foreach ($editions as $edition => $target) {
            $failed = !$this->update($edition, $target, $accountId, $licenseKey) || $failed;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Downloads one edition (e.g. "GeoLite2-City") into $target when MaxMind has a newer one. True when it went well.
     */
    private function update(string $edition, string $target, string $accountId, string $licenseKey): bool
    {
        $checksumFile = $target . '.sha256'; // Checksum of the archive the current database came from
        $url = "https://download.maxmind.com/geoip/databases/{$edition}/download";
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
                $this->info("{$edition}: the GeoLite2 database is already the latest.");

                return true;
            }

            // 2. The archive (about 30 MB for City, 4 MB for ASN), checked against the checksum
            File::ensureDirectoryExists($workDirectory);
            $archive = "{$workDirectory}/database.tar.gz";

            Http::withBasicAuth($accountId, $licenseKey)->timeout(300)->sink($archive)
                ->get($url, ['suffix' => 'tar.gz'])->throw();

            if (!hash_equals($expected, hash_file('sha256', $archive))) {
                throw new RuntimeException('The downloaded archive does not match its checksum.');
            }

            // 3. The .mmdb inside, opened and tried before it replaces the current one
            $database = $this->extract($archive, $workDirectory);
            $built = $this->check($database, $edition);

            // Same folder, so the switch is a rename: requests see the old file or the new one, never half of one
            File::move($database, $target);
            File::put($checksumFile, $expected);

            $this->info("{$edition}: GeoLite2 database updated (built {$built}).");
            Log::info('Analytics: GeoLite2 database updated', ['edition' => $edition, 'built' => $built]);

            return true;
        } catch (Throwable $exception) {
            report($exception);
            $this->error("{$edition}: GeoLite2 update failed, the current database is kept: " . $exception->getMessage());

            return false;
        } finally {
            File::deleteDirectory($workDirectory);
        }
    }

    /**
     * Path of the .mmdb file inside the downloaded archive (e.g. GeoLite2-City_YYYYMMDD.tar.gz).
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
     * Opens the database, checks it is the edition asked for, and looks up a known address (Google's 8.8.8.8);
     * returns its build date, e.g. "2026-11-27".
     */
    private function check(string $database, string $edition): string
    {
        $reader = new Reader($database);

        try {
            $metadata = $reader->metadata();
            $isAsn = str_ends_with($edition, 'ASN');

            if (!str_contains($metadata->databaseType, $isAsn ? 'ASN' : 'City')) {
                throw new RuntimeException("Unexpected database type: {$metadata->databaseType}.");
            }

            $found = $isAsn ? $reader->asn('8.8.8.8')->autonomousSystemNumber : $reader->city('8.8.8.8')->country->isoCode;

            if (!$found) {
                throw new RuntimeException('The database could not find a known address.');
            }

            return date('Y-m-d', $metadata->buildEpoch);
        } finally {
            $reader->close();
        }
    }
}
