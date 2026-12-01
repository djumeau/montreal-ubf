<?php

namespace App\Models;

use App\Enums\Role;

use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\HasApiTokens;

/**
 * A website that reads the JSON API with a token (routes/api.php), e.g. the www.university-bible-fellowship.ca site.
 * Create one with: php artisan api-client:create "www site" --role=elder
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
