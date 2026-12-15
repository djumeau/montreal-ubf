<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The JSON API stays out of search results ("X-Robots-Tag: noindex", NoIndex middleware on the "api" group),
 * while the public pages stay open to search engines.
 */
class NoIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_api_endpoint_is_kept_out_of_search_results(): void
    {
        foreach (['/api/events', '/api/prayer-topics', '/api/site'] as $url) {
            $this->getJson($url)->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
        }
    }

    public function test_refused_api_requests_are_kept_out_too(): void
    {
        $this->withToken('1|not-a-real-token')->getJson('/api/events')
            ->assertUnauthorized()
            ->assertHeader('X-Robots-Tag', 'noindex');
    }

    public function test_too_many_api_requests_are_kept_out_too(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/site');
        }

        $this->getJson('/api/site')
            ->assertTooManyRequests()
            ->assertHeader('X-Robots-Tag', 'noindex');
    }

    public function test_public_pages_stay_open_to_search_engines(): void
    {
        $this->get(route('home'))->assertOk()->assertHeaderMissing('X-Robots-Tag');
    }
}
