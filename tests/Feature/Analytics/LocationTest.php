<?php

namespace Tests\Feature\Analytics;

use App\Models\AnalyticsLocation;
use App\Support\Analytics\ClientIp;
use App\Support\Analytics\GeoLocation;
use App\Support\Analytics\GeoLocator;
use App\Support\Analytics\LocationResolver;
use App\Support\Analytics\MaxMindGeoLocator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use RuntimeException;
use Tests\TestCase;

class LocationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A locator answering from a list, counting its lookups.
     */
    private function fakeLocator(array $places): GeoLocator
    {
        $locator = new class($places) implements GeoLocator {
            public int $lookups = 0;

            public function __construct(private array $places)
            {
            }

            public function locate(string $ip): ?GeoLocation
            {
                $this->lookups++;

                return $this->places[$ip] ?? null;
            }
        };

        $this->app->instance(GeoLocator::class, $locator);

        return $locator;
    }

    public function test_a_place_is_stored_once_and_lookups_are_remembered(): void
    {
        $locator = $this->fakeLocator([
            '203.0.113.10' => new GeoLocation('CA', 'QC', 'Quebec', 'Montreal'),
            '203.0.113.11' => new GeoLocation('CA', 'QC', 'Quebec', 'Montreal'),
        ]);
        $resolver = app(LocationResolver::class);

        $first = $resolver->idFor('203.0.113.10');
        $this->assertSame($first, $resolver->idFor('203.0.113.10'));
        $this->assertSame($first, $resolver->idFor('203.0.113.11')); // Same place, another address

        $this->assertSame(2, $locator->lookups); // The repeated address was remembered
        $this->assertDatabaseCount('analytics_locations', 1);
        $this->assertDatabaseHas('analytics_locations', ['country_code' => 'CA', 'region_code' => 'QC', 'city_name' => 'Montreal']);
    }

    public function test_unknown_private_and_reserved_addresses_have_no_place(): void
    {
        $locator = $this->fakeLocator([]);
        $resolver = app(LocationResolver::class);

        $this->assertNull($resolver->idFor('203.0.113.99')); // Not found
        $this->assertNull($resolver->idFor('127.0.0.1'));
        $this->assertNull($resolver->idFor('192.168.1.20'));
        $this->assertNull($resolver->idFor('::1'));
        $this->assertNull($resolver->idFor(null));

        $this->assertSame(1, $locator->lookups); // Private and reserved addresses aren't even looked up
        $this->assertDatabaseCount('analytics_locations', 0);
    }

    public function test_a_failing_lookup_gives_no_place_instead_of_an_error(): void
    {
        $this->app->instance(GeoLocator::class, new class implements GeoLocator {
            public function locate(string $ip): ?GeoLocation
            {
                throw new RuntimeException('Lookup failed');
            }
        });

        $this->assertNull(app(LocationResolver::class)->idFor('203.0.113.10'));
    }

    public function test_without_the_geolite_database_places_are_unknown(): void
    {
        $locator = new MaxMindGeoLocator(storage_path('app/geoip/missing.mmdb'));

        $this->assertNull($locator->locate('8.8.8.8'));
    }

    public function test_the_geolite_database_finds_a_country(): void
    {
        $database = config('analytics.geoip.database');
        if (!is_file($database)) {
            $this->markTestSkipped('GeoLite2 database not downloaded to ' . $database);
        }

        $locator = new MaxMindGeoLocator($database);

        $this->assertSame('US', $locator->locate('8.8.8.8')?->countryCode);
        $this->assertNull($locator->locate('10.0.0.1')); // Private
    }

    public function test_the_test_ip_replaces_the_local_address(): void
    {
        $request = Request::create('/', server: ['REMOTE_ADDR' => '127.0.0.1']);
        $this->assertSame('127.0.0.1', ClientIp::of($request));

        config(['analytics.test_ip' => '8.8.8.8']);
        $this->assertSame('8.8.8.8', ClientIp::of($request));
    }

    public function test_country_names_follow_the_language(): void
    {
        $this->assertSame('Germany', AnalyticsLocation::countryName('DE', 'en_CA'));
        $this->assertSame('Allemagne', AnalyticsLocation::countryName('DE', 'fr_CA'));
    }
}
