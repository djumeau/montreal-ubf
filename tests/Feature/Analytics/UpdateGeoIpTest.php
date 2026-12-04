<?php

namespace Tests\Feature\Analytics;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PharData;
use Tests\TestCase;

class UpdateGeoIpTest extends TestCase
{
    private string $directory;
    private string $target;

    protected function setUp(): void
    {
        parent::setUp();

        // A folder of its own: the real storage/app/geoip database is never touched
        $this->directory = sys_get_temp_dir() . '/geoip-test-' . uniqid();
        $this->target = "{$this->directory}/GeoLite2-City.mmdb";
        File::ensureDirectoryExists($this->directory);

        config([
            'analytics.geoip.database' => $this->target,
            'analytics.geoip.account_id' => '123456',
            'analytics.geoip.license_key' => 'test-key',
            'analytics.geoip.asn_database' => null, // The City database only, except in the ASN test
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    /**
     * Fake MaxMind answers: the checksum, then the archive.
     */
    private function fakeMaxMind(string $archive, ?string $checksum = null): void
    {
        $checksum ??= hash('sha256', $archive);

        Http::fake(fn ($request) => str_contains($request->url(), 'suffix=tar.gz.sha256')
            ? Http::response("{$checksum}  GeoLite2-City_20261127.tar.gz\n")
            : Http::response($archive));
    }

    public function test_without_keys_nothing_is_downloaded(): void
    {
        config(['analytics.geoip.license_key' => null]);
        Http::fake();

        $this->artisan('analytics:update-geoip')->assertFailed()->expectsOutputToContain('MAXMIND_ACCOUNT_ID');

        Http::assertNothingSent();
    }

    public function test_nothing_is_downloaded_when_the_database_is_the_latest(): void
    {
        $checksum = str_repeat('a', 64);
        File::put($this->target, 'current database');
        File::put("{$this->target}.sha256", $checksum);
        $this->fakeMaxMind('archive', $checksum);

        $this->artisan('analytics:update-geoip')->assertSuccessful()->expectsOutputToContain('already the latest');

        Http::assertSentCount(1); // The checksum only
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Basic ' . base64_encode('123456:test-key')));
    }

    public function test_an_archive_that_does_not_match_its_checksum_is_refused(): void
    {
        File::put($this->target, 'current database');
        $this->fakeMaxMind('tampered archive', str_repeat('b', 64));

        $this->artisan('analytics:update-geoip')->assertFailed()->expectsOutputToContain('does not match its checksum');

        $this->assertSame('current database', File::get($this->target));
    }

    public function test_an_archive_without_a_valid_database_is_refused(): void
    {
        File::put($this->target, 'current database');
        $this->fakeMaxMind('not a tar.gz at all');

        $this->artisan('analytics:update-geoip')->assertFailed()->expectsOutputToContain('the current database is kept');

        $this->assertSame('current database', File::get($this->target));
        $this->assertCount(1, File::files($this->directory)); // Only the current database: no leftovers
        $this->assertSame([], File::directories($this->directory));
    }

    /**
     * A MaxMind-like archive of a real database, e.g. GeoLite2-City_20261127/GeoLite2-City.mmdb in a .tar.gz.
     */
    private function archiveOf(string $edition): string
    {
        $real = storage_path("app/geoip/{$edition}.mmdb");
        if (!is_file($real)) {
            $this->markTestSkipped("{$edition} database not downloaded to {$real}");
        }

        // The fake download holds the whole archive in memory (the real command streams it to disk)
        ini_set('memory_limit', '1G');

        $build = "{$this->directory}/build-" . uniqid(); // A folder per archive: PHP keeps an archive it opened at a path
        File::ensureDirectoryExists($build);
        $tar = new PharData("{$build}/archive.tar");
        $tar->addFile($real, "{$edition}_20261127/{$edition}.mmdb");
        $tar->compress(\Phar::GZ);
        $archive = File::get("{$build}/archive.tar.gz");
        unset($tar);
        File::deleteDirectory($build);

        return $archive;
    }

    public function test_the_asn_database_is_updated(): void
    {
        $asn = "{$this->directory}/GeoLite2-ASN.mmdb";
        config(['analytics.geoip.database' => null, 'analytics.geoip.asn_database' => $asn]); // The ASN database only

        $this->fakeMaxMind($this->archiveOf('GeoLite2-ASN'));
        $this->artisan('analytics:update-geoip')->assertSuccessful()->expectsOutputToContain('GeoLite2-ASN: GeoLite2 database updated');

        $this->assertSame(md5_file(storage_path('app/geoip/GeoLite2-ASN.mmdb')), md5_file($asn));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/databases/GeoLite2-ASN/download'));
    }

    public function test_a_city_database_sent_as_the_asn_one_is_refused(): void
    {
        $asn = "{$this->directory}/GeoLite2-ASN.mmdb";
        config(['analytics.geoip.database' => null, 'analytics.geoip.asn_database' => $asn]);

        $this->fakeMaxMind($this->archiveOf('GeoLite2-City'));
        $this->artisan('analytics:update-geoip')->assertFailed()->expectsOutputToContain('Unexpected database type');

        $this->assertFileDoesNotExist($asn);
    }

    public function test_a_valid_database_replaces_the_current_one(): void
    {
        $real = storage_path('app/geoip/GeoLite2-City.mmdb');
        $archive = $this->archiveOf('GeoLite2-City');

        File::put($this->target, 'old database');
        $this->fakeMaxMind($archive);

        $this->artisan('analytics:update-geoip')->assertSuccessful()->expectsOutputToContain('GeoLite2 database updated');

        $this->assertSame(md5_file($real), md5_file($this->target));
        $this->assertSame(hash('sha256', $archive), File::get("{$this->target}.sha256"));
        $this->assertCount(2, File::files($this->directory)); // The database and its checksum: the work folder is gone
    }
}
