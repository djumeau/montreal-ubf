<?php

namespace App\Console\Commands;

use App\Models\ApiClient;

use Illuminate\Console\Command;

/**
 * Removes a JSON API client and its tokens: its requests are refused (401) from now on.
 * Usage: php artisan api-client:revoke "www site"
 */
class RevokeApiClient extends Command
{
    protected $signature = 'api-client:revoke {name}';

    protected $description = 'Remove a JSON API client; its token stops working';

    public function handle(): int
    {
        $client = ApiClient::where('name', $this->argument('name'))->first();

        if ($client === null) {
            $this->error('No API client is named "' . $this->argument('name') . '".');

            return self::FAILURE;
        }

        $client->tokens()->delete();
        $client->delete();

        $this->info("API client \"{$client->name}\" removed: its token no longer works.");

        return self::SUCCESS;
    }
}
