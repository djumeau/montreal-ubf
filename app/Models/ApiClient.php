<?php

namespace App\Models;

use App\Enums\Role;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

/**
 * A website that reads the JSON API with a token (routes/api.php), e.g. the www.university-bible-fellowship.ca site.
 * Created by an Administrator on the dashboard's API Access page (or: php artisan api-client:create "www site" --role=elder).
 * See docs/API.md for connecting a site.
 */
class ApiClient extends Model
{
    // createToken(), tokens(), currentAccessToken(): the tokens are rows of personal_access_tokens pointing to this client
    use HasApiTokens;

    protected $table = 'api_clients';

    protected $fillable = [
        'name',
        'max_role',
    ];

    protected function casts(): array
    {
        return [
            'max_role' => Role::class,
        ];
    }

    /**
     * Create the client named $name with that max role, or update the one that exists, and give it a new token.
     * Its previous token stops working at once (one token per client, so a leaked token is replaced this way).
     * Returns the new token, "<id>|<40 random characters>": it can't be read again, only its SHA-256 hash is stored.
     * Usage: ApiClient::issueToken('www site', Role::ELDER)
     */
    public static function issueToken(string $name, Role $maxRole): string
    {
        return DB::transaction(function () use ($name, $maxRole) {
            $client = self::updateOrCreate(['name' => $name], ['max_role' => $maxRole]);

            $client->tokens()->delete();

            return $client->createToken('api')->plainTextToken;
        });
    }

    /**
     * Remove the client and its tokens: its requests are refused (401) from now on.
     */
    public function revoke(): void
    {
        DB::transaction(function () {
            $this->tokens()->delete();
            $this->delete();
        });
    }

    /**
     * Role a request is answered with: the role it asks for, capped at the client's max_role
     * (the client's max_role when it asks for none, or for an unknown role).
     * Usage: $client->grantedRole($request->query('role'))
     */
    public function grantedRole(?string $requested): Role
    {
        $role = Role::tryFrom((string) $requested) ?? $this->max_role;

        return $this->max_role->atLeast($role) ? $role : $this->max_role;
    }
}
