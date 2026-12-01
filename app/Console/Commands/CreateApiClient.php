<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\ApiClient;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Creates a client of the JSON API (routes/api.php) with the highest role it may receive, and gives it a new token.
 * For a client that already exists, its max role is updated and its old tokens stop working (use this to replace a leaked token).
 * The token is shown once: only its SHA-256 hash is stored (personal_access_tokens.token).
 * Usage: php artisan api-client:create "www site" --role=elder
 */
class CreateApiClient extends Command
{
    protected $signature = 'api-client:create {name : e.g. "www site"} {--role=guest : Highest role the client may receive (guest, user, music, member, leader, elder, admin)}';

    protected $description = 'Create a JSON API client (or replace its token) and show its new token';

    public function handle(): int
    {
        if (trim((string) $this->argument('name')) === '') {
            $this->error('Give the client a name, e.g. "www site".');

            return self::FAILURE;
        }

        $role = Role::tryFrom((string) $this->option('role'));

        if ($role === null) {
            $this->error('Unknown role. Use one of: ' . implode(', ', array_column(Role::cases(), 'value')) . '.');

            return self::FAILURE;
        }

        $token = DB::transaction(function () use ($role) {
            $client = ApiClient::updateOrCreate(['name' => $this->argument('name')], ['max_role' => $role]);

            $client->tokens()->delete(); // One token per client: the previous one stops working now

            return $client->createToken('api')->plainTextToken; // "<token id>|<random 40 characters>"
        });

        $this->info("API client \"{$this->argument('name')}\" can receive up to: {$role->value}");
        $this->line('Token (shown only this once, put it in the other site\'s .env):');
        $this->line($token);

        return self::SUCCESS;
    }
}
